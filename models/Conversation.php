<?php
require_once __DIR__ . '/../config/IdGenerator.php';

class Conversation {
    private PDO $pdo;

    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
    }

    public function getById(string $conversation_id) {
        $sql = "SELECT * FROM conversations WHERE conversation_id = :conversation_id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["conversation_id" => $conversation_id]);
        return $stmt->fetch();
    }

    // One persistent thread per (customer, cafe). If it was previously resolved,
    // reopen it into the seller's waiting queue with a session divider.
    public function startOrReuse(string $customer_user_id, string $cafe_id): string {
        $existing = $this->pdo->prepare(
            "SELECT conversation_id, status FROM conversations
             WHERE customer_user_id = :customer_user_id AND cafe_id = :cafe_id AND conversation_type = 'cafe'
             ORDER BY conversation_id ASC LIMIT 1"
        );
        $existing->execute(["customer_user_id" => $customer_user_id, "cafe_id" => $cafe_id]);
        $row = $existing->fetch();
        if ($row) {
            $cid = (string) $row['conversation_id'];
            if ($row['status'] === 'resolved') {
                $this->reopenWithDivider($cid, $customer_user_id);
            }
            return $cid;
        }

        $conversation_id = IdGenerator::transactional($this->pdo, 'conversations', 'conversation_id', 'CONV');
        $sql = "INSERT INTO conversations (conversation_id, customer_user_id, cafe_id) VALUES (:conversation_id, :customer_user_id, :cafe_id)";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["conversation_id" => $conversation_id, "customer_user_id" => $customer_user_id, "cafe_id" => $cafe_id]);
        return $conversation_id;
    }

    public function reopenWithDivider(string $conversation_id, string $actor_user_id): void {
        $upd = $this->pdo->prepare(
            "UPDATE conversations SET status = 'waiting', assigned_seller_user_id = NULL WHERE conversation_id = :id AND status = 'resolved'"
        );
        $upd->execute(['id' => $conversation_id]);
        if ($upd->rowCount() === 1) {
            require_once __DIR__ . '/Message.php';
            $msg = new Message($this->pdo);
            $mid = $msg->createSystem($conversation_id, $actor_user_id, 'New inquiry · ' . date('M j, g:i A'));
            $this->touchLastMessageAt($conversation_id, $mid);
        }
    }

    public function requeueIfResolved(string $conversation_id, string $sender_user_id, string $role): void {
        if ($role !== 'customer') return;
        $conv = $this->getById($conversation_id);
        if ($conv && ($conv['conversation_type'] ?? 'cafe') === 'cafe' && $conv['status'] === 'resolved') {
            $this->reopenWithDivider($conversation_id, $sender_user_id);
        }
    }

    // Waiting queue, oldest first — this IS the "queue organized by
    // waiting time" requirement, no special infra needed.
    public function getWaitingQueue(string $cafe_id) {
        $sql = "SELECT cv.*, u.full_name AS customer_name, u.avatar_url AS customer_avatar_url
                FROM conversations cv
                JOIN users u ON cv.customer_user_id = u.user_id
                WHERE cv.cafe_id = :cafe_id AND cv.status = 'waiting'
                ORDER BY cv.created_at ASC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["cafe_id" => $cafe_id]);
        return $stmt->fetchAll();
    }

    public function getActiveForSeller(string $seller_user_id) {
        $sql = "SELECT cv.*,
                       u.full_name AS customer_name, u.avatar_url AS customer_avatar_url, u.last_active_at AS other_last_active_at,
                       lm.body AS last_message_body, lm.message_type AS last_message_type, lm.sender_user_id AS last_message_sender_id,
                       (SELECT COUNT(*) FROM messages m
                        WHERE m.conversation_id = cv.conversation_id
                          AND (slr.message_id IS NULL OR (m.created_at, m.message_id) > (slr.created_at, slr.message_id))
                          AND m.sender_user_id != :uid_unread
                          AND m.is_deleted = FALSE) AS unread_count,
                       ao.order_id AS active_order_id, ao.status_label AS active_order_status, ao.total_amount AS active_order_total
                FROM conversations cv
                JOIN users u ON cv.customer_user_id = u.user_id
                LEFT JOIN messages lm ON lm.message_id = cv.last_message_id
                LEFT JOIN messages slr ON slr.message_id = cv.seller_last_read_id
                LEFT JOIN LATERAL (
                    SELECT o.order_id, os.status_label, o.total_amount
                    FROM orders o
                    JOIN order_statuses os ON o.status_id = os.status_id
                    WHERE o.conversation_id = cv.conversation_id
                      AND os.status_label NOT IN ('Completed', 'Cancelled')
                    ORDER BY o.created_at DESC LIMIT 1
                ) ao ON TRUE
                WHERE cv.assigned_seller_user_id = :seller_user_id AND cv.status = 'active'
                ORDER BY cv.last_message_at DESC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["seller_user_id" => $seller_user_id, "uid_unread" => $seller_user_id]);
        return $stmt->fetchAll();
    }

    public function getResolvedForCafe(string $cafe_id) {
        $sql = "SELECT cv.*, u.full_name AS customer_name, u.avatar_url AS customer_avatar_url
                FROM conversations cv
                JOIN users u ON cv.customer_user_id = u.user_id
                WHERE cv.cafe_id = :cafe_id AND cv.status = 'resolved'
                ORDER BY cv.last_message_at DESC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["cafe_id" => $cafe_id]);
        return $stmt->fetchAll();
    }

    public function isParticipant(?array $conv, string $user_id, string $role): bool {
        if (!$conv) return false;
        if (($conv['conversation_type'] ?? 'cafe') === 'peer') {
            return (string) $conv['customer_user_id'] === $user_id || (string) ($conv['peer_user_id'] ?? '') === $user_id;
        }
        return ($role === 'customer' && (string) $conv['customer_user_id'] === $user_id)
            || ($role === 'seller' && (string) ($conv['assigned_seller_user_id'] ?? '') === $user_id);
    }

    public function viewerSlot(array $conv, string $user_id, string $role): string {
        if (($conv['conversation_type'] ?? 'cafe') === 'peer') {
            return (string) $conv['customer_user_id'] === $user_id ? 'customer' : 'seller';
        }
        return $role === 'seller' ? 'seller' : 'customer';
    }

    public function startOrReusePeer(string $user_a, string $user_b): string {
        $u1 = strcmp($user_a, $user_b) <= 0 ? $user_a : $user_b;
        $u2 = strcmp($user_a, $user_b) <= 0 ? $user_b : $user_a;
        $find = $this->pdo->prepare(
            "SELECT conversation_id FROM conversations
             WHERE conversation_type = 'peer' AND customer_user_id = :u1 AND peer_user_id = :u2
             LIMIT 1"
        );
        $find->execute([':u1' => $u1, ':u2' => $u2]);
        $existing = $find->fetchColumn();
        if ($existing) {
            return (string) $existing;
        }
        $conversation_id = IdGenerator::transactional($this->pdo, 'conversations', 'conversation_id', 'CONV');
        $ins = $this->pdo->prepare(
            "INSERT INTO conversations (conversation_id, customer_user_id, cafe_id, peer_user_id, conversation_type, status)
             VALUES (:id, :u1, NULL, :u2, 'peer', 'active')"
        );
        $ins->execute([':id' => $conversation_id, ':u1' => $u1, ':u2' => $u2]);
        return $conversation_id;
    }

    public function getForCustomer(string $customer_user_id) {
        $sql = "SELECT cv.*,
                       c.cafe_name,
                       c.logo_url,
                       lm.body AS last_message_body,
                       lm.message_type AS last_message_type,
                       lm.sender_user_id AS last_message_sender_id,
                       ao.order_id AS active_order_id,
                       ao.status_label AS active_order_status,
                       ao.total_amount AS active_order_total,
                       ao.payment_status AS active_payment_status,
                       (SELECT COUNT(*) FROM messages m
                        LEFT JOIN messages lr ON lr.message_id = (
                            CASE
                                WHEN cv.conversation_type = 'peer' AND cv.peer_user_id = :uid_slot THEN cv.seller_last_read_id
                                ELSE cv.customer_last_read_id
                            END
                        )
                        WHERE m.conversation_id = cv.conversation_id
                          AND m.sender_user_id != :uid_unread
                          AND m.is_deleted = FALSE
                          AND (lr.message_id IS NULL OR (m.created_at, m.message_id) > (lr.created_at, lr.message_id))) AS unread_count,
                       CASE
                           WHEN cv.conversation_type = 'peer' AND cv.customer_user_id = :uid1 THEN peer.full_name
                           WHEN cv.conversation_type = 'peer' AND cv.peer_user_id = :uid2 THEN cu.full_name
                           ELSE NULL
                       END AS peer_name,
                       CASE
                           WHEN cv.conversation_type = 'peer' AND cv.customer_user_id = :uid3 THEN peer.avatar_url
                           WHEN cv.conversation_type = 'peer' AND cv.peer_user_id = :uid4 THEN cu.avatar_url
                           ELSE NULL
                       END AS peer_avatar_url,
                       CASE
                           WHEN cv.conversation_type = 'peer' AND cv.customer_user_id = :uid5 THEN peer.last_active_at
                           WHEN cv.conversation_type = 'peer' AND cv.peer_user_id = :uid6 THEN cu.last_active_at
                           ELSE seller.last_active_at
                       END AS other_last_active_at
                FROM conversations cv
                LEFT JOIN cafes c ON cv.cafe_id = c.cafe_id
                LEFT JOIN messages lm ON lm.message_id = cv.last_message_id
                LEFT JOIN LATERAL (
                    SELECT o.order_id, os.status_label, o.total_amount, o.payment_status
                    FROM orders o
                    JOIN order_statuses os ON o.status_id = os.status_id
                    WHERE o.conversation_id = cv.conversation_id
                      AND os.status_label NOT IN ('Completed', 'Cancelled')
                    ORDER BY o.created_at DESC LIMIT 1
                ) ao ON TRUE
                LEFT JOIN users seller ON cv.assigned_seller_user_id = seller.user_id
                LEFT JOIN users cu ON cv.customer_user_id = cu.user_id
                LEFT JOIN users peer ON cv.peer_user_id = peer.user_id
                WHERE (cv.conversation_type = 'cafe' AND cv.customer_user_id = :uid7)
                   OR (cv.conversation_type = 'peer' AND (cv.customer_user_id = :uid8 OR cv.peer_user_id = :uid9))
                ORDER BY cv.last_message_at DESC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':uid_unread' => $customer_user_id, ':uid_slot' => $customer_user_id,
            ':uid1' => $customer_user_id, ':uid2' => $customer_user_id,
            ':uid3' => $customer_user_id, ':uid4' => $customer_user_id,
            ':uid5' => $customer_user_id, ':uid6' => $customer_user_id,
            ':uid7' => $customer_user_id, ':uid8' => $customer_user_id, ':uid9' => $customer_user_id,
        ]);
        return $stmt->fetchAll();
    }

    // Atomic claim — exactly one seller can win this even if two click
    // "Accept" at the same instant. See plan §4 / §8 scenario 1.
    public function claim(string $conversation_id, string $seller_user_id): bool {
        $sql = "UPDATE conversations
                SET assigned_seller_user_id = :seller_user_id, status = 'active'
                WHERE conversation_id = :conversation_id AND assigned_seller_user_id IS NULL";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["seller_user_id" => $seller_user_id, "conversation_id" => $conversation_id]);
        return $stmt->rowCount() === 1;
    }

    public function resolve(string $conversation_id): bool {
        $sql = "UPDATE conversations SET status = 'resolved' WHERE conversation_id = :conversation_id";
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute(["conversation_id" => $conversation_id]);
    }

    public function touchLastMessageAt(string $conversation_id, ?string $last_message_id = null): void {
        if ($last_message_id !== null && $last_message_id !== '') {
            $sql = "UPDATE conversations SET last_message_at = NOW(), last_message_id = :mid WHERE conversation_id = :conversation_id";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(["mid" => $last_message_id, "conversation_id" => $conversation_id]);
        } else {
            $sql = "UPDATE conversations SET last_message_at = NOW() WHERE conversation_id = :conversation_id";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(["conversation_id" => $conversation_id]);
        }
    }

    // Used by queue/poll_queue.php as the "new inquiry" badge signal.
    public function countWaiting(string $cafe_id): int {
        $sql = "SELECT COUNT(*) FROM conversations WHERE cafe_id = :cafe_id AND status = 'waiting'";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["cafe_id" => $cafe_id]);
        return (int) $stmt->fetchColumn();
    }

    // Typing + read-receipt state, piggybacked on the existing poll cycle
    // instead of a WebSocket server — $viewer_role is always 'customer' or
    // 'seller' from $_SESSION['role'], never raw user input, so it's safe
    // to use for picking which column to touch.
    public function setTyping(string $conversation_id, string $viewer_role): void {
        $col = $viewer_role === 'seller' ? 'seller_typing_at' : 'customer_typing_at';
        $sql = "UPDATE conversations SET {$col} = NOW() WHERE conversation_id = :id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["id" => $conversation_id]);
    }

    public function clearTyping(string $conversation_id, string $viewer_role): void {
        $col = $viewer_role === 'seller' ? 'seller_typing_at' : 'customer_typing_at';
        $sql = "UPDATE conversations SET {$col} = NULL WHERE conversation_id = :id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["id" => $conversation_id]);
    }

    public function markRead(string $conversation_id, string $viewer_role, string $message_id): void {
        if ($message_id === '') return;
        $col = $viewer_role === 'seller' ? 'seller_last_read_id' : 'customer_last_read_id';
        $sql = "UPDATE conversations
                SET {$col} = :mid
                WHERE conversation_id = :id
                  AND (
                      {$col} IS NULL
                      OR COALESCE((SELECT created_at FROM messages WHERE message_id = :mid_ts), '1970-01-01'::timestamptz)
                         >= COALESCE((SELECT created_at FROM messages WHERE message_id = {$col}), '1970-01-01'::timestamptz)
                  )";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["mid" => $message_id, "mid_ts" => $message_id, "id" => $conversation_id]);
    }

    // Returns the OTHER participant's live status for the viewer's poll —
    // "is the other person typing right now" and "what message id have
    // they read up to".
    public function getOtherStatus(string $conversation_id, string $viewer_role): array {
        $typing_col = $viewer_role === 'seller' ? 'customer_typing_at' : 'seller_typing_at';
        $read_col = $viewer_role === 'seller' ? 'customer_last_read_id' : 'seller_last_read_id';
        $sql = "SELECT {$typing_col} AS typing_at, {$read_col} AS read_id
                FROM conversations WHERE conversation_id = :id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["id" => $conversation_id]);
        $row = $stmt->fetch();
        if (!$row) return ["other_typing" => false, "other_read_id" => ""];
        $typing = $row['typing_at'] !== null && strtotime($row['typing_at']) > time() - 4;
        return ["other_typing" => $typing, "other_read_id" => (string) ($row['read_id'] ?? '')];
    }

    /**
     * Count conversations with at least one unread message for the given user.
     */
    public function countUnread(string $user_id, string $role): int {
        if ($role === 'seller') {
            $sql = "SELECT COUNT(DISTINCT cv.conversation_id)
                    FROM conversations cv
                    LEFT JOIN cafes c ON cv.cafe_id = c.cafe_id
                    LEFT JOIN messages slr ON slr.message_id = cv.seller_last_read_id
                    LEFT JOIN messages clr ON clr.message_id = cv.customer_last_read_id
                    JOIN messages m ON m.conversation_id = cv.conversation_id
                    WHERE ((cv.conversation_type = 'cafe' AND c.owner_user_id = :uid1
                            AND (slr.message_id IS NULL OR (m.created_at, m.message_id) > (slr.created_at, slr.message_id)))
                        OR (cv.conversation_type = 'peer' AND (
                            (cv.customer_user_id = :uid2 AND (clr.message_id IS NULL OR (m.created_at, m.message_id) > (clr.created_at, clr.message_id)))
                            OR (cv.peer_user_id = :uid3 AND (slr.message_id IS NULL OR (m.created_at, m.message_id) > (slr.created_at, slr.message_id)))
                        )))
                      AND m.sender_user_id != :uid4
                      AND m.is_deleted = FALSE";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':uid1' => $user_id, ':uid2' => $user_id, ':uid3' => $user_id, ':uid4' => $user_id]);
            return (int) $stmt->fetchColumn();
        }

        $sql = "SELECT COUNT(DISTINCT cv.conversation_id)
                FROM conversations cv
                LEFT JOIN messages slr ON slr.message_id = cv.seller_last_read_id
                LEFT JOIN messages clr ON clr.message_id = cv.customer_last_read_id
                JOIN messages m ON m.conversation_id = cv.conversation_id
                WHERE ((cv.conversation_type = 'cafe' AND cv.customer_user_id = :uid1
                        AND (clr.message_id IS NULL OR (m.created_at, m.message_id) > (clr.created_at, clr.message_id)))
                    OR (cv.conversation_type = 'peer' AND (
                        (cv.customer_user_id = :uid2 AND (clr.message_id IS NULL OR (m.created_at, m.message_id) > (clr.created_at, clr.message_id)))
                        OR (cv.peer_user_id = :uid3 AND (slr.message_id IS NULL OR (m.created_at, m.message_id) > (slr.created_at, slr.message_id)))
                    )))
                  AND m.sender_user_id != :uid4
                  AND m.is_deleted = FALSE";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':uid1' => $user_id, ':uid2' => $user_id, ':uid3' => $user_id, ':uid4' => $user_id]);
        return (int) $stmt->fetchColumn();
    }
}
