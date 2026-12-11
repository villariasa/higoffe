<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/Conversation.php';
require_once __DIR__ . '/../models/Message.php';
require_once __DIR__ . '/../includes/auth_check.php';

header('Content-Type: application/json');

$message_id = trim((string) ($_POST['message_id'] ?? ''));
if (!$message_id) {
    echo json_encode(['ok' => false, 'error' => 'Invalid message.']);
    exit;
}

$pdo = (new Database())->connect();
$messageModel = new Message($pdo);
$msg = $messageModel->getById($message_id);
if (!$msg) {
    echo json_encode(['ok' => false, 'error' => 'Message not found.']);
    exit;
}

$convModel = new Conversation($pdo);
$conversation = $convModel->getById((string) $msg['conversation_id']);
$user_id = (string) $_SESSION['user_id'];
$role    = $_SESSION['role'] ?? '';
$is_participant = $convModel->isParticipant($conversation, $user_id, $role);

if (!$is_participant || (string) $msg['sender_user_id'] !== $user_id) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'You can only delete your own messages.']);
    exit;
}

$ok = $messageModel->softDelete($message_id, $user_id);
echo json_encode(['ok' => $ok, 'message_id' => $message_id]);
