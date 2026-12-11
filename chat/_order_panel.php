<?php
// Partial — Customer Order Panel (desktop right pane + mobile bottom sheet).
// Expects in scope: $pdo, $conversation_id, $conversation, $orderModel, $other (café row), $is_peer.
if ($is_peer) {
    ?>
    <div class="p-5 text-center">
        <?php render_avatar($other_avatar ?? null, $other_name ?? 'Friend', 'w-14 h-14 mx-auto'); ?>
        <p class="mt-3 text-sm font-bold text-ink"><?= htmlspecialchars($other_name ?? 'Friend', ENT_QUOTES, 'UTF-8') ?></p>
        <p class="mt-0.5 text-xs text-muted">Direct message</p>
        <?php if (!empty($other_profile_url)): ?>
            <a href="<?= htmlspecialchars($other_profile_url, ENT_QUOTES, 'UTF-8') ?>" class="mt-4 inline-block rounded-full border border-line bg-surface2 px-4 py-2 text-xs font-bold text-ink hover:border-accent hover:text-accent">View profile</a>
        <?php endif; ?>
    </div>
    <?php
    return;
}

$active_stub = $active_order_stub ?? $orderModel->getActiveForConversation($conversation_id);
$panel_order = $active_stub ? ($orders_by_id[(string) $active_stub['order_id']] ?? $orderModel->getWithItems((string) $active_stub['order_id'])) : null;
$past_orders = $orderModel->getPastForConversation($conversation_id, $panel_order ? (string) $panel_order['order_id'] : 0, 5);
?>
<div class="space-y-4 p-4">
    <?php if ($panel_order): ?>
        <?php
        $poid = (string) $panel_order['order_id'];
        $pStatus = (string) $panel_order['status_label'];
        $pPay = (string) ($panel_order['payment_status'] ?? 'unpaid');
        $pDelivery = ($panel_order['fulfillment_type'] ?? 'pickup') === 'delivery';
        $pTotal = (float) $panel_order['total_amount'];
        $events = $panel_order['events'] ?? [];

        $rankMap = [
            'Pending' => 1, 'Confirmed' => 2, 'Preparing' => 3,
            'Ready for Pickup' => 4, 'Out for Delivery' => 4, 'Completed' => 5,
        ];
        $curRank = $rankMap[$pStatus] ?? 0;
        $isCancelled = ($pStatus === 'Cancelled');

        $steps = [
            ['label' => 'Order sent in chat', 'done' => true, 'time' => $events['created'] ?? $panel_order['created_at']],
            ['label' => 'Café confirmed',     'done' => $curRank >= 2, 'time' => $events['status:Confirmed'] ?? null],
            ['label' => 'Payment',            'done' => $pPay === 'confirmed', 'time' => $events['payment:confirmed'] ?? null, 'is_pay' => true],
            ['label' => 'Preparing',          'done' => $curRank >= 3, 'time' => $events['status:Preparing'] ?? null],
            ['label' => $pDelivery ? 'Out for delivery' : 'Ready for pickup', 'done' => $curRank >= 4, 'time' => $events['status:' . ($pDelivery ? 'Out for Delivery' : 'Ready for Pickup')] ?? null],
            ['label' => 'Completed',          'done' => $curRank >= 5, 'time' => $events['status:Completed'] ?? null],
        ];
        ?>
        <div>
            <div class="flex items-center justify-between gap-2">
                <h3 class="text-sm font-extrabold text-ink">Your order #<?= $poid ?></h3>
                <span class="rounded-full bg-surface2 px-2.5 py-0.5 text-[10px] font-bold text-muted"><?= $pDelivery ? 'Delivery' : 'Pickup' ?></span>
            </div>

            <!-- Itemized summary -->
            <div class="mt-2.5 rounded-2xl border border-line bg-surface2/60 p-3 text-xs">
                <div class="space-y-1.5">
                    <?php foreach ($panel_order['items'] as $it): ?>
                        <div class="flex items-center justify-between gap-2">
                            <span class="truncate text-ink"><?= (int) $it['quantity'] ?>&times; <?= htmlspecialchars($it['product_name'], ENT_QUOTES, 'UTF-8') ?></span>
                            <span class="shrink-0 font-bold text-ink">&#8369;<?= number_format((float) $it['line_total'], 2) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="mt-2 flex items-center justify-between border-t border-dashed border-line pt-2 font-black text-ink">
                    <span>Total</span>
                    <span>&#8369;<?= number_format($pTotal, 2) ?></span>
                </div>
            </div>

            <!-- Live Checklist -->
            <div class="mt-4">
                <p class="mb-2.5 text-[11px] font-bold uppercase tracking-wider text-muted">Progress</p>
                <div class="space-y-3">
                    <?php foreach ($steps as $idx => $st): ?>
                        <?php
                        $isPayStep = !empty($st['is_pay']);
                        $isCurrent = !$isCancelled && !$st['done'] && ($idx === 1 || ($steps[$idx - 1]['done'] ?? false));
                        ?>
                        <div class="flex items-start gap-2.5">
                            <span class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[10px] font-bold <?= $st['done'] ? 'bg-green-500 text-white' : ($isCurrent ? 'border-2 border-accent bg-accent/15 text-accent' : 'border border-line bg-surface2 text-muted') ?>">
                                <?= $st['done'] ? '&#10003;' : ($isCurrent ? '&bull;' : '') ?>
                            </span>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="text-xs <?= $st['done'] || $isCurrent ? 'font-bold text-ink' : 'text-muted' ?>"><?= htmlspecialchars($st['label'], ENT_QUOTES, 'UTF-8') ?></p>
                                    <?php if (!empty($st['time'])): ?>
                                        <span class="text-[10px] text-muted"><?= htmlspecialchars(date('g:i A', strtotime($st['time'])), ENT_QUOTES, 'UTF-8') ?></span>
                                    <?php endif; ?>
                                </div>
                                <?php if ($isPayStep && !$isCancelled && $pPay !== 'confirmed'): ?>
                                    <?php if ($pPay === 'proof_submitted'): ?>
                                        <p class="mt-0.5 text-[11px] font-semibold text-amber-500">Proof sent · waiting for café</p>
                                    <?php elseif ($curRank >= 2): ?>
                                        <button type="button"
                                                class="pay-order-btn mt-1.5 w-full rounded-xl bg-accent py-2 text-xs font-extrabold text-white hover:opacity-95"
                                                data-order-id="<?= $poid ?>"
                                                data-amount="<?= number_format($pTotal, 2) ?>">
                                            Pay &#8369;<?= number_format($pTotal, 2) ?>
                                        </button>
                                    <?php else: ?>
                                        <p class="mt-0.5 text-[11px] text-muted">Unlocks once café confirms</p>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>

                    <?php if ($isCancelled): ?>
                        <div class="flex items-center gap-2.5">
                            <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-red-500 text-[10px] font-bold text-white">&times;</span>
                            <p class="text-xs font-bold text-red-500">Order cancelled</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php else: ?>
        <!-- Café Card when no active order -->
        <div class="rounded-2xl border border-line bg-surface2/50 p-3.5">
            <div class="flex items-center gap-2.5">
                <?php render_avatar($other['logo_url'] ?? null, $other['cafe_name'] ?? 'Café', 'w-10 h-10'); ?>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-bold text-ink"><?= htmlspecialchars($other['cafe_name'] ?? 'Café', ENT_QUOTES, 'UTF-8') ?></p>
                    <?php if (!empty($other['address'])): ?>
                        <p class="truncate text-[11px] text-muted"><?= htmlspecialchars($other['address'], ENT_QUOTES, 'UTF-8') ?></p>
                    <?php endif; ?>
                </div>
            </div>
            <div class="mt-3 flex gap-2">
                <button type="button" class="open-menu-sheet-btn flex-1 rounded-xl bg-accent py-2 text-xs font-bold text-white hover:opacity-95">
                    Browse menu
                </button>
                <a href="/cafes/view.php?id=<?= (string) $conversation['cafe_id'] ?>"
                   class="rounded-xl border border-line bg-surface px-3 py-2 text-xs font-bold text-ink hover:border-accent">
                    Profile
                </a>
            </div>
        </div>
    <?php endif; ?>

    <!-- Past Orders in this Thread -->
    <?php if (!empty($past_orders)): ?>
        <div class="border-t border-line pt-3">
            <p class="mb-2 text-[11px] font-bold uppercase tracking-wider text-muted">Past orders here</p>
            <div class="space-y-2">
                <?php foreach ($past_orders as $po): ?>
                    <div class="flex items-center justify-between gap-2 rounded-xl border border-line bg-surface2/40 px-3 py-2 text-xs">
                        <div class="min-w-0">
                            <p class="font-bold text-ink">#<?= (string) $po['order_id'] ?> &middot; &#8369;<?= number_format((float) $po['total_amount'], 2) ?></p>
                            <p class="text-[10px] text-muted"><?= htmlspecialchars($po['status_label'], ENT_QUOTES, 'UTF-8') ?> &middot; <?= htmlspecialchars(date('M j', strtotime($po['created_at'])), ENT_QUOTES, 'UTF-8') ?></p>
                        </div>
                        <a href="/orders/reorder.php?order_id=<?= (string) $po['order_id'] ?>"
                           class="shrink-0 rounded-full border border-line bg-surface px-2.5 py-1 text-[10px] font-bold text-accent hover:border-accent">
                            Order again
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</div>
