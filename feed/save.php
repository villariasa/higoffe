<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/PostSave.php';
require_once __DIR__ . '/../models/Post.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/rate_limit.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$post_id = trim((string) ($_POST['post_id'] ?? ''));
$user_id = (string) $_SESSION['user_id'];

if ($post_id === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid post']);
    exit;
}

$pdo = (new Database())->connect();
rate_limit_check('post_save', $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 60, 60);

$post = (new Post($pdo))->getById($post_id);
if (!$post || !empty($post['is_deleted'])) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Post not found']);
    exit;
}

$saved = (new PostSave($pdo))->toggle($post_id, $user_id);
echo json_encode(['ok' => true, 'saved' => $saved]);
