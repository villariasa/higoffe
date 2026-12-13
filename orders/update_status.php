<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/Cafe.php';
require_once __DIR__ . '/../models/Order.php';
require_once __DIR__ . '/../models/Message.php';
require_once __DIR__ . '/../models/Conversation.php';
require_once __DIR__ . '/../models/Notification.php';
require_once __DIR__ . '/../models/CafePassport.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_role('seller');

$order_id  = trim((string) ($_POST['order_id'] ?? ''));
$to_label  = (string) ($_POST['to_label'] ?? $_POST['to_status'] ?? '');
$return_to = (string) ($_POST['return_to'] ?? '');

$pdo = (new Database())->connect();
$cafeModel = new Cafe($pdo);
$cafe = $cafeModel->getByOwner((string) $_SESSION['user_id']);

$orderModel = new Order($pdo);
$order = $orderModel->getById($order_id);

$is_ajax = (strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest')
    || str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');

$success = false;
if ($order && $cafe && (string) $order['cafe_id'] === (string) $cafe['cafe_id']) {
    $success = $orderModel->transition($order_id, $order['status_label'], $to_label, (string) $_SESSION['user_id']);
    if ($success) {
        $statusMessages = [
            'Confirmed'        => 'Your order has been confirmed!',
            'Preparing'        => 'Your order is being prepared.',
            'Ready for Pickup' => 'Your order is ready for pickup!',
            'Out for Delivery' => 'Your order is out for delivery!',
            'Completed'        => 'Your order is complete. Thank you!',
            'Cancelled'        => 'Your order was cancelled. Please contact the café for details.',
        ];
        $msg = $statusMessages[$to_label] ?? "Order status updated to {$to_label}.";
        (new Notification($pdo))->create(
            (string) $order['customer_user_id'],
            $msg,
            '/chat/conversation.php?id=' . (string) $order['conversation_id']
        );

        // Key-step system bubbles in the conversation (skip Preparing to avoid spam)
        $chatBubbles = [
            'Confirmed'        => "Café confirmed Order #{$order_id} — you can pay now!",
            'Ready for Pickup' => "Order #{$order_id} is ready for pickup!",
            'Out for Delivery' => "Order #{$order_id} is out for delivery!",
            'Completed'        => "Order #{$order_id} completed — thank you!",
            'Cancelled'        => "Order #{$order_id} was cancelled.",
        ];
        if (isset($chatBubbles[$to_label])) {
            $mid = (new Message($pdo))->createSystem((string) $order['conversation_id'], (string) $_SESSION['user_id'], $chatBubbles[$to_label]);
            (new Conversation($pdo))->touchLastMessageAt((string) $order['conversation_id'], $mid);
        }

        if ($to_label === 'Completed') {
            $stampRes = (new CafePassport($pdo))->awardVisit((string) $order['customer_user_id'], (string) $cafe['cafe_id']);
            if (!empty($stampRes['reward_unlocked'])) {
                (new Notification($pdo))->create(
                    (string) $order['customer_user_id'],
                    "Stamp card complete at {$cafe['cafe_name']}! Reward unlocked: {$stampRes['reward_label']}.",
                    '/cafes/view.php?id=' . (string) $cafe['cafe_id']
                );
            }
        }
    }
}

if ($is_ajax) {
    header('Content-Type: application/json');
    echo json_encode(['ok' => $success, 'status_label' => $to_label]);
    exit;
}

if ($return_to !== '' && $return_to[0] === '/' && (!isset($return_to[1]) || ($return_to[1] !== '/' && $return_to[1] !== '\\'))) {
    header("Location: {$return_to}");
} else {
    header("Location: /orders/view.php?id={$order_id}");
}
exit;
