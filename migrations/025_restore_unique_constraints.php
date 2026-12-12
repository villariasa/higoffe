<?php
/**
 * Migration 025: Restore composite UNIQUE constraints required by ON CONFLICT
 * clauses (order_drafts, cafe_reviews, product_reviews, message_reactions)
 * that were dropped when ID columns were replaced in Migration 016.
 *
 * Usage:
 *   php migrations/025_restore_unique_constraints.php
 */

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

$pdo = (new Database())->connect();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$specs = [
    [
        'table'   => 'order_drafts',
        'pk'      => 'draft_id',
        'order'   => 'updated_at DESC, draft_id DESC',
        'cols'    => ['conversation_id', 'customer_user_id'],
        'conname' => 'order_drafts_conversation_id_customer_user_id_key',
    ],
    [
        'table'   => 'cafe_reviews',
        'pk'      => 'review_id',
        'order'   => 'created_at DESC, review_id DESC',
        'cols'    => ['cafe_id', 'customer_user_id'],
        'conname' => 'cafe_reviews_cafe_id_customer_user_id_key',
    ],
    [
        'table'   => 'product_reviews',
        'pk'      => 'review_id',
        'order'   => 'created_at DESC, review_id DESC',
        'cols'    => ['product_id', 'customer_user_id'],
        'conname' => 'product_reviews_product_id_customer_user_id_key',
    ],
    [
        'table'   => 'message_reactions',
        'pk'      => 'reaction_id',
        'order'   => 'created_at DESC, reaction_id DESC',
        'cols'    => ['message_id', 'user_id'],
        'conname' => 'message_reactions_message_id_user_id_key',
    ],
];

$pdo->beginTransaction();
try {
    foreach ($specs as $s) {
        $table = $s['table'];
        $colsList = implode(', ', $s['cols']);
        $conname = $s['conname'];

        // Check if any unique constraint or unique index already covers these exact columns
        $exists = $pdo->prepare("
            SELECT 1
            FROM pg_constraint con
            JOIN pg_class c ON c.oid = con.conrelid
            JOIN pg_namespace n ON n.oid = c.relnamespace
            WHERE n.nspname = 'public'
              AND c.relname = :t
              AND con.contype IN ('u', 'p')
              AND con.conname = :cn
        ");
        $exists->execute([':t' => $table, ':cn' => $conname]);
        if ($exists->fetchColumn()) {
            echo "Constraint {$conname} already exists on {$table}.\n";
            continue;
        }

        // Remove any duplicate rows, keeping the most recent row per key tuple
        $delSql = "
            DELETE FROM \"{$table}\"
            WHERE \"{$s['pk']}\" IN (
                SELECT \"{$s['pk']}\"
                FROM (
                    SELECT \"{$s['pk']}\",
                           ROW_NUMBER() OVER (PARTITION BY {$colsList} ORDER BY {$s['order']}) AS rn
                    FROM \"{$table}\"
                ) ranked
                WHERE ranked.rn > 1
            )
        ";
        $deleted = $pdo->exec($delSql);
        if ($deleted > 0) {
            echo "Deduplicated {$deleted} row(s) from {$table}.\n";
        }

        $pdo->exec("ALTER TABLE \"{$table}\" ADD CONSTRAINT \"{$conname}\" UNIQUE ({$colsList})");
        echo "Added UNIQUE ({$colsList}) as {$conname} on {$table}.\n";
    }

    $pdo->commit();
    echo "Migration 025 completed.\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Migration 025 failed: " . $e->getMessage() . "\n");
    exit(1);
}
