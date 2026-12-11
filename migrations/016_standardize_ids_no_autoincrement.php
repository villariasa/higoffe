<?php
/**
 * Migration 016: Standardize all database IDs (remove all AUTO_INCREMENT /
 * SERIAL / sequential integer PKs) while preserving 100% of existing data.
 *
 * Run from CLI with DB env vars loaded:
 *   set -a && . ./higoffe.env && set +a && php migrations/016_standardize_ids_no_autoincrement.php
 */
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../config/IdGenerator.php';

$pdo = (new Database())->connect();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// Quick idempotency check: if orders.order_id is already character varying, skip.
$typeStmt = $pdo->query("SELECT data_type FROM information_schema.columns WHERE table_schema='public' AND table_name='orders' AND column_name='order_id'");
$currentOrderType = $typeStmt->fetchColumn();
if ($currentOrderType !== 'integer' && $currentOrderType !== 'bigint' && $currentOrderType !== 'smallint') {
    echo "Migration 016 already applied (orders.order_id is {$currentOrderType}).\n";
    exit(0);
}

$crockford = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
$randCode = static function (int $len) use ($crockford): string {
    $bytes = random_bytes($len);
    $out = '';
    for ($i = 0; $i < $len; $i++) {
        $out .= $crockford[ord($bytes[$i]) & 31];
    }
    return $out;
};

// 1. Build deterministic/unique ID maps for all existing rows BEFORE altering schema
$maps = [];
$usedTx = [];

$transactionalTables = [
    'orders'        => ['pk' => 'order_id',        'prefix' => 'ORD',  'ts' => 'created_at'],
    'order_events'  => ['pk' => 'event_id',        'prefix' => 'EVT',  'ts' => 'created_at'],
    'order_drafts'  => ['pk' => 'draft_id',        'prefix' => 'DRF',  'ts' => 'updated_at'],
    'conversations' => ['pk' => 'conversation_id', 'prefix' => 'CONV', 'ts' => 'created_at'],
    'messages'      => ['pk' => 'message_id',      'prefix' => 'MSG',  'ts' => 'created_at'],
    'notifications' => ['pk' => 'notification_id', 'prefix' => 'NTF',  'ts' => 'created_at'],
    'reports'       => ['pk' => 'report_id',       'prefix' => 'RPT',  'ts' => 'created_at'],
];

foreach ($transactionalTables as $table => $cfg) {
    $pk = $cfg['pk'];
    $ts = $cfg['ts'];
    $prefix = $cfg['prefix'];
    $maps[$table] = [];
    $usedTx[$table] = [];
    $rows = $pdo->query("SELECT {$pk} AS id, {$ts} AS ts FROM {$table} ORDER BY {$pk} ASC")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $r) {
        $date = !empty($r['ts']) ? gmdate('Ymd', strtotime($r['ts'])) : gmdate('Ymd');
        do {
            $newId = $prefix . '-' . $date . '-' . $randCode(5);
        } while (isset($usedTx[$table][$newId]));
        $usedTx[$table][$newId] = true;
        $maps[$table][(int) $r['id']] = $newId;
    }
}

$ulidTables = [
    'users'             => 'user_id',
    'cafes'             => 'cafe_id',
    'products'          => 'product_id',
    'product_sizes'     => 'size_id',
    'product_addons'    => 'addon_id',
    'posts'             => 'post_id',
    'post_images'       => 'post_image_id',
    'post_comments'     => 'comment_id',
    'cafe_reviews'      => 'review_id',
    'product_reviews'   => 'review_id',
    'order_items'       => 'order_item_id',
    'order_item_addons' => 'order_item_addon_id',
    'message_reactions' => 'reaction_id',
    'follows'           => 'follow_id',
    'user_follows'      => 'user_follow_id',
    'post_likes'        => 'like_id',
    'product_likes'     => 'like_id',
];

foreach ($ulidTables as $table => $pk) {
    $maps[$table] = [];
    $rows = $pdo->query("SELECT {$pk} AS id FROM {$table} ORDER BY {$pk} ASC")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $r) {
        $maps[$table][(int) $r['id']] = IdGenerator::ulid();
    }
}

$statusCodeMap = [
    'Pending'          => 'PENDING',
    'Confirmed'        => 'CONFIRMED',
    'Preparing'        => 'PREPARING',
    'Ready for Pickup' => 'READY_FOR_PICKUP',
    'Out for Delivery' => 'OUT_FOR_DELIVERY',
    'Completed'        => 'COMPLETED',
    'Cancelled'        => 'CANCELLED',
];
$maps['order_statuses'] = [];
foreach ($pdo->query("SELECT status_id, status_label FROM order_statuses")->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $label = (string) $r['status_label'];
    $maps['order_statuses'][(int) $r['status_id']] = $statusCodeMap[$label] ?? strtoupper(str_replace(' ', '_', $label));
}

