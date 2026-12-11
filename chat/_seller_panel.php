<?php
// Partial — Seller "Cash Register" Panel (desktop right pane + mobile bottom sheet).
// Expects in scope: $pdo, $conversation_id, $conversation, $orderModel, $other (customer), $other_avatar, $other_name, $is_peer.
if ($is_peer) {
    include __DIR__ . '/_order_panel.php';
    return;
}

$cafe_id = (string) $conversation['cafe_id'];
$customer_id = (string) $conversation['customer_user_id'];
$total_orders_here = $orderModel->countCustomerOrdersAtCafe($customer_id, $cafe_id);

$active_stub = $active_order_stub ?? $orderModel->getActiveForConversation($conversation_id);
$panel_order = $active_stub ? ($orders_by_id[(string) $active_stub['order_id']] ?? $orderModel->getWithItems((string) $active_stub['order_id'])) : null;
$recent_paid = $orderModel->getRecentPaidForCafe($cafe_id, 4);
$return_to = '/chat/conversation.php?id=' . (string) $conversation_id;
?>
<div class="space-y-4 p-4">
    <!-- Customer Info -->
    <div class="flex items-center gap-3 rounded-2xl border border-line bg-surface2/50 p-3">
        <?php render_avatar($other_avatar ?? null, $other_name ?? 'Customer', 'w-10 h-10'); ?>
        <div class="min-w-0 flex-1">
            <p class="truncate text-sm font-bold text-ink"><?= htmlspecialchars($other_name ?? 'Customer', ENT_QUOTES, 'UTF-8') ?></p>
            <p class="text-[11px] text-muted">
                <?= $total_orders_here > 1 ? 'Returning · ' . $total_orders_here . ' orders' : ($total_orders_here === 1 ? '1 order' : 'New customer') ?>
            </p>
        </div>
    </div>

    <!-- Active Order Cash Register -->
    <?php if ($panel_order): ?>
        <?php
        $poid = (string) $panel_order['order_id'];
        $pStatus = (string) $panel_order['status_label'];
        $pPay = (string) ($panel_order['payment_status'] ?? 'unpaid');
        $pTotal = (float) $panel_order['total_amount'];
        $nextStatuses = $orderModel->getAllowedNextStatuses($pStatus, $panel_order['fulfillment_type'] ?? 'pickup');
        ?>
        <div class="rounded-2xl border border-line bg-surface p-3.5">
            <div class="flex items-center justify-between gap-2">
                <h3 class="text-sm font-extrabold text-ink">Order #<?= $poid ?></h3>
                <span class="rounded-full bg-accent/15 px-2.5 py-0.5 text-[10px] font-bold text-accent"><?= htmlspecialchars($pStatus, ENT_QUOTES, 'UTF-8') ?></span>
            </div>

            <div class="mt-2.5 space-y-1 text-xs">
                <?php foreach ($panel_order['items'] as $it): ?>
                    <div class="flex justify-between gap-2">
                        <span class="truncate text-ink"><?= (int) $it['quantity'] ?>&times; <?= htmlspecialchars($it['product_name'], ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="shrink-0 font-bold text-ink">&#8369;<?= number_format((float) $it['line_total'], 2) ?></span>
                    </div>
                <?php endforeach; ?>
                <div class="mt-2 flex justify-between border-t border-dashed border-line pt-2 font-black text-ink">
                    <span>Total</span>
                    <span>&#8369;<?= number_format($pTotal, 2) ?></span>
                </div>
            </div>

            <!-- Next valid status actions -->
            <?php if (!empty($nextStatuses)): ?>
                <div class="mt-3 flex flex-wrap gap-1.5">
                    <?php foreach ($nextStatuses as $nextLabel): ?>
                        <?php $isCancel = ($nextLabel === 'Cancelled'); ?>
                        <form method="post" action="/orders/update_status.php" class="seller-ajax-form flex-1 min-w-[110px]" <?= $isCancel ? 'data-confirm-ajax="Cancel this order?"' : '' ?>>
                            <input type="hidden" name="order_id" value="<?= $poid ?>">
                            <input type="hidden" name="from_status" value="<?= htmlspecialchars($pStatus, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="to_status" value="<?= htmlspecialchars($nextLabel, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="return_to" value="<?= htmlspecialchars($return_to, ENT_QUOTES, 'UTF-8') ?>">
                            <button type="submit"
                                    class="w-full rounded-xl py-2 px-3 text-xs font-bold transition <?= $isCancel ? 'border border-red-500/30 bg-red-500/10 text-red-500 hover:bg-red-500/20' : 'bg-accent text-white hover:opacity-95' ?>">
                                <?= htmlspecialchars($nextLabel, ENT_QUOTES, 'UTF-8') ?>
                            </button>
                        </form>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <!-- Payment Verification -->
            <div class="mt-3 border-t border-line pt-3">
                <?php if ($pPay === 'confirmed'): ?>
                    <p class="flex items-center gap-1.5 text-xs font-bold text-green-600 dark:text-green-400">
                        <?php icon('check-circle', 'w-4 h-4'); ?> Bayad na &middot; verified
                    </p>
                <?php elseif ($pPay === 'proof_submitted'): ?>
                    <p class="mb-2 text-xs font-bold text-amber-500">Payment proof uploaded</p>
                    <?php if (!empty($panel_order['payment_proof_url'])): ?>
                        <img src="<?= htmlspecialchars($panel_order['payment_proof_url'], ENT_QUOTES, 'UTF-8') ?>" alt="Proof" class="lightbox-img mb-2 h-28 w-full cursor-pointer rounded-xl border border-line object-cover">
                    <?php endif; ?>
                    <form method="post" action="/orders/confirm_payment.php" class="seller-ajax-form">
                        <input type="hidden" name="order_id" value="<?= $poid ?>">
                        <input type="hidden" name="return_to" value="<?= htmlspecialchars($return_to, ENT_QUOTES, 'UTF-8') ?>">
                        <button type="submit" class="w-full rounded-xl bg-green-600 py-2 text-xs font-extrabold text-white hover:bg-green-700">
                            Confirm payment &#10003;
                        </button>
                    </form>
                <?php else: ?>
                    <p class="text-[11px] font-semibold text-muted">Payment: Unpaid</p>
                <?php endif; ?>
            </div>
        </div>
    <?php else: ?>
        <div class="rounded-2xl border border-dashed border-line p-4 text-center text-xs text-muted">
            No active order in this chat.
        </div>
    <?php endif; ?>

    <!-- Verified Payments Feed ("Bayad na" pings) -->
    <?php if (!empty($recent_paid)): ?>
        <div class="border-t border-line pt-3">
            <p class="mb-2 text-[11px] font-bold uppercase tracking-wider text-muted">Verified payments</p>
            <div class="space-y-2">
                <?php foreach ($recent_paid as $rp): ?>
                    <div class="rounded-xl border border-line bg-surface2/50 px-3 py-2 text-xs">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-extrabold text-green-600 dark:text-green-400">Bayad na: &#8369;<?= number_format((float) $rp['total_amount'], 2) ?></span>
                            <span class="text-[10px] text-muted"><?= htmlspecialchars(date('g:i A', strtotime($rp['updated_at'])), ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        <p class="mt-0.5 truncate text-[11px] text-muted">Order #<?= (string) $rp['order_id'] ?> &middot; <?= (int) $rp['item_count'] ?> item(s) &middot; <?= htmlspecialchars($rp['customer_name'], ENT_QUOTES, 'UTF-8') ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</div>
