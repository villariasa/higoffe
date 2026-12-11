<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/Cafe.php';
require_once __DIR__ . '/../models/Order.php';
require_once __DIR__ . '/../models/Message.php';
require_once __DIR__ . '/../models/Conversation.php';
require_once __DIR__ . '/../models/Notification.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_role('seller');

$order_id  = trim((string) ($_POST['order_id'] ?? ''));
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
    $success = $orderModel->confirmPayment($order_id, (string) $_SESSION['user_id']);
    if ($success) {
        $amt = '₱' . number_format((float) $order['total_amount'], 2);
        $mid = (new Message($pdo))->createSystem(
            (string) $order['conversation_id'],
            (string) $_SESSION['user_id'],
            "Bayad na: {$amt} (Order #{$order_id} verified) ✓"
        );
        (new Conversation($pdo))->touchLastMessageAt((string) $order['conversation_id'], $mid);
        (new Notification($pdo))->create(
            (string) $order['customer_user_id'],
            "Payment confirmed for Order #{$order_id} ({$amt}).",
            '/chat/conversation.php?id=' . (string) $order['conversation_id']
        );
    }
}

if ($is_ajax) {
    header('Content-Type: application/json');
    echo json_encode(['ok' => $success]);
    exit;
}

if ($return_to !== '' && $return_to[0] === '/' && (!isset($return_to[1]) || ($return_to[1] !== '/' && $return_to[1] !== '\\'))) {
    header("Location: {$return_to}");
} else {
    header("Location: /orders/view.php?id={$order_id}");
}
exit;
