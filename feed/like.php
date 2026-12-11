<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/PostLike.php';
require_once __DIR__ . '/../models/Post.php';
require_once __DIR__ . '/../models/Notification.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/rate_limit.php';

header("Content-Type: application/json");

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["ok" => false, "error" => "Method not allowed"]);
    exit;
}

$post_id = trim((string) ($_POST['post_id'] ?? ''));
$user_id = (string) $_SESSION['user_id'];

if ($post_id === '') {
    http_response_code(400);
    echo json_encode(["ok" => false, "error" => "Invalid post"]);
    exit;
}

$pdo = (new Database())->connect();
rate_limit_check('post_like', $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 60, 60);

$post = (new Post($pdo))->getById($post_id);
if (!$post || !empty($post['is_deleted'])) {
    http_response_code(404);
    echo json_encode(["ok" => false, "error" => "Post not found"]);
    exit;
}

$postLikeModel = new PostLike($pdo);
$liked = $postLikeModel->toggle($post_id, $user_id);

$count_stmt = $pdo->prepare("SELECT COUNT(*) FROM post_likes WHERE post_id = :post_id");
$count_stmt->execute(["post_id" => $post_id]);
$like_count = (int) $count_stmt->fetchColumn();

if ($liked && (string) $post['author_user_id'] !== $user_id) {
    (new Notification($pdo))->create((string) $post['author_user_id'], $_SESSION['full_name'] . ' liked your post.', '/feed/post.php?id=' . $post_id);
}

echo json_encode(["ok" => true, "liked" => $liked, "like_count" => $like_count]);
