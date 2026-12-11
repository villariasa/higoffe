<?php
// Application-level ID generator — zero AUTO_INCREMENT / SERIAL / predictable
// sequential IDs anywhere in the database.
//
// - Master data & junction tables: 26-char uppercase Crockford Base32 ULID
//   (time-ordered, collision-resistant, globally unique).
// - Transactional tables: human-readable PREFIX-YYYYMMDD-XXXXX identifiers
//   with DB uniqueness check and collision-retry logic.
class IdGenerator {
    private const CROCKFORD = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
    private static int $lastMs = 0;
    private static string $lastRand = '';

    /**
     * Generate a 26-character uppercase Crockford Base32 ULID.
     * Monotonic within the same millisecond in the same PHP process.
     */
    public static function ulid(): string {
        $ms = (int) floor(microtime(true) * 1000);
        if ($ms === self::$lastMs && self::$lastRand !== '') {
            self::$lastRand = self::incrementBase32(self::$lastRand);
            $randPart = self::$lastRand;
        } else {
            self::$lastMs = $ms;
            $randPart = self::randomBase32(16);
            self::$lastRand = $randPart;
        }
        return self::encodeTime($ms, 10) . $randPart;
    }

    /**
     * Generate a human-readable transactional ID: PREFIX-YYYYMMDD-XXXXX.
     * Enforces uniqueness against the target table with retry logic.
     */
    public static function transactional(PDO $pdo, string $table, string $pk_column, string $prefix, int $max_attempts = 8): string {
        $date = gmdate('Ymd');
        $prefix = strtoupper($prefix);
        $stmt = $pdo->prepare("SELECT 1 FROM {$table} WHERE {$pk_column} = :id LIMIT 1");
        for ($i = 0; $i < $max_attempts; $i++) {
            $candidate = $prefix . '-' . $date . '-' . self::randomBase32(5);
            $stmt->execute(['id' => $candidate]);
            if (!$stmt->fetchColumn()) {
                return $candidate;
            }
        }
        // Fallback to longer suffix if 8 collisions ever occurred
        return $prefix . '-' . $date . '-' . self::randomBase32(8);
    }

    public static function isValid(?string $id): bool {
        if ($id === null) return false;
        $id = trim($id);
        return $id !== '' && (bool) preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id);
    }

    private static function encodeTime(int $ms, int $len): string {
        $chars = self::CROCKFORD;
        $out = '';
        for ($i = $len - 1; $i >= 0; $i--) {
            $mod = $ms % 32;
            $out = $chars[$mod] . $out;
            $ms = intdiv($ms, 32);
        }
        return $out;
    }

    private static function randomBase32(int $len): string {
        $chars = self::CROCKFORD;
        $bytes = random_bytes($len);
        $out = '';
        for ($i = 0; $i < $len; $i++) {
            $out .= $chars[ord($bytes[$i]) & 31];
        }
        return $out;
    }

    private static function incrementBase32(string $s): string {
        $chars = self::CROCKFORD;
        $arr = str_split($s);
        for ($i = count($arr) - 1; $i >= 0; $i--) {
            $pos = strpos($chars, $arr[$i]);
            if ($pos === false) {
                $arr[$i] = '0';
                continue;
            }
            if ($pos < 31) {
                $arr[$i] = $chars[$pos + 1];
                return implode('', $arr);
            }
            $arr[$i] = '0';
        }
        return self::randomBase32(strlen($s));
    }
}
