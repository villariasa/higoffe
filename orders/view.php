<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../config/Uploads.php';
require_once __DIR__ . '/../models/Cafe.php';
require_once __DIR__ . '/../models/Order.php';
require_once __DIR__ . '/../models/OrderItem.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/components.php';
require_once __DIR__ . '/../includes/image_upload_field.php';

$order_id = trim((string) ($_GET['id'] ?? ''));

$pdo = (new Database())->connect();
$orderModel = new Order($pdo);
$order = $orderModel->getById($order_id);

if (!$order) {
    header("Location: /index.php");
    exit;
}

$user_id = (string) $_SESSION['user_id'];
$role = $_SESSION['role'];

$is_owner_seller = false;
if ($role === 'seller') {
    $cafeModel = new Cafe($pdo);
    $cafe = $cafeModel->getByOwner($user_id);
    $is_owner_seller = $cafe && (string) $order['cafe_id'] === (string) $cafe['cafe_id'];
}

$is_authorized = ($role === 'customer' && (string) $order['customer_user_id'] === $user_id) || $is_owner_seller;

if (!$is_authorized) {
    header("Location: /index.php");
    exit;
}

$next_statuses = $is_owner_seller ? $orderModel->getAllowedNextStatuses($order['status_label'], $order['fulfillment_type'] ?? null) : [];

$orderItemModel = new OrderItem($pdo);
$items = $orderItemModel->getForOrder($order_id);

// Grab-style progress timeline
$use_delivery_timeline = ($order['fulfillment_type'] === 'delivery') || ($order['status_label'] === 'Out for Delivery');
$timeline = $use_delivery_timeline
    ? ['Pending', 'Confirmed', 'Preparing', 'Out for Delivery', 'Completed']
    : ['Pending', 'Confirmed', 'Preparing', 'Ready for Pickup', 'Completed'];
$short_labels = $use_delivery_timeline
    ? ['Pending', 'Confirmed', 'Preparing', 'Delivery', 'Done']
    : ['Pending', 'Confirmed', 'Preparing', 'Ready', 'Done'];
$current_step = array_search($order['status_label'], $timeline, true);
$is_cancelled = $order['status_label'] === 'Cancelled';

$upload_auth = ($role === 'customer' && $order['payment_status'] === 'unpaid')
    ? Uploads::issueToken($user_id, 'payment_proof')
    : null;

$page_title = 'Order #' . $order_id;
$back_url = $role === 'customer' ? '/orders/customer_history.php' : '/orders/seller_dashboard.php';
require_once __DIR__ . '/../includes/header.php';
?>

<div id="order-detail-root"
     data-order-status="<?= htmlspecialchars($order['status_label'], ENT_QUOTES, 'UTF-8') ?>"
     data-payment-status="<?= htmlspecialchars($order['payment_status'], ENT_QUOTES, 'UTF-8') ?>"
     class="space-y-3 px-4 py-4 lg:mx-auto lg:max-w-xl lg:px-0">
    <?php require __DIR__ . '/_order_detail.php'; ?>
</div>
<script>
// Live status — WebSocket-style polling: checks every 2.5s and only swaps
// the DOM when status_label or payment_status actually changes, so there
// is zero flicker when idle and instant feedback when the seller updates.
(function () {
    const root = document.getElementById('order-detail-root');
    const orderId = <?= (string) $order_id ?>;
    let lastStatus = root.dataset.orderStatus || '';
    let lastPayment = root.dataset.paymentStatus || '';

    async function refresh() {
        if (!document.body.contains(root) || document.hidden) return;
        try {
            const res = await fetch('/orders/detail_fragment.php?id=' + orderId, { cache: 'no-store' });
            if (!res.ok) return;
            const nextStatus = res.headers.get('X-Order-Status') || lastStatus;
            const nextPayment = res.headers.get('X-Payment-Status') || lastPayment;
            if (nextStatus === lastStatus && nextPayment === lastPayment) return;

            const html = await res.text();
            root.innerHTML = html;
            if (nextStatus !== lastStatus && window.higoffeToast) {
                window.higoffeToast('Order #' + orderId + ' is now ' + nextStatus, 'success');
            }
            lastStatus = nextStatus;
            lastPayment = nextPayment;
        } catch (err) { /* next tick retries */ }
    }
    const timer = setInterval(function () {
        if (!document.body.contains(root)) { clearInterval(timer); return; }
        refresh();
    }, 2500);
})();
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
