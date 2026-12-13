<?php
/**
 * Migration 026: Social café growth features — café amenities/vibes,
 * operating hours, loyalty stamp goals, cafe_bookmarks (Want to Try),
 * and cafe_stamps (Coffee Passport visited badges & stamp cards).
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
require_once __DIR__ . '/../config/IdGenerator.php';

$pdo = (new Database())->connect();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$pdo->beginTransaction();
try {
    // 1. Add vibe amenities, operating hours, and loyalty stamp config to cafes
    $pdo->exec("ALTER TABLE cafes ADD COLUMN IF NOT EXISTS amenities TEXT[] NOT NULL DEFAULT '{}'");
    $pdo->exec("ALTER TABLE cafes ADD COLUMN IF NOT EXISTS open_time VARCHAR(5) NOT NULL DEFAULT '08:00'");
    $pdo->exec("ALTER TABLE cafes ADD COLUMN IF NOT EXISTS close_time VARCHAR(5) NOT NULL DEFAULT '22:00'");
    $pdo->exec("ALTER TABLE cafes ADD COLUMN IF NOT EXISTS is_open_override BOOLEAN DEFAULT NULL");
    $pdo->exec("ALTER TABLE cafes ADD COLUMN IF NOT EXISTS stamp_goal INT NOT NULL DEFAULT 5");
    $pdo->exec("ALTER TABLE cafes ADD COLUMN IF NOT EXISTS stamp_reward VARCHAR(120) NOT NULL DEFAULT 'Free Signature Drink'");

    // 2. Want-to-Try café bucket list
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS cafe_bookmarks (
            bookmark_id CHAR(26) PRIMARY KEY,
            user_id     CHAR(26) NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
            cafe_id     CHAR(26) NOT NULL REFERENCES cafes(cafe_id) ON DELETE CASCADE,
            created_at  TIMESTAMPTZ NOT NULL DEFAULT NOW(),
            UNIQUE (user_id, cafe_id)
        )
    ");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_cafe_bookmarks_user ON cafe_bookmarks (user_id, created_at DESC)");

    // 3. Coffee Passport visited badges + stamp progress
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS cafe_stamps (
            stamp_id        CHAR(26) PRIMARY KEY,
            user_id         CHAR(26) NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
            cafe_id         CHAR(26) NOT NULL REFERENCES cafes(cafe_id) ON DELETE CASCADE,
            visits_count    INT NOT NULL DEFAULT 0,
            stamps_count    INT NOT NULL DEFAULT 0,
            rewards_earned  INT NOT NULL DEFAULT 0,
            last_visited_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
            UNIQUE (user_id, cafe_id)
        )
    ");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_cafe_stamps_user ON cafe_stamps (user_id, last_visited_at DESC)");

    // 4. Seed sensible default amenities for cafes that currently have none
    $pdo->exec("
        UPDATE cafes
        SET amenities = ARRAY['wifi', 'outlets', 'study', 'aircon']::text[]
        WHERE amenities = '{}' OR amenities IS NULL
    ");

    // 5. Backfill cafe_stamps from existing Completed orders so existing customers
    //    immediately see their Coffee Passport badges and stamp counts!
    $rows = $pdo->query("
        SELECT o.customer_user_id, o.cafe_id, COUNT(*) AS cnt, MAX(o.created_at) AS last_at
        FROM orders o
        JOIN order_statuses os ON os.status_id = o.status_id
        WHERE os.status_label = 'Completed'
        GROUP BY o.customer_user_id, o.cafe_id
    ")->fetchAll(PDO::FETCH_ASSOC);

    $ins = $pdo->prepare("
        INSERT INTO cafe_stamps (stamp_id, user_id, cafe_id, visits_count, stamps_count, rewards_earned, last_visited_at)
        VALUES (:sid, :uid, :cid, :visits, :stamps, :rewards, :last_at)
        ON CONFLICT (user_id, cafe_id) DO NOTHING
    ");
    foreach ($rows as $r) {
        $visits = (int) $r['cnt'];
        $goal = 5;
        $rewards = intdiv($visits, $goal);
        $stamps = $visits % $goal;
        $ins->execute([
            ':sid'     => IdGenerator::ulid(),
            ':uid'     => $r['customer_user_id'],
            ':cid'     => $r['cafe_id'],
            ':visits'  => $visits,
            ':stamps'  => $stamps,
            ':rewards' => $rewards,
            ':last_at' => $r['last_at'],
        ]);
    }

    $pdo->commit();
    echo "Migration 026 completed (" . count($rows) . " passport badge records backfilled).\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Migration 026 failed: " . $e->getMessage() . "\n");
    exit(1);
}
