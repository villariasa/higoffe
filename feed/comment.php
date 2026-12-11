<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/PostComment.php';
require_once __DIR__ . '/../models/Post.php';
require_once __DIR__ . '/../models/Notification.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/rate_limit.php';

header("Content-Type: application/json");

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["success" => false, "error" => "Method not allowed"]);
    exit;
}

$post_id = trim((string) ($_POST['post_id'] ?? ''));
$comment_text = (string) trim($_POST['comment_text'] ?? '');
$user_id = (string) $_SESSION['user_id'];

if ($post_id === '' || $comment_text === '' || mb_strlen($comment_text) > 500) {
    http_response_code(400);
    echo json_encode(["success" => false, "error" => "Invalid comment"]);
    exit;
}

$pdo = (new Database())->connect();
rate_limit_check('post_comment', $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 30, 60);

$post = (new Post($pdo))->getById($post_id);
if (!$post || !empty($post['is_deleted'])) {
    http_response_code(404);
    echo json_encode(["success" => false, "error" => "Post not found"]);
    exit;
}

$commentModel = new PostComment($pdo);
$commentModel->create($post_id, $user_id, $comment_text);

if ((string) $post['author_user_id'] !== $user_id) {
    (new Notification($pdo))->create((string) $post['author_user_id'], $_SESSION['full_name'] . ' commented on your post.', '/feed/post.php?id=' . $post_id);
}

echo json_encode([
    "success" => true,
    "commenter_name" => $_SESSION['full_name'],
    "commenter_avatar_url" => $_SESSION['avatar_url'] ?? '',
]);
