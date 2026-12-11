<?php
// Live polling endpoint for seller_dashboard.php: returns per-status counts
// and the current tab's order rows so new/updated orders appear without reload.
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/Cafe.php';
require_once __DIR__ . '/../models/Order.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_role('seller');

$pdo = (new Database())->connect();
$cafe = (new Cafe($pdo))->getByOwner((string) $_SESSION['user_id']);
header('Content-Type: application/json');
header('Cache-Control: no-store');

if (!$cafe) {
    echo json_encode(['ok' => false, 'counts' => [], 'orders' => []]);
    exit;
}

$cafe_id = (string) $cafe['cafe_id'];
$statuses = ['Pending', 'Confirmed', 'Preparing', 'Ready for Pickup', 'Out for Delivery', 'Completed', 'Cancelled'];
$active_status = in_array($_GET['status'] ?? '', $statuses, true) ? $_GET['status'] : 'Pending';

$stmtCounts = $pdo->prepare(
    "SELECT os.status_label, COUNT(*) AS cnt
     FROM orders o
     JOIN order_statuses os ON o.status_id = os.status_id
     WHERE o.cafe_id = :cafe_id
     GROUP BY os.status_label"
);
$stmtCounts->execute([':cafe_id' => $cafe_id]);
$counts = array_fill_keys($statuses, 0);
foreach ($stmtCounts->fetchAll() as $row) {
    if (isset($counts[$row['status_label']])) {
        $counts[$row['status_label']] = (int) $row['cnt'];
    }
}

$orders = (new Order($pdo))->getForSellerByStatus($cafe_id, $active_status);
$formatted = array_map(fn($o) => [
    'order_id'            => (string) $o['order_id'],
    'customer_name'       => (string) $o['customer_name'],
    'customer_avatar_url' => (string) ($o['customer_avatar_url'] ?? ''),
    'total_amount'        => (float) $o['total_amount'],
    'payment_status'      => (string) ($o['payment_status'] ?? 'unpaid'),
    'created_label'       => date('M j, g:i A', strtotime($o['created_at'])),
], $orders);

echo json_encode(['ok' => true, 'counts' => $counts, 'orders' => $formatted]);
