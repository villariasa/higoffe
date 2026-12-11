<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../config/PayMongo.php';
require_once __DIR__ . '/../models/Order.php';
require_once __DIR__ . '/../models/Message.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_role('customer');

header('Content-Type: application/json');

$order_id = trim((string) ($_GET['id'] ?? ''));
$pdo = (new Database())->connect();
$orderModel = new Order($pdo);
$order = $orderModel->getById($order_id);

if (!$order || (string) $order['customer_user_id'] !== (string) $_SESSION['user_id']) {
    echo json_encode(['ok' => false, 'paid' => false]);
    exit;
}

if ($order['payment_status'] === 'confirmed') {
    echo json_encode(['ok' => true, 'paid' => true]);
    exit;
}

$intentId = (string) ($_SESSION['paymongo_intent_' . $order_id] ?? '');
if ($intentId !== '' && PayMongo::isConfigured()) {
    $res = PayMongo::getPaymentIntent($intentId);
    if ($res['ok']) {
        $status = (string) ($res['data']['attributes']['status'] ?? '');
        if ($status === 'succeeded') {
            unset($_SESSION['paymongo_qr_' . $order_id], $_SESSION['paymongo_intent_' . $order_id]);
            if ($orderModel->confirmOnlinePayment($order_id, (string) $_SESSION['user_id'])) {
                require_once __DIR__ . '/../models/Cafe.php';
                require_once __DIR__ . '/../models/Conversation.php';
                require_once __DIR__ . '/../models/Notification.php';
                $amt = '₱' . number_format((float) $order['total_amount'], 2);
                $mid = (new Message($pdo))->createSystem(
                    (string) $order['conversation_id'],
                    (string) $_SESSION['user_id'],
                    "Bayad na: {$amt} (Order #{$order_id} via QR Ph) ✓"
                );
                (new Conversation($pdo))->touchLastMessageAt((string) $order['conversation_id'], $mid);
                $cafe = (new Cafe($pdo))->getById((string) $order['cafe_id']);
                if ($cafe) {
                    (new Notification($pdo))->create(
                        (string) $cafe['owner_user_id'],
                        "Bayad na: {$amt} — Order #{$order_id} verified via QR Ph.",
                        '/chat/conversation.php?id=' . (string) $order['conversation_id']
                    );
                }
            }
            echo json_encode(['ok' => true, 'paid' => true]);
            exit;
        }
    }
}

echo json_encode(['ok' => true, 'paid' => false]);
