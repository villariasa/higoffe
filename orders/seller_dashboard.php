<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/Cafe.php';
require_once __DIR__ . '/../models/Order.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/components.php';
require_role('seller');

$pdo = (new Database())->connect();
$cafeModel = new Cafe($pdo);
$cafe = $cafeModel->getByOwner((string) $_SESSION['user_id']);

if (!$cafe) {
    header("Location: /cafes/profile.php");
    exit;
}

$cafe_id = (string) $cafe['cafe_id'];
$orderModel = new Order($pdo);
$statuses = ['Pending', 'Confirmed', 'Preparing', 'Ready for Pickup', 'Out for Delivery', 'Completed', 'Cancelled'];
$active_status = in_array($_GET['status'] ?? '', $statuses, true) ? $_GET['status'] : 'Pending';
$orders = $orderModel->getForSellerByStatus($cafe_id, $active_status);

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

$page_title = 'Orders';
$back_url = '/queue/index.php';
require_once __DIR__ . '/../includes/header.php';
?>

<!-- Status tabs with live counts -->
<div class="no-scrollbar flex gap-2 overflow-x-auto px-4 pt-3 lg:px-6" id="seller-status-tabs">
    <?php foreach ($statuses as $status): ?>
        <?php $is_status_active = $status === $active_status; $cnt = $counts[$status] ?? 0; ?>
        <a href="/orders/seller_dashboard.php?status=<?= urlencode($status) ?>"
           data-status-tab="<?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>"
           class="inline-flex shrink-0 items-center gap-1.5 rounded-full px-3.5 py-1.5 text-xs font-semibold <?= $is_status_active ? 'bg-coffee text-white' : 'bg-white text-stone-600 border border-stone-200' ?>">
            <span><?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?></span>
            <span class="tab-count rounded-full px-1.5 py-0.5 text-[10px] font-bold <?= $is_status_active ? 'bg-white/20 text-white' : 'bg-stone-100 text-stone-600' ?> <?= $cnt === 0 ? 'hidden' : '' ?>"><?= $cnt ?></span>
        </a>
    <?php endforeach; ?>
</div>

<section class="mt-4 px-4 lg:px-6" id="seller-orders-section" data-active-status="<?= htmlspecialchars($active_status, ENT_QUOTES, 'UTF-8') ?>">
    <?php if (empty($orders)): ?>
        <div id="seller-empty-state">
            <?php render_empty_state('receipt', 'No "' . $active_status . '" orders'); ?>
        </div>
        <div id="seller-orders-grid" class="hidden space-y-2 lg:grid lg:grid-cols-2 lg:gap-3 lg:space-y-0 lg:items-start"></div>
    <?php else: ?>
        <div id="seller-empty-state" class="hidden">
            <?php render_empty_state('receipt', 'No "' . $active_status . '" orders'); ?>
        </div>
        <div id="seller-orders-grid" class="space-y-2 lg:grid lg:grid-cols-2 lg:gap-3 lg:space-y-0 lg:items-start">
            <?php foreach ($orders as $order): ?>
                <div class="seller-order-card" data-order-id="<?= (string) $order['order_id'] ?>">
                    <button type="button" class="order-row-toggle flex w-full items-center gap-3 rounded-2xl bg-white p-3.5 text-left active:bg-stone-50" data-order-id="<?= (string) $order['order_id'] ?>">
                        <?php render_avatar($order['customer_avatar_url'] ?? null, $order['customer_name'], 'w-10 h-10'); ?>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-bold text-stone-900"><?= htmlspecialchars($order['customer_name'], ENT_QUOTES, 'UTF-8') ?></p>
                            <p class="text-[11px] text-stone-400">Order #<?= (string) $order['order_id'] ?> · <?= htmlspecialchars(date('M j, g:i A', strtotime($order['created_at'])), ENT_QUOTES, 'UTF-8') ?></p>
                        </div>
                        <div class="shrink-0 text-right">
                            <p class="text-sm font-black text-coffee">&#8369;<?= number_format((float) $order['total_amount'], 2) ?></p>
                            <?php if (($order['payment_status'] ?? 'unpaid') === 'confirmed'): ?>
                                <p class="text-[10px] font-bold text-green-600">PAID</p>
                            <?php elseif (($order['payment_status'] ?? '') === 'proof_submitted'): ?>
                                <p class="text-[10px] font-bold text-amber-600">CHECK PROOF</p>
                            <?php elseif ($active_status !== 'Cancelled'): ?>
                                <p class="text-[10px] font-bold text-red-500">UNPAID</p>
                            <?php endif; ?>
                        </div>
                        <?php icon('chevron-down', 'w-4 h-4 shrink-0 text-stone-300'); ?>
                    </button>
                    <div class="order-detail-panel space-y-2 overflow-hidden transition-[max-height] duration-300 ease-in-out" data-order-id="<?= (string) $order['order_id'] ?>" data-open="0" style="max-height:0px"></div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<script src="/includes/order_toggle.js"></script>
