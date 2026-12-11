<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../config/Uploads.php';
require_once __DIR__ . '/../models/Conversation.php';
require_once __DIR__ . '/../models/Message.php';
require_once __DIR__ . '/../models/Notification.php';
require_once __DIR__ . '/../includes/auth_check.php';

$conversation_id     = trim((string) ($_POST['conversation_id'] ?? ''));
$body                = (string) trim($_POST['body'] ?? '');
$message_type        = ($_POST['type'] ?? 'text') === 'image' ? 'image' : 'text';
$image_url           = (string) trim($_POST['image_url'] ?? '');
$reply_to_message_id = isset($_POST['reply_to_message_id']) && $_POST['reply_to_message_id'] !== ''
    ? (string) $_POST['reply_to_message_id']
    : null;

$pdo = (new Database())->connect();
$conversationModel = new Conversation($pdo);
$conversation = $conversationModel->getById($conversation_id);

$user_id = (string) $_SESSION['user_id'];
$role = $_SESSION['role'];
$is_participant = $conversationModel->isParticipant($conversation, $user_id, $role);

header("Content-Type: application/json");

$has_content = $message_type === 'image' ? $image_url !== '' : $body !== '';
if (!$is_participant || !$has_content || !Uploads::isAllowedMediaUrl($image_url)) {
    echo json_encode(["success" => false]);
    exit;
}

$messageModel = new Message($pdo);
if ($reply_to_message_id !== null) {
    $parent = $messageModel->getById($reply_to_message_id);
    if (!$parent || (string) $parent['conversation_id'] !== $conversation_id) {
        $reply_to_message_id = null;
    }
}

$conversationModel->requeueIfResolved($conversation_id, $user_id, $role);
$slot = $conversationModel->viewerSlot($conversation, $user_id, $role);
$message_id = $messageModel->create($conversation_id, $user_id, $message_type, $body, null, $image_url, $reply_to_message_id);
$conversationModel->touchLastMessageAt($conversation_id, $message_id);
$conversationModel->clearTyping($conversation_id, $slot);
$conversationModel->markRead($conversation_id, $slot, $message_id);

$receiver_id = '';
if (($conversation['conversation_type'] ?? 'cafe') === 'peer') {
    $receiver_id = ((string) $conversation['customer_user_id'] === $user_id)
        ? (string) ($conversation['peer_user_id'] ?? '')
        : (string) $conversation['customer_user_id'];
} elseif ($role === 'customer') {
    $receiver_id = (string) ($conversation['assigned_seller_user_id'] ?? '');
    if ($receiver_id === '' && !empty($conversation['cafe_id'])) {
        $ownerStmt = $pdo->prepare("SELECT owner_user_id FROM cafes WHERE cafe_id = :cid LIMIT 1");
        $ownerStmt->execute(['cid' => (string) $conversation['cafe_id']]);
        $receiver_id = (string) ($ownerStmt->fetchColumn() ?: '');
    }
} else {
    $receiver_id = (string) $conversation['customer_user_id'];
}

if ($receiver_id !== '' && $receiver_id !== $user_id) {
    $sender_name = trim((string) ($_SESSION['full_name'] ?? 'Someone'));
    if ($sender_name === '') $sender_name = 'Someone';
    $preview = $message_type === 'image'
        ? 'Sent a photo'
        : (function_exists('mb_strimwidth') ? mb_strimwidth($body, 0, 80, '…') : substr($body, 0, 80));
    (new Notification($pdo))->create(
        $receiver_id,
        $sender_name . ': ' . $preview,
        '/chat/conversation.php?id=' . $conversation_id
    );
}

echo json_encode([
    "success"    => true,
    "message_id" => $message_id,
    "created_at" => gmdate('Y-m-d\TH:i:s\Z'),
]);
