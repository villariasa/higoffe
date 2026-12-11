<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/Conversation.php';
require_once __DIR__ . '/../models/Message.php';
require_once __DIR__ . '/../includes/auth_check.php';

header('Content-Type: application/json');

$message_id    = trim((string) ($_POST['message_id'] ?? ''));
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

$convModel = new Conversation($pdo);
$conversation = $convModel->getById((string) $msg['conversation_id']);
$user_id = (string) $_SESSION['user_id'];
$role    = $_SESSION['role'] ?? '';
$is_participant = $convModel->isParticipant($conversation, $user_id, $role);

if (!$is_participant) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized.']);
    exit;
}

$reactions = $messageModel->toggleReaction($message_id, $user_id, $reaction_type);
echo json_encode(['ok' => true, 'message_id' => $message_id, 'reactions' => $reactions]);
