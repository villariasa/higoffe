<?php
// Lightweight JSON polling endpoint for live customer order status updates.
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../includes/auth_check.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    header('Content-Type: application/json');
    echo json_encode(['ok' => false]);
    exit;
}

$pdo = (new Database())->connect();
$uid = (string) $_SESSION['user_id'];
$role = $_SESSION['role'] ?? '';

header('Content-Type: application/json');
header('Cache-Control: no-store');

if ($role === 'customer') {
    $stmt = $pdo->prepare(
        "SELECT o.order_id, os.status_label, o.payment_status
         FROM orders o
         JOIN order_statuses os ON o.status_id = os.status_id
         WHERE o.customer_user_id = :uid
         ORDER BY o.created_at DESC
         LIMIT 50"
    );
    $stmt->execute([':uid' => $uid]);
    echo json_encode(['ok' => true, 'orders' => $stmt->fetchAll()]);
    exit;
}

echo json_encode(['ok' => true, 'orders' => []]);
