<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/Conversation.php';
require_once __DIR__ . '/../models/Cafe.php';
require_once __DIR__ . '/../models/Product.php';
require_once __DIR__ . '/../models/ProductSize.php';
require_once __DIR__ . '/../models/ProductAddon.php';
require_once __DIR__ . '/../models/Order.php';
require_once __DIR__ . '/../models/OrderItem.php';
require_once __DIR__ . '/../models/Message.php';
require_once __DIR__ . '/../models/Notification.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_role('customer');

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$raw = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($raw)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid payload']);
    exit;
}

$conversation_id  = trim((string) ($raw['conversation_id'] ?? ''));
$fulfillment_type = ($raw['fulfillment_type'] ?? 'pickup') === 'delivery' ? 'delivery' : 'pickup';
$delivery_address = trim((string) ($raw['delivery_address'] ?? ''));
$raw_items        = is_array($raw['items'] ?? null) ? $raw['items'] : [];

$pdo = (new Database())->connect();
$user_id = (string) $_SESSION['user_id'];
$conversationModel = new Conversation($pdo);
$conversation = $conversationModel->getById($conversation_id);

if (!$conversation || !$conversationModel->isParticipant($conversation, $user_id, 'customer') || ($conversation['conversation_type'] ?? 'cafe') !== 'cafe') {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Conversation not found']);
    exit;
}

if (empty($raw_items)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Your cart is empty']);
    exit;
}
if ($fulfillment_type === 'delivery' && $delivery_address === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Please enter a delivery address']);
    exit;
}

$cafe_id = (string) $conversation['cafe_id'];
$productModel = new Product($pdo);
$sizeModel    = new ProductSize($pdo);
$addonModel   = new ProductAddon($pdo);

$validated = [];
$subtotal = 0.0;

foreach ($raw_items as $entry) {
    $pid = trim((string) ($entry['product_id'] ?? ''));
    if ($pid === '') continue;
    $qty = max(1, min(50, (int) ($entry['quantity'] ?? 1)));
    $sid = !empty($entry['size_id']) ? trim((string) $entry['size_id']) : null;
    $aids = array_unique(array_filter(array_map(static fn($v) => trim((string) $v), is_array($entry['addon_ids'] ?? null) ? $entry['addon_ids'] : []), static fn($v) => $v !== ''));

    $product = $productModel->getById($pid);
    if (!$product || (string) $product['cafe_id'] !== $cafe_id || empty($product['is_available']) || !empty($product['is_deleted'])) {
        continue;
    }

    $unit_price = (float) $product['base_price'];
    if ($sid !== null) {
        $sizes = $sizeModel->getByProduct($pid);
        $matchedSize = null;
        foreach ($sizes as $s) {
            if ((string) $s['size_id'] === $sid) {
                $matchedSize = $s;
                break;
            }
        }
        if ($matchedSize) {
            $unit_price += (float) $matchedSize['price_addon'];
        } else {
            $sid = null;
        }
    }

    $valid_addons = [];
    if (!empty($aids)) {
        $all_addons = $addonModel->getByProduct($pid);
        $byId = [];
        foreach ($all_addons as $a) {
            $byId[(string) $a['addon_id']] = $a;
        }
        foreach ($aids as $aid) {
            if (isset($byId[$aid])) {
                $unit_price += (float) $byId[$aid]['addon_price'];
                $valid_addons[] = [
                    'addon_id'    => $aid,
                    'addon_price' => (float) $byId[$aid]['addon_price'],
                ];
            }
        }
    }

    $line_total = round($unit_price * $qty, 2);
    $subtotal += $line_total;
    $validated[] = [
        'product_id' => $pid,
        'size_id'    => $sid,
        'quantity'   => $qty,
        'unit_price' => $unit_price,
        'line_total' => $line_total,
        'addons'     => $valid_addons,
    ];
}

if (empty($validated)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'No available items in cart']);
    exit;
}

$additional_charges = 0.0;
$pdo->beginTransaction();
try {
    $orderModel = new Order($pdo);
    $order_id = $orderModel->create($conversation_id, $user_id, $cafe_id, $fulfillment_type, $delivery_address, $subtotal, $additional_charges);

    $orderItemModel = new OrderItem($pdo);
    foreach ($validated as $vi) {
        $oiid = $orderItemModel->create($order_id, $vi['product_id'], $vi['size_id'], $vi['quantity'], $vi['unit_price'], $vi['line_total']);
        foreach ($vi['addons'] as $ad) {
            $orderItemModel->addAddon($oiid, $ad['addon_id'], $ad['addon_price']);
        }
    }

    $conversationModel->requeueIfResolved($conversation_id, $user_id, 'customer');
    $msg_id = (new Message($pdo))->create($conversation_id, $user_id, 'order_card', 'Order card', $order_id);
    $conversationModel->touchLastMessageAt($conversation_id, $msg_id);

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Could not place order']);
    exit;
}

$cafe = (new Cafe($pdo))->getById($cafe_id);
if ($cafe) {
    $total_fmt = '₱' . number_format($subtotal + $additional_charges, 2);
    (new Notification($pdo))->create(
        (string) $cafe['owner_user_id'],
        "New order from {$_SESSION['full_name']} — {$total_fmt}",
        '/chat/conversation.php?id=' . $conversation_id
    );
}

echo json_encode(['ok' => true, 'order_id' => $order_id, 'message_id' => $msg_id]);