// 2. Fetch existing constraints so we can drop FKs & PKs cleanly inside a transaction
$fkRows = $pdo->query(
    "SELECT con.conname, rel.relname AS table_name, pg_get_constraintdef(con.oid) AS def
     FROM pg_constraint con
     JOIN pg_class rel ON rel.oid = con.conrelid
     JOIN pg_namespace nsp ON nsp.oid = rel.relnamespace
     WHERE nsp.nspname = 'public' AND con.contype = 'f'
     ORDER BY rel.relname, con.conname"
)->fetchAll(PDO::FETCH_ASSOC);

$pkRows = $pdo->query(
    "SELECT con.conname, rel.relname AS table_name
     FROM pg_constraint con
     JOIN pg_class rel ON rel.oid = con.conrelid
     JOIN pg_namespace nsp ON nsp.oid = rel.relnamespace
     WHERE nsp.nspname = 'public' AND con.contype = 'p'
       AND rel.relname NOT IN ('settings', 'rate_limit_buckets')
     ORDER BY rel.relname"
)->fetchAll(PDO::FETCH_ASSOC);

$pdo->beginTransaction();
try {
    // Drop SERIAL/nextval defaults first
    $pdo->exec("ALTER TABLE message_reactions ALTER COLUMN reaction_id DROP DEFAULT");
    $pdo->exec("ALTER TABLE order_events ALTER COLUMN event_id DROP DEFAULT");
    $pdo->exec("DROP SEQUENCE IF EXISTS message_reactions_reaction_id_seq CASCADE");
    $pdo->exec("DROP SEQUENCE IF EXISTS order_events_event_id_seq CASCADE");

    // Drop all FKs and PKs
    foreach ($fkRows as $fk) {
        $pdo->exec("ALTER TABLE \"{$fk['table_name']}\" DROP CONSTRAINT \"{$fk['conname']}\"");
    }
    foreach ($pkRows as $pk) {
        $pdo->exec("ALTER TABLE \"{$pk['table_name']}\" DROP CONSTRAINT \"{$pk['conname']}\"");
    }

    // Helper to convert an integer column to VARCHAR and remap via $map
    $convertCol = static function (string $table, string $col, string $newType, array $map, bool $nullable = false) use ($pdo): void {
        $tmpCol = $col . '__new';
        $pdo->exec("ALTER TABLE \"{$table}\" ADD COLUMN \"{$tmpCol}\" {$newType}");
        if (!empty($map)) {
            $stmt = $pdo->prepare("UPDATE \"{$table}\" SET \"{$tmpCol}\" = :new_id WHERE \"{$col}\" = :old_id");
            foreach ($map as $oldId => $newId) {
                $stmt->execute(['new_id' => $newId, 'old_id' => $oldId]);
            }
        }
        if ($nullable) {
            $pdo->exec("UPDATE \"{$table}\" SET \"{$tmpCol}\" = NULL WHERE \"{$col}\" IS NULL OR \"{$col}\" = 0");
        }
        $pdo->exec("ALTER TABLE \"{$table}\" DROP COLUMN \"{$col}\"");
        $pdo->exec("ALTER TABLE \"{$table}\" RENAME COLUMN \"{$tmpCol}\" TO \"{$col}\"");
        if (!$nullable) {
            $pdo->exec("ALTER TABLE \"{$table}\" ALTER COLUMN \"{$col}\" SET NOT NULL");
        }
    };

    // Convert all Primary Keys
    foreach ($transactionalTables as $table => $cfg) {
        $convertCol($table, $cfg['pk'], 'VARCHAR(32)', $maps[$table], false);
    }
    foreach ($ulidTables as $table => $pk) {
        $convertCol($table, $pk, 'CHAR(26)', $maps[$table], false);
    }
    $convertCol('order_statuses', 'status_id', 'VARCHAR(32)', $maps['order_statuses'], false);

    // Convert all Foreign Keys & Soft References
    $fkColumns = [
        ['cafe_reviews',      'cafe_id',                 'CHAR(26)',    'cafes',         false],
        ['cafe_reviews',      'customer_user_id',        'CHAR(26)',    'users',         false],
        ['cafes',             'owner_user_id',           'CHAR(26)',    'users',         false],
        ['conversations',     'customer_user_id',        'CHAR(26)',    'users',         false],
        ['conversations',     'cafe_id',                 'CHAR(26)',    'cafes',         true],
        ['conversations',     'assigned_seller_user_id', 'CHAR(26)',    'users',         true],
        ['conversations',     'peer_user_id',            'CHAR(26)',    'users',         true],
        ['conversations',     'customer_last_read_id',   'VARCHAR(32)', 'messages',      true],
        ['conversations',     'seller_last_read_id',     'VARCHAR(32)', 'messages',      true],
        ['conversations',     'last_message_id',         'VARCHAR(32)', 'messages',      true],
        ['follows',           'customer_user_id',        'CHAR(26)',    'users',         false],
        ['follows',           'cafe_id',                 'CHAR(26)',    'cafes',         false],
        ['message_reactions', 'message_id',              'VARCHAR(32)', 'messages',      false],
        ['message_reactions', 'user_id',                 'CHAR(26)',    'users',         false],
        ['messages',          'conversation_id',         'VARCHAR(32)', 'conversations', false],
        ['messages',          'sender_user_id',          'CHAR(26)',    'users',         false],
        ['messages',          'order_id',                'VARCHAR(32)', 'orders',        true],
        ['messages',          'reply_to_message_id',     'VARCHAR(32)', 'messages',      true],
        ['notifications',     'user_id',                 'CHAR(26)',    'users',         false],
        ['order_drafts',      'conversation_id',         'VARCHAR(32)', 'conversations', false],
        ['order_drafts',      'customer_user_id',        'CHAR(26)',    'users',         false],
        ['order_events',      'order_id',                'VARCHAR(32)', 'orders',        false],
        ['order_events',      'actor_user_id',           'CHAR(26)',    'users',         true],
        ['order_item_addons', 'order_item_id',           'CHAR(26)',    'order_items',   false],
        ['order_item_addons', 'addon_id',                'CHAR(26)',    'product_addons',false],
        ['order_items',       'order_id',                'VARCHAR(32)', 'orders',        false],
        ['order_items',       'product_id',              'CHAR(26)',    'products',      false],
        ['order_items',       'size_id',                 'CHAR(26)',    'product_sizes', true],
        ['orders',            'conversation_id',         'VARCHAR(32)', 'conversations', false],
        ['orders',            'customer_user_id',        'CHAR(26)',    'users',         false],
        ['orders',            'cafe_id',                 'CHAR(26)',    'cafes',         false],
        ['orders',            'status_id',               'VARCHAR(32)', 'order_statuses',false],
        ['post_comments',     'post_id',                 'CHAR(26)',    'posts',         false],
        ['post_comments',     'user_id',                 'CHAR(26)',    'users',         false],
        ['post_images',       'post_id',                 'CHAR(26)',    'posts',         false],
        ['post_likes',        'post_id',                 'CHAR(26)',    'posts',         false],
        ['post_likes',        'user_id',                 'CHAR(26)',    'users',         false],
        ['post_saves',        'user_id',                 'CHAR(26)',    'users',         false],
        ['post_saves',        'post_id',                 'CHAR(26)',    'posts',         false],
        ['posts',             'cafe_id',                 'CHAR(26)',    'cafes',         true],
        ['posts',             'author_user_id',          'CHAR(26)',    'users',         false],
        ['posts',             'product_id',              'CHAR(26)',    'products',      true],
        ['posts',             'tagged_cafe_id',          'CHAR(26)',    'cafes',         true],
        ['product_addons',    'product_id',              'CHAR(26)',    'products',      false],
        ['product_likes',     'product_id',              'CHAR(26)',    'products',      false],
        ['product_likes',     'user_id',                 'CHAR(26)',    'users',         false],
        ['product_reviews',   'product_id',              'CHAR(26)',    'products',      false],
        ['product_reviews',   'customer_user_id',        'CHAR(26)',    'users',         false],
        ['product_sizes',     'product_id',              'CHAR(26)',    'products',      false],
        ['products',          'cafe_id',                 'CHAR(26)',    'cafes',         false],
        ['reports',           'reporter_user_id',        'CHAR(26)',    'users',         false],
        ['user_follows',      'follower_user_id',        'CHAR(26)',    'users',         false],
        ['user_follows',      'followed_user_id',        'CHAR(26)',    'users',         false],
    ];

    foreach ($fkColumns as [$table, $col, $type, $refTable, $nullable]) {
        $convertCol($table, $col, $type, $maps[$refTable], $nullable);
    }

    // Polymorphic reports.target_id
    $pdo->exec("ALTER TABLE reports ADD COLUMN target_id__new VARCHAR(32)");
    $rStmt = $pdo->prepare("UPDATE reports SET target_id__new = :new_id WHERE report_id = :rid");
    foreach ($pdo->query("SELECT report_id, target_type, target_id FROM reports")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $ref = match ($r['target_type']) {
            'post' => 'posts',
            'cafe' => 'cafes',
            'user' => 'users',
            default => null,
        };
        $newTarget = ($ref && isset($maps[$ref][(int) $r['target_id']]))
            ? $maps[$ref][(int) $r['target_id']]
            : (string) $r['target_id'];
        $rStmt->execute(['new_id' => $newTarget, 'rid' => $r['report_id']]);
    }
    $pdo->exec("ALTER TABLE reports DROP COLUMN target_id");
    $pdo->exec("ALTER TABLE reports RENAME COLUMN target_id__new TO target_id");
    $pdo->exec("ALTER TABLE reports ALTER COLUMN target_id SET NOT NULL");

    // Remap order_drafts.items JSONB IDs
    $dStmt = $pdo->prepare("UPDATE order_drafts SET items = :items WHERE draft_id = :did");
    foreach ($pdo->query("SELECT draft_id, items FROM order_drafts")->fetchAll(PDO::FETCH_ASSOC) as $d) {
        $items = json_decode((string) $d['items'], true);
        if (!is_array($items)) continue;
        foreach ($items as &$it) {
            if (!empty($it['product_id']) && isset($maps['products'][(int) $it['product_id']])) {
                $it['product_id'] = $maps['products'][(int) $it['product_id']];
            }
            if (!empty($it['size_id']) && isset($maps['product_sizes'][(int) $it['size_id']])) {
                $it['size_id'] = $maps['product_sizes'][(int) $it['size_id']];
            }
            if (!empty($it['addons']) && is_array($it['addons'])) {
                foreach ($it['addons'] as &$ad) {
                    if (!empty($ad['addon_id']) && isset($maps['product_addons'][(int) $ad['addon_id']])) {
                        $ad['addon_id'] = $maps['product_addons'][(int) $ad['addon_id']];
                    }
                }
                unset($ad);
            }
        }
        unset($it);
        $dStmt->execute(['items' => json_encode($items), 'did' => $d['draft_id']]);
    }

    // Remap notifications.link query IDs (/chat/conversation.php?id=1 -> ?id=CONV-..., etc.)
    $nStmt = $pdo->prepare("UPDATE notifications SET link = :link WHERE notification_id = :nid");
    foreach ($pdo->query("SELECT notification_id, link FROM notifications WHERE link IS NOT NULL")->fetchAll(PDO::FETCH_ASSOC) as $n) {
        $link = (string) $n['link'];
        $newLink = preg_replace_callback(
            '~^(/chat/conversation\.php\?id=|/orders/view\.php\?id=|/feed/post\.php\?id=|/cafes/view\.php\?id=|/menu/view\.php\?id=|/profile/view\.php\?id=)(\d+)(.*)$~',
            static function (array $m) use ($maps): string {
                $prefix = $m[1];
                $oldId = (int) $m[2];
                $tail = $m[3];
                $tbl = match (true) {
                    str_starts_with($prefix, '/chat/')    => 'conversations',
                    str_starts_with($prefix, '/orders/')  => 'orders',
                    str_starts_with($prefix, '/feed/')    => 'posts',
                    str_starts_with($prefix, '/cafes/')   => 'cafes',
                    str_starts_with($prefix, '/menu/')    => 'products',
                    str_starts_with($prefix, '/profile/') => 'users',
                    default => null,
                };
                $mapped = ($tbl && isset($maps[$tbl][$oldId])) ? $maps[$tbl][$oldId] : (string) $oldId;
                return $prefix . $mapped . $tail;
            },
            $link
        );
        if ($newLink !== $link) {
            $nStmt->execute(['link' => $newLink, 'nid' => $n['notification_id']]);
        }
    }

    // Re-add Primary Keys
    foreach ($transactionalTables as $table => $cfg) {
        $pdo->exec("ALTER TABLE \"{$table}\" ADD PRIMARY KEY (\"{$cfg['pk']}\")");
    }
    foreach ($ulidTables as $table => $pk) {
        $pdo->exec("ALTER TABLE \"{$table}\" ADD PRIMARY KEY (\"{$pk}\")");
    }
    $pdo->exec("ALTER TABLE order_statuses ADD PRIMARY KEY (status_id)");
    $pdo->exec("ALTER TABLE post_saves ADD PRIMARY KEY (user_id, post_id)");

    // Re-add all Foreign Keys
    foreach ($fkRows as $fk) {
        $pdo->exec("ALTER TABLE \"{$fk['table_name']}\" ADD CONSTRAINT \"{$fk['conname']}\" {$fk['def']}");
    }

    // Helpful indexes for cursor-based polling on messages & notifications
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_messages_conv_created ON messages (conversation_id, created_at, message_id)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_notifications_user_created ON notifications (user_id, created_at, notification_id)");

    $pdo->commit();
    echo "Migration 016 completed successfully!\n";
} catch (Throwable $e) {
    $pdo->rollBack();
    fwrite(STDERR, "Migration 016 FAILED and rolled back: " . $e->getMessage() . "\n");
    exit(1);
}
