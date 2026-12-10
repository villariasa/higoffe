<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../config/PayMongo.php';
require_once __DIR__ . '/../models/Order.php';
require_once __DIR__ . '/../models/Cafe.php';
require_once __DIR__ . '/../models/Message.php';
require_once __DIR__ . '/../models/Conversation.php';
require_once __DIR__ . '/../models/Notification.php';

http_response_code(200);
header('Content-Type: application/json');

$rawBody = (string) file_get_contents('php://input');
$sigHeader = (string) ($_SERVER['HTTP_PAYMONGO_SIGNATURE'] ?? '');

if (PayMongo::webhookSecret() !== '' && !PayMongo::verifyWebhookSignature($rawBody, $sigHeader)) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Invalid signature']);
    exit;
}

$event = json_decode($rawBody, true);
$eventType = (string) ($event['data']['attributes']['type'] ?? '');

if ($eventType === 'checkout_session.payment.paid' || $eventType === 'payment.paid') {
    $resource = $event['data']['attributes']['data']['attributes'] ?? [];
    $order_id = (int) ($resource['metadata']['order_id'] ?? 0);

    if ($order_id > 0) {
        $pdo = (new Database())->connect();
        $orderModel = new Order($pdo);
        $order = $orderModel->getById($order_id);
        if ($order && $orderModel->confirmOnlinePayment($order_id, (int) $order['customer_user_id'])) {
            $amt = '₱' . number_format((float) $order['total_amount'], 2);
            $mid = (new Message($pdo))->createSystem(
                (int) $order['conversation_id'],
                (int) $order['customer_user_id'],
                "Bayad na: {$amt} (Order #{$order_id} via QR Ph) ✓"
            );
            (new Conversation($pdo))->touchLastMessageAt((int) $order['conversation_id'], $mid);

            $cafe = (new Cafe($pdo))->getById((int) $order['cafe_id']);
            if ($cafe) {
                (new Notification($pdo))->create(
                    (int) $cafe['owner_user_id'],
                    "Bayad na: {$amt} — Order #{$order_id} verified via QR Ph.",
                    '/chat/conversation.php?id=' . (int) $order['conversation_id']
                );
            }
        }
    }
}

echo json_encode(['ok' => true]);
