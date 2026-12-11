<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/Conversation.php';
require_once __DIR__ . '/../models/Order.php';
require_once __DIR__ . '/../models/Cafe.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/components.php';

$conversation_id = trim((string) ($_GET['id'] ?? ''));
$pdo = (new Database())->connect();
$conversationModel = new Conversation($pdo);
$conversation = $conversationModel->getById($conversation_id);

$user_id = (string) $_SESSION['user_id'];
$role = $_SESSION['role'];
if (!$conversationModel->isParticipant($conversation, $user_id, $role)) {
    http_response_code(403);
    exit;
}

header('Cache-Control: no-store');

$is_peer = ($conversation['conversation_type'] ?? 'cafe') === 'peer';
$orderModel = new Order($pdo);
$userModel = new User($pdo);

if ($is_peer) {
    $other_uid = ((string) $conversation['customer_user_id'] === $user_id)
        ? (string) $conversation['peer_user_id']
        : (string) $conversation['customer_user_id'];
    $other = $userModel->getById($other_uid);
    $other_name = $other['full_name'] ?? 'Friend';
    $other_avatar = $other['avatar_url'] ?? null;
    $other_profile_url = '/profile/view.php?id=' . $other_uid;
} elseif ($role === 'customer') {
    $other = (new Cafe($pdo))->getById((string) $conversation['cafe_id']);
    $other_name = $other['cafe_name'] ?? 'Café';
    $other_avatar = $other['logo_url'] ?? null;
    $other_profile_url = '/cafes/view.php?id=' . (string) $conversation['cafe_id'];
} else {
    $other = $userModel->getById((string) $conversation['customer_user_id']);
    $other_name = $other['full_name'] ?? 'Customer';
    $other_avatar = $other['avatar_url'] ?? null;
    $other_profile_url = '/profile/view.php?id=' . (string) $conversation['customer_user_id'];
}

if ($role === 'seller' && !$is_peer) {
    include __DIR__ . '/_seller_panel.php';
} else {
    include __DIR__ . '/_order_panel.php';
}
