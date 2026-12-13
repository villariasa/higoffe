<?php
require_once __DIR__ . '/../config/IdGenerator.php';

class CafePassport {
    private PDO $pdo;

    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
    }

    public function isBookmarked(string $user_id, string $cafe_id): bool {
        $stmt = $this->pdo->prepare("SELECT 1 FROM cafe_bookmarks WHERE user_id = :u AND cafe_id = :c");
        $stmt->execute(['u' => $user_id, 'c' => $cafe_id]);
        return (bool) $stmt->fetchColumn();
    }

    public function toggleBookmark(string $user_id, string $cafe_id): bool {
        if ($this->isBookmarked($user_id, $cafe_id)) {
            $this->pdo->prepare("DELETE FROM cafe_bookmarks WHERE user_id = :u AND cafe_id = :c")
                ->execute(['u' => $user_id, 'c' => $cafe_id]);
            return false;
        }
        $bid = IdGenerator::ulid();
        $this->pdo->prepare("
            INSERT INTO cafe_bookmarks (bookmark_id, user_id, cafe_id)
            VALUES (:bid, :u, :c)
            ON CONFLICT (user_id, cafe_id) DO NOTHING
        ")->execute(['bid' => $bid, 'u' => $user_id, 'c' => $cafe_id]);
        return true;
    }

    public function getBookmarks(string $user_id): array {
        $sql = "SELECT b.bookmark_id, b.created_at AS bookmarked_at, c.*
                FROM cafe_bookmarks b
                JOIN cafes c ON c.cafe_id = b.cafe_id
                WHERE b.user_id = :u
                ORDER BY b.created_at DESC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['u' => $user_id]);
        return $stmt->fetchAll();
    }

    public function getStampForCafe(string $user_id, string $cafe_id): ?array {
        $stmt = $this->pdo->prepare("SELECT * FROM cafe_stamps WHERE user_id = :u AND cafe_id = :c");
        $stmt->execute(['u' => $user_id, 'c' => $cafe_id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function getPassportForUser(string $user_id): array {
        $sql = "SELECT s.*, c.cafe_name, c.logo_url, c.address, c.stamp_goal, c.stamp_reward
                FROM cafe_stamps s
                JOIN cafes c ON c.cafe_id = s.cafe_id
                WHERE s.user_id = :u
                ORDER BY s.last_visited_at DESC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['u' => $user_id]);
        return $stmt->fetchAll();
    }

    /**
     * Award a visit/stamp when an order at $cafe_id is completed.
     * Returns ['visits' => int, 'stamps' => int, 'goal' => int, 'reward_unlocked' => bool, 'reward_label' => string].
     */
    public function awardVisit(string $user_id, string $cafe_id): array {
        $cStmt = $this->pdo->prepare("SELECT stamp_goal, stamp_reward FROM cafes WHERE cafe_id = :c");
        $cStmt->execute(['c' => $cafe_id]);
        $cafeRow = $cStmt->fetch();
        $goal = max(2, (int) ($cafeRow['stamp_goal'] ?? 5));
        $rewardLabel = (string) ($cafeRow['stamp_reward'] ?? 'Free Signature Drink');

        $existing = $this->getStampForCafe($user_id, $cafe_id);
        $prevVisits = $existing ? (int) $existing['visits_count'] : 0;
        $prevStamps = $existing ? (int) $existing['stamps_count'] : 0;
        $prevRewards = $existing ? (int) $existing['rewards_earned'] : 0;

        $newVisits = $prevVisits + 1;
        $newStamps = $prevStamps + 1;
        $rewardUnlocked = false;
        $newRewards = $prevRewards;

        if ($newStamps >= $goal) {
            $newStamps = 0;
            $newRewards++;
            $rewardUnlocked = true;
        }

        if ($existing) {
            $this->pdo->prepare("
                UPDATE cafe_stamps
                SET visits_count = :v, stamps_count = :s, rewards_earned = :r, last_visited_at = NOW()
                WHERE user_id = :u AND cafe_id = :c
            ")->execute([
                'v' => $newVisits,
                's' => $newStamps,
                'r' => $newRewards,
                'u' => $user_id,
                'c' => $cafe_id,
            ]);
        } else {
            $this->pdo->prepare("
                INSERT INTO cafe_stamps (stamp_id, user_id, cafe_id, visits_count, stamps_count, rewards_earned, last_visited_at)
                VALUES (:sid, :u, :c, :v, :s, :r, NOW())
            ")->execute([
                'sid' => IdGenerator::ulid(),
                'u'   => $user_id,
                'c'   => $cafe_id,
                'v'   => $newVisits,
                's'   => $newStamps,
                'r'   => $newRewards,
            ]);
        }

        return [
            'visits'          => $newVisits,
            'stamps'          => $newStamps,
            'goal'            => $goal,
            'rewards_earned'  => $newRewards,
            'reward_unlocked' => $rewardUnlocked,
            'reward_label'    => $rewardLabel,
        ];
    }
}
