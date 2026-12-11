<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/UserFollow.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/Notification.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/rate_limit.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$target_id = trim((string) ($_POST['user_id'] ?? ''));
$viewer_id = (string) $_SESSION['user_id'];

if ($target_id <= 0 || $target_id === $viewer_id) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid user']);
    exit;
}

$pdo = (new Database())->connect();
rate_limit_check('user_follow', $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 60, 60);

$target = (new User($pdo))->getById($target_id);
if (!$target || !empty($target['is_suspended'])) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'User not found']);
    exit;
}

$following = (new UserFollow($pdo))->toggle($viewer_id, $target_id);
if ($following) {
    (new Notification($pdo))->create($target_id, $_SESSION['full_name'] . ' started following you.', '/profile/view.php?id=' . $viewer_id);
}

echo json_encode(['ok' => true, 'following' => $following]);
