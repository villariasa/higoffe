<?php
// Partial — Instagram-style, order-aware conversation list pane.
// Expects in scope: $pdo, $user_id, $role, and optionally $active_conversation_id.
require_once __DIR__ . '/../models/Conversation.php';
require_once __DIR__ . '/../models/Order.php';
require_once __DIR__ . '/../includes/components.php';

$active_conversation_id = $active_conversation_id ?? '';

$listConversationModel = new Conversation($pdo);
$listOrderModel = new Order($pdo);

if ($role === 'customer') {
    $list_conversations = $listConversationModel->getForCustomer($user_id);
    $active_rail_orders = $listOrderModel->getActiveForCustomerRail($user_id);
} else {
    $list_conversations = $listConversationModel->getActiveForSeller($user_id);
    $active_rail_orders = [];
}

if (!function_exists('higoffe_msg_preview')) {
    function higoffe_msg_preview(array $conv, string $viewer_id): string {
        if (!empty($conv['active_order_id']) && !empty($conv['active_order_status'])) {
            return 'Order #' . (string) $conv['active_order_id'] . ' · ' . $conv['active_order_status'];
        }
        $type = (string) ($conv['last_message_type'] ?? '');
        $body = trim((string) ($conv['last_message_body'] ?? ''));
        $mine = (string) ($conv['last_message_sender_id'] ?? '') === $viewer_id;
        if ($type === 'image') {
            return ($mine ? 'You: ' : '') . 'Sent a photo';
        }
        if ($type === 'order_card') {
            return ($mine ? 'You: ' : '') . 'Sent an order';
        }
        if ($body === '') {
            return 'Start a conversation';
        }
        return ($mine ? 'You: ' : '') . $body;
    }
}
?>
<div class="flex h-full flex-col bg-surface" id="conv-list-root">
    <!-- Search -->
    <div class="border-b border-line p-3">
        <div class="relative">
            <span class="absolute left-3 top-1/2 -translate-y-1/2 text-muted"><?php icon('magnifying-glass', 'w-4 h-4'); ?></span>
            <input type="search" id="conv-search-input" placeholder="Search chats…"
                   class="w-full rounded-full border border-line bg-surface2 py-2 pl-9 pr-3 text-xs text-ink placeholder:text-muted focus:border-accent focus:outline-none">
        </div>

        <?php if ($role === 'customer'): ?>
            <div class="mt-2.5 flex items-center gap-1.5" role="tablist">
                <button type="button" class="conv-tab-btn rounded-full bg-accent px-3 py-1 text-[11px] font-bold text-white" data-filter="all">All</button>
                <button type="button" class="conv-tab-btn rounded-full bg-surface2 px-3 py-1 text-[11px] font-bold text-muted hover:text-ink" data-filter="cafe">Cafés</button>
                <button type="button" class="conv-tab-btn rounded-full bg-surface2 px-3 py-1 text-[11px] font-bold text-muted hover:text-ink" data-filter="peer">Friends</button>
            </div>
        <?php endif; ?>
    </div>

    <!-- Active Orders Rail (replaces IG Notes row with live order status rings) -->
    <?php if (!empty($active_rail_orders)): ?>
        <div class="border-b border-line px-3 py-2.5">
            <p class="mb-2 text-[10px] font-bold uppercase tracking-wider text-muted">Active orders</p>
            <div class="no-scrollbar flex gap-3 overflow-x-auto pb-0.5">
                <?php foreach ($active_rail_orders as $ro): ?>
                    <?php
                    $ring = match ($ro['status_label']) {
                        'Ready for Pickup', 'Out for Delivery' => 'ring-green-500',
                        'Preparing', 'Confirmed'               => 'ring-accent',
                        default                                => 'ring-amber-400',
                    };
                    ?>
                    <a href="/chat/conversation.php?id=<?= (string) $ro['conversation_id'] ?>" class="flex w-16 shrink-0 flex-col items-center text-center group">
                        <div class="rounded-full p-0.5 ring-2 <?= $ring ?>">
                            <?php render_avatar($ro['logo_url'] ?? null, $ro['cafe_name'], 'w-11 h-11'); ?>
                        </div>
                        <span class="mt-1 w-full truncate text-[11px] font-bold text-ink group-hover:text-accent"><?= htmlspecialchars($ro['cafe_name'], ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="w-full truncate text-[9px] font-semibold text-muted"><?= htmlspecialchars($ro['status_label'], ENT_QUOTES, 'UTF-8') ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- Conversation Rows -->
    <div class="flex-1 overflow-y-auto">
        <?php if (empty($list_conversations)): ?>
            <div class="p-4">
                <?php render_empty_state('chat-bubble', 'No conversations yet', $role === 'customer' ? 'Visit a café and tap "Chat & Order" to start.' : 'Accept an inquiry from your queue to start chatting.'); ?>
            </div>
        <?php else: ?>
            <div class="divide-y divide-line lg:divide-y-0 lg:space-y-1 lg:p-2" id="conv-rows-wrap">
                <?php foreach ($list_conversations as $conv): ?>
                    <?php
                    $is_active_row = (string) $conv['conversation_id'] === (string) $active_conversation_id;
                    $row_is_peer = ($conv['conversation_type'] ?? 'cafe') === 'peer';
                    $type_key = $row_is_peer ? 'peer' : 'cafe';
                    if ($row_is_peer) {
                        $row_name   = $conv['peer_name'] ?? 'Friend';
                        $row_avatar = $conv['peer_avatar_url'] ?? null;
                    } else {
                        $row_name   = $role === 'customer' ? ($conv['cafe_name'] ?? 'Café') : ($conv['customer_name'] ?? 'Customer');
                        $row_avatar = $role === 'customer' ? ($conv['logo_url'] ?? null) : ($conv['customer_avatar_url'] ?? null);
                    }
                    $unread  = (int) ($conv['unread_count'] ?? 0);
                    $preview = higoffe_msg_preview($conv, (string) $user_id);
                    ?>
                    <a href="/chat/conversation.php?id=<?= (string) $conv['conversation_id'] ?>"
                       data-conv-type="<?= $type_key ?>"
                       data-search-name="<?= htmlspecialchars(mb_strtolower($row_name), ENT_QUOTES, 'UTF-8') ?>"
                       class="conv-row flex items-center gap-3 px-4 py-3 transition lg:rounded-xl lg:px-3 <?= $is_active_row ? 'bg-accent/10' : 'hover:bg-surface2' ?>">
                        <?php render_avatar($row_avatar, $row_name, 'w-11 h-11', $conv['other_last_active_at'] ?? null); ?>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-2">
                                <p class="truncate text-sm <?= $unread > 0 ? 'font-extrabold text-ink' : 'font-semibold text-ink' ?>"><?= htmlspecialchars($row_name, ENT_QUOTES, 'UTF-8') ?></p>
                                <span class="shrink-0 text-[10px] text-muted"><?= htmlspecialchars(time_ago($conv['last_message_at']), ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                            <div class="mt-0.5 flex items-center justify-between gap-2">
                                <p class="truncate text-xs <?= $unread > 0 ? 'font-semibold text-ink' : 'text-muted' ?>"><?= htmlspecialchars($preview, ENT_QUOTES, 'UTF-8') ?></p>
                                <?php if ($unread > 0): ?>
                                    <span class="flex h-4 min-w-4 shrink-0 items-center justify-center rounded-full bg-accent px-1 text-[9px] font-bold text-white"><?= $unread > 99 ? '99+' : $unread ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
(function () {
    const root = document.getElementById('conv-list-root');
    if (!root || root.dataset.bound === '1') return;
    root.dataset.bound = '1';

    let activeFilter = 'all';
    const searchInput = root.querySelector('#conv-search-input');

    function applyFilter() {
        const q = (searchInput ? searchInput.value : '').trim().toLowerCase();
        root.querySelectorAll('.conv-row').forEach(function (row) {
            const typeOk = activeFilter === 'all' || row.dataset.convType === activeFilter;
            const nameOk = !q || (row.dataset.searchName || '').includes(q);
            row.classList.toggle('hidden', !(typeOk && nameOk));
        });
    }

    root.querySelectorAll('.conv-tab-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            activeFilter = btn.dataset.filter || 'all';
            root.querySelectorAll('.conv-tab-btn').forEach(function (b) {
                const on = b === btn;
                b.className = 'conv-tab-btn rounded-full px-3 py-1 text-[11px] font-bold ' +
                    (on ? 'bg-accent text-white' : 'bg-surface2 text-muted hover:text-ink');
            });
            applyFilter();
        });
    });

    if (searchInput) {
        searchInput.addEventListener('input', applyFilter);
    }
})();
</script>
