<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../config/Uploads.php';
require_once __DIR__ . '/../models/Order.php';
require_once __DIR__ . '/../models/Message.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/image_upload_field.php';
require_role('customer');

$order_id = trim((string) ($_GET['id'] ?? $_POST['order_id'] ?? ''));

$pdo = (new Database())->connect();
$orderModel = new Order($pdo);
$order = $orderModel->getById($order_id);

if (!$order || (string) $order['customer_user_id'] !== (string) $_SESSION['user_id'] || $order['payment_status'] !== 'unpaid') {
    header("Location: /orders/view.php?id={$order_id}");
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $proof_url = (string) trim($_POST['proof_url'] ?? '');
    if ($proof_url === '') {
        $error = 'Please upload a screenshot of your payment first.';
    } elseif (!Uploads::isAllowedMediaUrl($proof_url)) {
        // Blocks a crafted request from storing a javascript: URL that
        // would execute when rendered inside an <a href>.
        $error = 'Invalid proof URL.';
    } else {
        $success = $orderModel->submitPaymentProof($order_id, $proof_url);
        if ($success) {
            $messageModel = new Message($pdo);
            $messageModel->create((string) $order['conversation_id'], (string) $_SESSION['user_id'], 'image', 'Payment proof', null, $proof_url);
            $messageModel->createSystem((string) $order['conversation_id'], (string) $_SESSION['user_id'], 'Payment proof submitted — waiting for the café to confirm.');
        }
        header("Location: /orders/view.php?id={$order_id}");
        exit;
    }
}

$upload_auth = Uploads::issueToken((string) $_SESSION['user_id'], 'payment_proof');

$page_title = 'Payment proof';
$back_url = '/orders/view.php?id=' . $order_id;
require_once __DIR__ . '/../includes/header.php';
?>

<div class="space-y-3 px-4 py-4 lg:mx-auto lg:max-w-xl lg:px-0">
    <div class="rounded-2xl bg-white p-4">
        <p class="text-sm text-stone-600">Upload a screenshot of your GCash/bank transfer for
            <span class="font-bold">order #<?= (string) $order_id ?></span>
            — <span class="font-black text-coffee">&#8369;<?= number_format((float) $order['total_amount'], 2) ?></span>
        </p>
    </div>

    <?php if ($error !== ''): ?>
        <script>document.addEventListener('DOMContentLoaded', function () { window.higoffeToast(<?= json_encode($error, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>, 'error'); });</script>
    <?php endif; ?>

    <form method="post" class="space-y-3">
        <div class="rounded-2xl bg-white p-4">
            <?php render_image_upload_field($upload_auth, 'proof_url', 'Payment screenshot', '', 5, false); ?>
        </div>
        <button type="submit" class="w-full rounded-xl bg-accent py-3 text-sm font-bold text-white active:opacity-80">Submit</button>
    </form>
</div>
<script src="/includes/image_upload.js"></script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
