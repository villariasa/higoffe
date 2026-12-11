<?php
class PostSave {
    private PDO $pdo;

    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
    }

    /**
     * Toggle save/bookmark for this user on a post.
     * Returns true if now saved, false if unsaved.
     */
    public function toggle(string $post_id, string $user_id): bool {
        $check = $this->pdo->prepare("SELECT 1 FROM post_saves WHERE post_id = :post_id AND user_id = :user_id");
        $check->execute(["post_id" => $post_id, "user_id" => $user_id]);
        if ($check->fetchColumn()) {
            $del = $this->pdo->prepare("DELETE FROM post_saves WHERE post_id = :post_id AND user_id = :user_id");
            $del->execute(["post_id" => $post_id, "user_id" => $user_id]);
            return false;
        }

        $ins = $this->pdo->prepare("INSERT INTO post_saves (user_id, post_id) VALUES (:user_id, :post_id) ON CONFLICT DO NOTHING");
        $ins->execute(["user_id" => $user_id, "post_id" => $post_id]);
        return true;
    }

    public function countForPost(string $post_id): int {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM post_saves WHERE post_id = :post_id");
        $stmt->execute(["post_id" => $post_id]);
        return (int) $stmt->fetchColumn();
    }
}
