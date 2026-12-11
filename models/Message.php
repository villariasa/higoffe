<?php
require_once __DIR__ . '/../config/IdGenerator.php';

class Message {
    private PDO $pdo;

    public const ALLOWED_REACTIONS = ['like', 'love', 'laugh', 'wow', 'sad', 'thanks'];

    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
    }

    public function getById(string $message_id) {
        $sql = "SELECT * FROM messages WHERE message_id = :message_id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["message_id" => $message_id]);
        return $stmt->fetch();
    }

    public function getAllForConversation(string $conversation_id) {
        $sql = "SELECT m.*,
                       rm.body AS reply_body,
                       rm.message_type AS reply_type,
                       rm.image_url AS reply_image_url,
                       rm.sender_user_id AS reply_sender_id,
                       rm.is_deleted AS reply_is_deleted
                FROM messages m
                LEFT JOIN messages rm ON m.reply_to_message_id = rm.message_id
                WHERE m.conversation_id = :conversation_id
                ORDER BY m.created_at ASC, m.message_id ASC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["conversation_id" => $conversation_id]);
        return $stmt->fetchAll();
    }

    // Used by chat/poll_messages.php
    public function getNewMessages(string $conversation_id, string $after_id) {
        if ($after_id === '') {
            return $this->getAllForConversation($conversation_id);
        }
        $sql = "SELECT m.*,
                       rm.body AS reply_body,
                       rm.message_type AS reply_type,
                       rm.image_url AS reply_image_url,
                       rm.sender_user_id AS reply_sender_id,
                       rm.is_deleted AS reply_is_deleted
                FROM messages m
                LEFT JOIN messages rm ON m.reply_to_message_id = rm.message_id
                WHERE m.conversation_id = :conversation_id
                  AND (m.created_at, m.message_id) > (
                      COALESCE((SELECT created_at FROM messages WHERE message_id = :after_id1), '1970-01-01'::timestamptz),
                      :after_id2
                  )
                ORDER BY m.created_at ASC, m.message_id ASC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["conversation_id" => $conversation_id, "after_id1" => $after_id, "after_id2" => $after_id]);
        return $stmt->fetchAll();
    }

    public function countForConversation(string $conversation_id): int {
        $sql = "SELECT COUNT(*) FROM messages WHERE conversation_id = :conversation_id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["conversation_id" => $conversation_id]);
        return (int) $stmt->fetchColumn();
    }

    public function create(
        string $conversation_id,
        string $sender_user_id,
        string $message_type,
        string $body,
        ?string $order_id = null,
        string $image_url = '',
        ?string $reply_to_message_id = null
    ): string {
        $message_id = IdGenerator::transactional($this->pdo, 'messages', 'message_id', 'MSG');
        $sql = "INSERT INTO messages (message_id, conversation_id, sender_user_id, message_type, body, order_id, image_url, reply_to_message_id, created_at)
                VALUES (:message_id, :conversation_id, :sender_user_id, :message_type, :body, :order_id, :image_url, :reply_to_message_id, clock_timestamp())";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            "message_id"          => $message_id,
            "conversation_id"     => $conversation_id,
            "sender_user_id"      => $sender_user_id,
            "message_type"        => $message_type,
            "body"                => $body,
            "order_id"            => $order_id ?: null,
            "image_url"           => $image_url,
            "reply_to_message_id" => $reply_to_message_id ?: null,
        ]);
        return $message_id;
    }

    public function createSystem(string $conversation_id, string $placeholder_sender_user_id, string $body): string {
        return $this->create($conversation_id, $placeholder_sender_user_id, 'system', $body);
    }

    public function toggleReaction(string $message_id, string $user_id, string $reaction_type): array {
        if (!in_array($reaction_type, self::ALLOWED_REACTIONS, true)) {
            return [];
        }
        $sel = $this->pdo->prepare("SELECT reaction_id, reaction_type FROM message_reactions WHERE message_id = :m AND user_id = :u");
        $sel->execute([':m' => $message_id, ':u' => $user_id]);
        $existing = $sel->fetch();

        if ($existing) {
            if ($existing['reaction_type'] === $reaction_type) {
                $del = $this->pdo->prepare("DELETE FROM message_reactions WHERE reaction_id = :id");
                $del->execute([':id' => $existing['reaction_id']]);
            } else {
                $upd = $this->pdo->prepare("UPDATE message_reactions SET reaction_type = :r WHERE reaction_id = :id");
                $upd->execute([':r' => $reaction_type, ':id' => $existing['reaction_id']]);
            }
        } else {
            $reaction_id = IdGenerator::ulid();
            $ins = $this->pdo->prepare(
                "INSERT INTO message_reactions (reaction_id, message_id, user_id, reaction_type)
                 VALUES (:id, :m, :u, :r)
                 ON CONFLICT (message_id, user_id) DO UPDATE SET reaction_type = EXCLUDED.reaction_type"
            );
            $ins->execute([':id' => $reaction_id, ':m' => $message_id, ':u' => $user_id, ':r' => $reaction_type]);
        }

        return $this->getReactionsForMessage($message_id, $user_id);
    }

    public function getReactionsForMessage(string $message_id, string $viewer_user_id): array {
        $stmt = $this->pdo->prepare(
            "SELECT reaction_type,
                    COUNT(*) AS cnt,
                    BOOL_OR(user_id = :v) AS by_me
             FROM message_reactions
             WHERE message_id = :m
             GROUP BY reaction_type
             ORDER BY MIN(reaction_id)"
        );
        $stmt->execute([':m' => $message_id, ':v' => $viewer_user_id]);
        return array_map(fn($r) => [
            'type'  => (string) $r['reaction_type'],
            'count' => (int) $r['cnt'],
            'by_me' => (bool) $r['by_me'],
        ], $stmt->fetchAll());
    }

    public function getReactionsForConversation(string $conversation_id, string $viewer_user_id): array {
        $stmt = $this->pdo->prepare(
            "SELECT mr.message_id,
                    mr.reaction_type,
                    COUNT(*) AS cnt,
                    BOOL_OR(mr.user_id = :v) AS by_me
             FROM message_reactions mr
             JOIN messages m ON m.message_id = mr.message_id
             WHERE m.conversation_id = :c
             GROUP BY mr.message_id, mr.reaction_type
             ORDER BY mr.message_id, MIN(mr.reaction_id)"
        );
        $stmt->execute([':c' => $conversation_id, ':v' => $viewer_user_id]);
        $grouped = [];
        foreach ($stmt->fetchAll() as $r) {
            $mid = (string) $r['message_id'];
            $grouped[$mid][] = [
                'type'  => (string) $r['reaction_type'],
                'count' => (int) $r['cnt'],
                'by_me' => (bool) $r['by_me'],
            ];
        }
        return $grouped;
    }

    public function softDelete(string $message_id, string $user_id): bool {
        $stmt = $this->pdo->prepare(
            "UPDATE messages
             SET is_deleted = TRUE, body = '', image_url = ''
             WHERE message_id = :m AND sender_user_id = :u AND message_type != 'order_card'"
        );
        $stmt->execute([':m' => $message_id, ':u' => $user_id]);
        return $stmt->rowCount() === 1;
    }

    public function getDeletedIdsForConversation(string $conversation_id): array {
        $stmt = $this->pdo->prepare("SELECT message_id FROM messages WHERE conversation_id = :c AND is_deleted = TRUE");
        $stmt->execute([':c' => $conversation_id]);
        return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }
}
