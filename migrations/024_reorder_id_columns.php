<?php
/**
 * Migration 024: Reorder table columns so primary key IDs are first and
 * foreign-key / relation IDs follow immediately as priority columns.
 *
 * Usage:
 *   php migrations/024_reorder_id_columns.php --dry-run
 *   php migrations/024_reorder_id_columns.php
 */

// Load .env if DB_HOST is not already set in environment
if (!getenv('DB_HOST')) {
    $envFile = __DIR__ . '/../.env';
    if (file_exists($envFile)) {
        foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
                continue;
            }
            [$k, $v] = explode('=', $line, 2);
            $k = trim($k);
            $v = trim($v);
            if ((str_starts_with($v, '"') && str_ends_with($v, '"')) || (str_starts_with($v, "'") && str_ends_with($v, "'"))) {
                $v = substr($v, 1, -1);
            }
            putenv("$k=$v");
        }
    }
}

require_once __DIR__ . '/../config/Database.php';

$dryRun = in_array('--dry-run', $argv ?? [], true);

$pdo = (new Database())->connect();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// Priority ID columns per table (PK first, then relation/FK IDs).
// Any remaining columns keep their existing relative order.
$priorityColumns = [
    'users'             => ['user_id'],
    'cafes'             => ['cafe_id', 'owner_user_id'],
    'products'          => ['product_id', 'cafe_id'],
    'product_sizes'     => ['size_id', 'product_id'],
    'product_addons'    => ['addon_id', 'product_id'],
    'product_likes'     => ['like_id', 'product_id', 'user_id'],
    'product_reviews'   => ['review_id', 'product_id', 'customer_user_id'],
    'cafe_reviews'      => ['review_id', 'cafe_id', 'customer_user_id'],
    'follows'           => ['follow_id', 'customer_user_id', 'cafe_id'],
    'user_follows'      => ['user_follow_id', 'follower_user_id', 'followed_user_id'],
    'posts'             => ['post_id', 'cafe_id', 'author_user_id', 'product_id', 'tagged_cafe_id'],
    'post_images'       => ['post_image_id', 'post_id'],
    'post_comments'     => ['comment_id', 'post_id', 'user_id'],
    'post_likes'        => ['like_id', 'post_id', 'user_id'],
    'post_saves'        => ['user_id', 'post_id'],
    'conversations'     => ['conversation_id', 'customer_user_id', 'cafe_id', 'assigned_seller_user_id', 'peer_user_id', 'customer_last_read_id', 'seller_last_read_id', 'last_message_id'],
    'messages'          => ['message_id', 'conversation_id', 'sender_user_id', 'order_id', 'reply_to_message_id'],
    'message_reactions' => ['reaction_id', 'message_id', 'user_id'],
    'order_statuses'    => ['status_id'],
    'orders'            => ['order_id', 'conversation_id', 'customer_user_id', 'cafe_id', 'status_id'],
    'order_items'       => ['order_item_id', 'order_id', 'product_id', 'size_id'],
    'order_item_addons' => ['order_item_addon_id', 'order_item_id', 'addon_id'],
    'order_events'      => ['event_id', 'order_id', 'actor_user_id'],
    'order_drafts'      => ['draft_id', 'conversation_id', 'customer_user_id'],
    'notifications'     => ['notification_id', 'user_id'],
    'reports'           => ['report_id', 'reporter_user_id', 'target_id'],
];