<script>
// Live seller dashboard sync: polls counts & current tab orders every 3s.
(function () {
    const section = document.getElementById('seller-orders-section');
    const grid = document.getElementById('seller-orders-grid');
    const emptyEl = document.getElementById('seller-empty-state');
    if (!section || !grid) return;

    const activeStatus = section.dataset.activeStatus || 'Pending';
    let lastSig = Array.from(grid.querySelectorAll('.seller-order-card'))
        .map(c => c.dataset.orderId).join(',');
    let lastPending = <?= (int) ($counts['Pending'] ?? 0) ?>;

    function esc(s) {
        const d = document.createElement('div');
        d.textContent = s == null ? '' : String(s);
        return d.innerHTML;
    }

    function payBadge(p) {
        if (p === 'confirmed') return '<p class="text-[10px] font-bold text-green-600">PAID</p>';
        if (p === 'proof_submitted') return '<p class="text-[10px] font-bold text-amber-600">CHECK PROOF</p>';
        if (activeStatus !== 'Cancelled') return '<p class="text-[10px] font-bold text-red-500">UNPAID</p>';
        return '';
    }

    async function pollSeller() {
        if (!document.body.contains(section) || document.hidden) return;
        try {
            const res = await fetch('/orders/seller_poll.php?status=' + encodeURIComponent(activeStatus), { cache: 'no-store' });
            if (!res.ok) return;
            const data = await res.json();
            if (!data.ok) return;

            // Update tab counts
            Object.entries(data.counts || {}).forEach(([st, cnt]) => {
                const tab = document.querySelector('[data-status-tab="' + st + '"] .tab-count');
                if (!tab) return;
                tab.textContent = cnt;
                tab.classList.toggle('hidden', cnt === 0);
            });

            const newPending = parseInt((data.counts || {}).Pending || 0, 10);
            if (newPending > lastPending && window.higoffeToast) {
                window.higoffeToast('New incoming order received!', 'info');
            }
            lastPending = newPending;

            // Only re-render grid if order list changed and no panel is currently open
            const openPanel = grid.querySelector('.order-detail-panel[data-open="1"]');
            const nextSig = (data.orders || []).map(o => o.order_id).join(',');
            if (nextSig !== lastSig && !openPanel) {
                lastSig = nextSig;
                if (!data.orders.length) {
                    grid.classList.add('hidden');
                    grid.innerHTML = '';
                    emptyEl.classList.remove('hidden');
                } else {
                    emptyEl.classList.add('hidden');
                    grid.classList.remove('hidden');
                    grid.innerHTML = data.orders.map(o => {
                        const initial = esc((o.customer_name || 'C').charAt(0).toUpperCase());
                        const avatarHtml = o.customer_avatar_url
                            ? `<img src="${esc(o.customer_avatar_url)}" alt="${esc(o.customer_name)}" class="h-10 w-10 shrink-0 rounded-full object-cover border border-stone-200">`
                            : `<span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-coffee text-sm font-bold text-white">${initial}</span>`;
                        const amt = parseFloat(o.total_amount || 0).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
                        return `<div class="seller-order-card" data-order-id="${o.order_id}">
                            <button type="button" class="order-row-toggle flex w-full items-center gap-3 rounded-2xl bg-white p-3.5 text-left active:bg-stone-50" data-order-id="${o.order_id}">
                                ${avatarHtml}
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-bold text-stone-900">${esc(o.customer_name)}</p>
                                    <p class="text-[11px] text-stone-400">Order #${o.order_id} · ${esc(o.created_label)}</p>
                                </div>
                                <div class="shrink-0 text-right">
                                    <p class="text-sm font-black text-coffee">&#8369;${amt}</p>
                                    ${payBadge(o.payment_status)}
                                </div>
                            </button>
                            <div class="order-detail-panel space-y-2 overflow-hidden transition-[max-height] duration-300 ease-in-out" data-order-id="${o.order_id}" data-open="0" style="max-height:0px"></div>
                        </div>`;
                    }).join('');
                    document.dispatchEvent(new Event('turbo:load'));
                }
            }
        } catch (err) { /* retry next tick */ }
    }

    const t = setInterval(function () {
        if (!document.body.contains(section)) { clearInterval(t); return; }
        pollSeller();
    }, 3000);
})();
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
