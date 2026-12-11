<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/Conversation.php';
require_once __DIR__ . '/../includes/auth_check.php';

$conversation_id = trim((string) ($_POST['conversation_id'] ?? ''));

$pdo = (new Database())->connect();
$conversationModel = new Conversation($pdo);
$conversation = $conversationModel->getById($conversation_id);

$user_id = (string) $_SESSION['user_id'];
$role = $_SESSION['role'];
$is_participant = $conversationModel->isParticipant($conversation, $user_id, $role);

header("Content-Type: application/json");

if ($is_participant) {
    $conversationModel->setTyping($conversation_id, $conversationModel->viewerSlot($conversation, $user_id, $role));
}

echo json_encode(["success" => (bool) $is_participant]);
