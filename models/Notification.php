<?php
require_once __DIR__ . '/../config/IdGenerator.php';

class Notification {
    private PDO $pdo;

    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
    }

    public function create(string $user_id, string $body, string $link = ''): string {
        $notification_id = IdGenerator::transactional($this->pdo, 'notifications', 'notification_id', 'NTF');
        $sql = "INSERT INTO notifications (notification_id, user_id, body, link, created_at)
                VALUES (:notification_id, :user_id, :body, :link, clock_timestamp())";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["notification_id" => $notification_id, "user_id" => $user_id, "body" => $body, "link" => $link ?: null]);
        return $notification_id;
    }

    // Used by poll_notifications.php for browser push notifications —
    // only rows newer than the last one the client has already seen.
    public function getNewForUser(string $user_id, string $after_id) {
        $sql = "SELECT n.* FROM notifications n
                WHERE n.user_id = :user_id
                  AND (n.created_at, n.notification_id) > (
                      COALESCE((SELECT created_at FROM notifications WHERE notification_id = :after_id1), '9999-12-31'::timestamptz),
                      :after_id2
                  )
                ORDER BY n.created_at ASC, n.notification_id ASC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["user_id" => $user_id, "after_id1" => $after_id, "after_id2" => $after_id]);
        return $stmt->fetchAll();
    }

    public function getLatestId(string $user_id): string {
        $sql = "SELECT notification_id FROM notifications WHERE user_id = :user_id ORDER BY created_at DESC, notification_id DESC LIMIT 1";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["user_id" => $user_id]);
        $val = $stmt->fetchColumn();
        return $val ? (string) $val : '';
    }

    public function getForUser(string $user_id, int $limit = 50) {
        $sql = "SELECT * FROM notifications WHERE user_id = :user_id ORDER BY created_at DESC LIMIT :limit";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(":user_id", $user_id);
        $stmt->bindValue(":limit", $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function countUnread(string $user_id): int {
        $sql = "SELECT COUNT(*) FROM notifications WHERE user_id = :user_id AND is_read = FALSE";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["user_id" => $user_id]);
        return (int) $stmt->fetchColumn();
    }

    public function markAllRead(string $user_id): void {
        $sql = "UPDATE notifications SET is_read = TRUE WHERE user_id = :user_id AND is_read = FALSE";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["user_id" => $user_id]);
    }
}
