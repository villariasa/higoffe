<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/Conversation.php';
require_once __DIR__ . '/../models/Message.php';
require_once __DIR__ . '/../includes/auth_check.php';

header('Content-Type: application/json');

$message_id    = (int) ($_POST['message_id'] ?? 0);
$reaction_type = (string) ($_POST['reaction_type'] ?? '');

if (!$message_id || !in_array($reaction_type, Message::ALLOWED_REACTIONS, true)) {
    echo json_encode(['ok' => false, 'error' => 'Invalid reaction.']);
    exit;
}

$pdo = (new Database())->connect();
$messageModel = new Message($pdo);
$msg = $messageModel->getById($message_id);
if (!$msg || !empty($msg['is_deleted'])) {
    echo json_encode(['ok' => false, 'error' => 'Message not found.']);
    exit;
}

$conversation = (new Conversation($pdo))->getById((int) $msg['conversation_id']);
$user_id = (int) $_SESSION['user_id'];
$role    = $_SESSION['role'] ?? '';
$is_participant = $conversation && (
    ($role === 'customer' && (int) $conversation['customer_user_id'] === $user_id)
    || ($role === 'seller' && (int) $conversation['assigned_seller_user_id'] === $user_id)
);

if (!$is_participant) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized.']);
    exit;
}

$reactions = $messageModel->toggleReaction($message_id, $user_id, $reaction_type);
echo json_encode(['ok' => true, 'message_id' => $message_id, 'reactions' => $reactions]);
