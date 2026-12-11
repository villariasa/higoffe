<?php
// Partial — itemized receipt card rendered inside a chat bubble for order_card messages.
// Expects $order (from Order::getWithItems()) and $role in scope.
require_once __DIR__ . '/../includes/icons.php';
if (empty($order)) {
    return;
}
$oid = (string) $order['order_id'];
$status = (string) ($order['status_label'] ?? 'Pending');
$payStatus = (string) ($order['payment_status'] ?? 'unpaid');
$isDelivery = ($order['fulfillment_type'] ?? 'pickup') === 'delivery';
$total = (float) ($order['total_amount'] ?? 0);
$charges = (float) ($order['additional_charges'] ?? 0);
$items = $order['items'] ?? [];
?>
<div class="w-[270px] sm:w-[300px] rounded-2xl border border-line bg-surface p-3.5 text-ink shadow-sm" data-receipt-order-id="<?= $oid ?>">
    <div class="flex items-center justify-between gap-2 border-b border-dashed border-line pb-2">
        <div class="flex items-center gap-1.5 min-w-0">
            <?php icon('receipt', 'w-4 h-4 shrink-0 text-accent'); ?>
            <span class="truncate text-xs font-extrabold">Order #<?= $oid ?></span>
            <span class="rounded-full bg-surface2 px-2 py-0.5 text-[10px] font-bold text-muted"><?= $isDelivery ? 'Delivery' : 'Pickup' ?></span>
        </div>
        <span class="shrink-0 rounded-full px-2 py-0.5 text-[10px] font-bold <?= match ($status) {
            'Completed' => 'bg-green-500/15 text-green-600 dark:text-green-400',
            'Cancelled' => 'bg-red-500/15 text-red-600 dark:text-red-400',
            'Ready for Pickup', 'Out for Delivery' => 'bg-green-500/15 text-green-600 dark:text-green-400',
            default => 'bg-accent/15 text-accent',
        } ?>"><?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?></span>
    </div>

    <!-- Line items -->
    <div class="mt-2.5 space-y-2">
        <?php foreach ($items as $it): ?>
            <div class="flex items-start justify-between gap-2 text-xs">
                <div class="flex min-w-0 items-center gap-2">
                    <div class="h-7 w-7 shrink-0 overflow-hidden rounded-lg bg-surface2">
                        <?php if (!empty($it['product_image_url'])): ?>
                            <img src="<?= htmlspecialchars($it['product_image_url'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="h-full w-full object-cover">
                        <?php else: ?>
                            <div class="flex h-full w-full items-center justify-center text-muted"><?php icon('beaker', 'w-3.5 h-3.5'); ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="min-w-0">
                        <p class="truncate font-semibold text-ink"><?= (int) $it['quantity'] ?>&times; <?= htmlspecialchars($it['product_name'], ENT_QUOTES, 'UTF-8') ?></p>
                        <?php
                        $metaParts = [];
                        if (!empty($it['size_label'])) $metaParts[] = $it['size_label'];
                        foreach (($it['addons'] ?? []) as $ad) {
                            $metaParts[] = '+' . $ad['addon_label'];
                        }
                        ?>
                        <?php if (!empty($metaParts)): ?>
                            <p class="truncate text-[10px] text-muted"><?= htmlspecialchars(implode(' · ', $metaParts), ENT_QUOTES, 'UTF-8') ?></p>
                        <?php endif; ?>
                    </div>
                </div>
                <span class="shrink-0 font-bold text-ink">&#8369;<?= number_format((float) $it['line_total'], 2) ?></span>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Fulfillment & Total -->
    <div class="mt-2.5 border-t border-dashed border-line pt-2 text-xs">
        <div class="flex items-center justify-between text-muted">
            <span><?= $isDelivery ? 'Delivery fee' : 'Pickup at the shop' ?></span>
            <span>&#8369;<?= number_format($charges, 2) ?></span>
        </div>
        <div class="mt-1 flex items-center justify-between text-sm font-black text-ink">
            <span>Total</span>
            <span>&#8369;<?= number_format($total, 2) ?></span>
        </div>
        <p class="mt-0.5 text-[10px] text-muted">Priced from the café's menu &#10003;</p>
    </div>

    <!-- Action -->
    <div class="mt-3">
        <?php if ($role === 'customer'): ?>
            <?php if ($status === 'Completed'): ?>
                <a href="/orders/reorder.php?order_id=<?= $oid ?>"
                   class="flex w-full items-center justify-center gap-1.5 rounded-xl border border-line bg-surface2 py-2 text-xs font-bold text-ink transition hover:border-accent hover:text-accent">
                    &#x21bb; Order again
                </a>
            <?php elseif ($status === 'Cancelled'): ?>
                <span class="block w-full rounded-xl bg-red-500/10 py-2 text-center text-xs font-bold text-red-500">Order cancelled</span>
            <?php elseif ($status === 'Pending'): ?>
                <span class="block w-full rounded-xl bg-surface2 py-2 text-center text-[11px] font-semibold text-muted">Waiting for café to confirm…</span>
            <?php elseif ($payStatus === 'confirmed'): ?>
                <div class="flex items-center justify-between rounded-xl bg-green-500/15 px-3 py-2 text-xs font-bold text-green-600 dark:text-green-400">
                    <span>Paid &middot; verified &#10003;</span>
                    <a href="/orders/view.php?id=<?= $oid ?>" class="underline">Details</a>
                </div>
            <?php elseif ($payStatus === 'proof_submitted'): ?>
                <span class="block w-full rounded-xl bg-amber-500/15 py-2 text-center text-[11px] font-bold text-amber-600 dark:text-amber-400">Payment proof sent &middot; checking</span>
            <?php else: ?>
                <button type="button"
                        class="pay-order-btn w-full rounded-xl bg-accent py-2.5 text-xs font-extrabold text-white shadow-sm transition hover:opacity-95"
                        data-order-id="<?= $oid ?>"
                        data-amount="<?= number_format($total, 2) ?>">
                    Pay &#8369;<?= number_format($total, 2) ?>
                </button>
                <p class="mt-1 text-center text-[10px] text-muted">GCash &middot; Maya &middot; QR Ph or upload proof</p>
            <?php endif; ?>
        <?php else: ?>
            <button type="button"
                    class="manage-order-btn block w-full rounded-xl border border-line bg-surface2 py-2 text-center text-xs font-bold text-ink transition hover:border-accent hover:text-accent"
                    data-order-id="<?= $oid ?>">
                Manage Order #<?= $oid ?>
            </button>
        <?php endif; ?>
    </div>
</div>
