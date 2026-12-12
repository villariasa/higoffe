<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/Conversation.php';
require_once __DIR__ . '/../models/Message.php';
require_once __DIR__ . '/../models/Order.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/icons.php';
require_once __DIR__ . '/../includes/components.php';

$conversation_id = trim((string) ($_GET['conversation_id'] ?? ''));
$after_id        = trim((string) ($_GET['after_id'] ?? ''));
$my_read_id      = trim((string) ($_GET['my_read_id'] ?? ''));
$client_order_sig = (string) ($_GET['order_sig'] ?? '');

$pdo = (new Database())->connect();
$conversationModel = new Conversation($pdo);
$conversation = $conversationModel->getById($conversation_id);

$user_id = (string) $_SESSION['user_id'];
$role = $_SESSION['role'];
$is_participant = $conversationModel->isParticipant($conversation, $user_id, $role);

header("Content-Type: application/json");
header("Cache-Control: no-store");

if (!$is_participant) {
    echo json_encode(["messages" => [], "reactions" => [], "deleted_ids" => [], "other_typing" => false, "other_read_id" => "", "order_sig" => "none", "active_order_sig" => "none"]);
    exit;
}

$slot = $conversationModel->viewerSlot($conversation, $user_id, $role);
if ($my_read_id !== '' && $my_read_id !== '0') {
    $conversationModel->markRead($conversation_id, $slot, $my_read_id);
}

$messageModel = new Message($pdo);
$orderModel   = new Order($pdo);
$messages     = $messageModel->getNewMessages($conversation_id, $after_id);
foreach ($messages as &$m) {
    if ($m['message_type'] === 'order_card' && !empty($m['order_id'])) {
        $order = $orderModel->getWithItems((string) $m['order_id']);
        if ($order) {
            ob_start();
            include __DIR__ . '/_receipt_card.php';
            $m['order_html'] = ob_get_clean();
        }
    }
}
unset($m);

$reactions    = $messageModel->getReactionsForConversation($conversation_id, $user_id);
$deleted_ids  = $messageModel->getDeletedIdsForConversation($conversation_id);
$other_status = $conversationModel->getOtherStatus($conversation_id, $slot);

$active_stub = $orderModel->getActiveForConversation($conversation_id);
$active_order_sig = $active_stub
    ? ($active_stub['order_id'] . ':' . $active_stub['status_label'] . ':' . ($active_stub['payment_status'] ?? 'unpaid'))
    : 'none';

// Latest order in this conversation (including Completed/Cancelled) so receipt
// cards in chat also update live when an order finishes.
$latest_stmt = $pdo->prepare(
    "SELECT o.order_id, os.status_label, o.payment_status
     FROM orders o
     JOIN order_statuses os ON o.status_id = os.status_id
     WHERE o.conversation_id = :cid
     ORDER BY o.created_at DESC
     LIMIT 1"
);
$latest_stmt->execute(['cid' => $conversation_id]);
$latest_stub = $latest_stmt->fetch();
$order_sig = $latest_stub
    ? ($latest_stub['order_id'] . ':' . $latest_stub['status_label'] . ':' . ($latest_stub['payment_status'] ?? 'unpaid'))
    : 'none';

$updated_order_id = 0;
$updated_order_html = '';
if ($client_order_sig !== '' && $client_order_sig !== $order_sig && $latest_stub) {
    $order = $orderModel->getWithItems((string) $latest_stub['order_id']);
    if ($order) {
        $updated_order_id = (string) $order['order_id'];
        ob_start();
        include __DIR__ . '/_receipt_card.php';
        $updated_order_html = ob_get_clean();
    }
}

echo json_encode([
    "is_cafe"            => ($conversation['conversation_type'] ?? 'cafe') === 'cafe',
    "viewer_role"        => $role,
    "messages"           => $messages,
    "reactions"          => $reactions,
    "deleted_ids"        => $deleted_ids,
    "other_typing"       => $other_status['other_typing'],
    "other_read_id"      => $other_status['other_read_id'],
    "order_sig"          => $order_sig,
    "active_order_sig"   => $active_order_sig,
    "updated_order_id"   => $updated_order_id,
    "updated_order_html" => $updated_order_html,
]);
