<?php
// AJAX polling endpoint for browser push notifications (includes/push_notify.js).
// Returns any notifications newer than ?after_id for the logged-in user —
// works everywhere in the app, not just while sitting on one chat page,
// which is the gap that made sellers think they had to refresh to see a
// new order/inquiry.
require_once __DIR__ . '/config/Database.php';
require_once __DIR__ . '/models/Notification.php';
require_once __DIR__ . '/models/Conversation.php';
require_once __DIR__ . '/includes/auth_check.php';

$after_id = trim((string) ($_GET['after_id'] ?? ''));

$pdo = (new Database())->connect();
$notificationModel = new Notification($pdo);
$conversationModel = new Conversation($pdo);
$uid = (string) $_SESSION['user_id'];
$role = (string) ($_SESSION['role'] ?? 'customer');

header("Content-Type: application/json");
header("Cache-Control: no-store");

$unread_notifications = $notificationModel->countUnread($uid);
$unread_messages = $conversationModel->countUnread($uid, $role);
$_SESSION['unread_notifications_cache'] = $unread_notifications;
$_SESSION['unread_messages_cache']      = $unread_messages;
$_SESSION['badge_cache_at']             = time();

if ($after_id === '' || $after_id === '0') {
    // First call from a fresh tab — just sync to "now" instead of
    // replaying the user's entire notification history as push alerts.
    echo json_encode([
        "notifications"        => [],
        "latest_id"            => $notificationModel->getLatestId($uid),
        "unread_notifications" => $unread_notifications,
        "unread_messages"      => $unread_messages,
    ]);
    exit;
}

$rows = $notificationModel->getNewForUser($uid, $after_id);
$latest_id = $after_id;
foreach ($rows as $row) {
    $latest_id = (string) $row['notification_id'];
}

echo json_encode([
    "notifications"        => $rows,
    "latest_id"            => $latest_id,
    "unread_notifications" => $unread_notifications,
    "unread_messages"      => $unread_messages,
]);