// Fetch current columns with exact PostgreSQL types, defaults, and NOT NULL
$colRows = $pdo->query("
    SELECT
        c.relname AS table_name,
        a.attnum,
        a.attname AS column_name,
        pg_catalog.format_type(a.atttypid, a.atttypmod) AS data_type,
        a.attnotnull AS not_null,
        pg_get_expr(d.adbin, d.adrelid) AS default_expr
    FROM pg_attribute a
    JOIN pg_class c ON c.oid = a.attrelid
    JOIN pg_namespace n ON n.oid = c.relnamespace
    LEFT JOIN pg_attrdef d ON d.adrelid = a.attrelid AND d.adnum = a.attnum
    WHERE n.nspname = 'public'
      AND c.relkind = 'r'
      AND a.attnum > 0
      AND NOT a.attisdropped
    ORDER BY c.relname, a.attnum
")->fetchAll(PDO::FETCH_ASSOC);

$tableCols = [];
foreach ($colRows as $r) {
    $tableCols[$r['table_name']][] = $r;
}

// Determine which tables actually need reordering
$tablesToReorder = [];
foreach ($priorityColumns as $table => $prio) {
    if (!isset($tableCols[$table])) {
        continue;
    }
    $currentCols = array_column($tableCols[$table], 'column_name');
    $prioPresent = array_values(array_filter($prio, fn($c) => in_array($c, $currentCols, true)));
    $rest = array_values(array_filter($currentCols, fn($c) => !in_array($c, $prioPresent, true)));
    $targetOrder = array_merge($prioPresent, $rest);
    if ($currentCols !== $targetOrder) {
        $tablesToReorder[$table] = $targetOrder;
    }
}

if (empty($tablesToReorder)) {
    echo "All tables already have their ID columns in priority order.\n";
    exit(0);
}

echo "Tables to reorder: " . count($tablesToReorder) . "\n";
foreach ($tablesToReorder as $t => $order) {
    echo "  - $t: " . implode(', ', $order) . "\n";
}

// Fetch all constraints in public schema
$constraints = $pdo->query("
    SELECT
        c.relname AS table_name,
        con.conname,
        con.contype,
        pg_get_constraintdef(con.oid, true) AS def
    FROM pg_constraint con
    JOIN pg_class c ON c.oid = con.conrelid
    JOIN pg_namespace n ON n.oid = c.relnamespace
    WHERE n.nspname = 'public'
    ORDER BY c.relname, con.contype, con.conname
")->fetchAll(PDO::FETCH_ASSOC);

// Fetch all non-constraint indexes in public schema
$indexes = $pdo->query("
    SELECT i.tablename AS table_name, i.indexname, i.indexdef
    FROM pg_indexes i
    WHERE i.schemaname = 'public'
      AND NOT EXISTS (
          SELECT 1
          FROM pg_constraint con
          JOIN pg_namespace n ON n.oid = con.connamespace
          WHERE n.nspname = 'public'
            AND con.conname = i.indexname
      )
    ORDER BY i.tablename, i.indexname
")->fetchAll(PDO::FETCH_ASSOC);

// Record pre-migration row counts
$preCounts = [];
foreach (array_keys($tablesToReorder) as $t) {
    $preCounts[$t] = (int) $pdo->query("SELECT COUNT(*) FROM \"{$t}\"")->fetchColumn();
}

$fkConstraints = array_values(array_filter($constraints, fn($c) => $c['contype'] === 'f'));
$nonFkByTable = [];
foreach ($constraints as $c) {
    if ($c['contype'] !== 'f') {
        $nonFkByTable[$c['table_name']][] = $c;
    }
}
$indexesByTable = [];
foreach ($indexes as $ix) {
    $indexesByTable[$ix['table_name']][] = $ix;
}

if ($dryRun) {
    echo "\n[DRY RUN] Pre-migration row counts:\n";
    foreach ($preCounts as $t => $cnt) {
        echo "  $t: $cnt rows\n";
    }
    echo "[DRY RUN] Would drop " . count($fkConstraints) . " foreign keys, rebuild " . count($tablesToReorder) . " tables, and restore all constraints & indexes.\n";
    exit(0);
}

$pdo->beginTransaction();
try {
    // 1. Drop all foreign key constraints in public so tables can be rebuilt cleanly
    foreach ($fkConstraints as $fk) {
        $pdo->exec("ALTER TABLE \"{$fk['table_name']}\" DROP CONSTRAINT IF EXISTS \"{$fk['conname']}\"");
    }

    // 2. Rebuild each table with the new column order
    foreach ($tablesToReorder as $table => $targetOrder) {
        $colMap = [];
        foreach ($tableCols[$table] as $colDef) {
            $colMap[$colDef['column_name']] = $colDef;
        }

        $colDefsSql = [];
        $quotedCols = [];
        foreach ($targetOrder as $colName) {
            $meta = $colMap[$colName];
            $def = "\"{$colName}\" {$meta['data_type']}";
            if ($meta['default_expr'] !== null) {
                $def .= " DEFAULT {$meta['default_expr']}";
            }
            if ($meta['not_null']) {
                $def .= " NOT NULL";
            }
            $colDefsSql[] = $def;
            $quotedCols[] = "\"{$colName}\"";
        }

        $tmpTable = "{$table}__reordered";
        $colList = implode(', ', $quotedCols);

        $pdo->exec("DROP TABLE IF EXISTS \"{$tmpTable}\"");
        $pdo->exec("CREATE TABLE \"{$tmpTable}\" (\n  " . implode(",\n  ", $colDefsSql) . "\n)");
        $pdo->exec("INSERT INTO \"{$tmpTable}\" ({$colList}) SELECT {$colList} FROM \"{$table}\"");
        $pdo->exec("DROP TABLE \"{$table}\"");
        $pdo->exec("ALTER TABLE \"{$tmpTable}\" RENAME TO \"{$table}\"");

        // Restore PK, UNIQUE, and CHECK constraints for this table
        foreach ($nonFkByTable[$table] ?? [] as $con) {
            $pdo->exec("ALTER TABLE \"{$table}\" ADD CONSTRAINT \"{$con['conname']}\" {$con['def']}");
        }

        // Restore non-constraint indexes for this table
        foreach ($indexesByTable[$table] ?? [] as $ix) {
            $pdo->exec($ix['indexdef']);
        }
    }

    // 3. Restore all foreign key constraints
    foreach ($fkConstraints as $fk) {
        $pdo->exec("ALTER TABLE \"{$fk['table_name']}\" ADD CONSTRAINT \"{$fk['conname']}\" {$fk['def']}");
    }

    // 4. Verify row counts before committing
    foreach ($preCounts as $t => $expected) {
        $actual = (int) $pdo->query("SELECT COUNT(*) FROM \"{$t}\"")->fetchColumn();
        if ($actual !== $expected) {
            throw new RuntimeException("Row count mismatch on {$t}: expected {$expected}, got {$actual}");
        }
    }

    $pdo->commit();
    echo "Successfully reordered ID columns for " . count($tablesToReorder) . " tables.\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Migration failed (rolled back): " . $e->getMessage() . "\n");
    exit(1);
}
