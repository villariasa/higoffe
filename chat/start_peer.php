<?php
// Start or open a direct peer-to-peer chat between two users ("friends" / customers).
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/Conversation.php';
require_once __DIR__ . '/../includes/auth_check.php';

$target_user_id = trim((string) ($_POST['target_user_id'] ?? $_GET['user_id'] ?? ''));
$viewer_id      = (string) $_SESSION['user_id'];

if ($target_user_id === '' || $target_user_id === $viewer_id) {
    header('Location: /feed/index.php');
    exit;
}

$pdo = (new Database())->connect();
$target = (new User($pdo))->getById($target_user_id);
if (!$target || !empty($target['is_suspended']) || ($target['role'] ?? '') === 'admin') {
    header('Location: /feed/index.php');
    exit;
}

$conv_id = (new Conversation($pdo))->startOrReusePeer($viewer_id, $target_user_id);
header('Location: /chat/conversation.php?id=' . $conv_id);
exit;
