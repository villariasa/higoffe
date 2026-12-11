<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/Cafe.php';
require_once __DIR__ . '/../models/Conversation.php';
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

// Use distinct variable names ($waiting_chats, $active_chats, $resolved_chats)
// so included partials (e.g. header.php navigation) never clobber them.
$conversationModel = new Conversation($pdo);
$waiting_raw = $conversationModel->getWaitingQueue((string) $cafe['cafe_id']);
$waiting_chats = is_array($waiting_raw) ? $waiting_raw : [];
$active_raw = $conversationModel->getActiveForSeller((string) $_SESSION['user_id']);
$active_chats = is_array($active_raw) ? $active_raw : [];
$resolved_raw = $conversationModel->getResolvedForCafe((string) $cafe['cafe_id']);
$resolved_chats = is_array($resolved_raw) ? $resolved_raw : [];

$orderModel = new Order($pdo);
$order_summary = [];
foreach (['Pending', 'Confirmed', 'Preparing', 'Ready for Pickup'] as $status_label) {
    $status_orders = $orderModel->getForSellerByStatus((string) $cafe['cafe_id'], $status_label);
    $order_summary[$status_label] = is_array($status_orders) ? count($status_orders) : 0;
}
$week_sales = $orderModel->getCafeSalesSummary((string) $cafe['cafe_id'], 7);

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Café header strip -->
<div class="flex items-center gap-3 px-4 pt-3 lg:px-6 lg:pt-6">
    <?php render_avatar($cafe['logo_url'] ?? null, $cafe['cafe_name'], 'w-10 h-10'); ?>
    <div class="min-w-0 flex-1">
        <p class="truncate text-sm font-black text-stone-900"><?= htmlspecialchars($cafe['cafe_name'], ENT_QUOTES, 'UTF-8') ?></p>
        <p class="text-[11px] text-stone-400">Seller dashboard</p>
    </div>
    <a href="/menu/index.php" class="shrink-0 rounded-full border border-stone-200 bg-white px-3 py-1.5 text-[11px] font-bold text-stone-600">Menu</a>
    <a href="/cafes/profile.php" class="shrink-0 rounded-full border border-stone-200 bg-white px-3 py-1.5 text-[11px] font-bold text-stone-600">Edit café</a>
</div>

<!-- How this works — so customers rarely need to ask in chat -->
<div class="mt-3 flex items-center gap-3 overflow-x-auto px-4 text-[11px] font-semibold text-stone-500 lg:px-6">
    <span class="flex shrink-0 items-center gap-1.5"><span class="flex h-5 w-5 items-center justify-center rounded-full bg-coffee text-[10px] text-white">1</span>Accept an inquiry</span>
    <span class="text-stone-300">&rarr;</span>
    <span class="flex shrink-0 items-center gap-1.5"><span class="flex h-5 w-5 items-center justify-center rounded-full bg-coffee text-[10px] text-white">2</span>Chat — customer sends the order</span>
    <span class="text-stone-300">&rarr;</span>
    <span class="flex shrink-0 items-center gap-1.5"><span class="flex h-5 w-5 items-center justify-center rounded-full bg-coffee text-[10px] text-white">3</span>Update status in Orders</span>
</div>

<!-- This week -->
<div id="queue-stats" class="mt-4 grid grid-cols-2 gap-2 px-4 lg:gap-3 lg:px-6">
    <div class="rounded-2xl bg-white p-3.5 lg:border lg:border-stone-100">
        <p class="text-[10px] font-bold uppercase tracking-wide text-stone-400">Completed (7 days)</p>
        <p class="mt-0.5 text-xl font-black text-stone-900"><?= (int) $week_sales['order_count'] ?></p>
    </div>
    <div class="rounded-2xl bg-white p-3.5 lg:border lg:border-stone-100">
        <p class="text-[10px] font-bold uppercase tracking-wide text-stone-400">Revenue (7 days)</p>
        <p class="mt-0.5 text-xl font-black text-coffee">&#8369;<?= number_format((float) $week_sales['total_revenue'], 2) ?></p>
    </div>
</div>

<!-- Order status summary -->
<div id="queue-order-summary" class="mt-3 grid grid-cols-4 gap-2 px-4 lg:gap-3 lg:px-6">
    <?php foreach ($order_summary as $label => $count): ?>
        <a href="/orders/seller_dashboard.php" class="rounded-xl bg-white p-2.5 text-center">
            <p class="text-lg font-black <?= $count > 0 ? 'text-accent' : 'text-stone-300' ?>"><?= $count ?></p>
            <p class="text-[9px] font-semibold uppercase leading-tight text-stone-500"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></p>
        </a>
    <?php endforeach; ?>
</div>

<!-- Waiting queue -->
<section id="queue-waiting-section" class="mt-5">
    <?php render_section_header('New inquiries (' . count($waiting_chats) . ')'); ?>
    <?php if (empty($waiting_chats)): ?>
        <?php render_empty_state('check-circle', 'Queue is clear', 'New customer inquiries will appear here, oldest first.'); ?>
    <?php else: ?>
        <div id="waiting-list" class="space-y-2 px-4 lg:grid lg:grid-cols-2 lg:gap-3 lg:space-y-0 lg:px-6">
            <?php foreach ($waiting_chats as $conv): ?>
                <div class="flex items-center gap-3 rounded-2xl bg-white p-3">
                    <?php render_avatar($conv['customer_avatar_url'] ?? null, $conv['customer_name'], 'w-10 h-10'); ?>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-bold text-stone-900"><?= htmlspecialchars($conv['customer_name'], ENT_QUOTES, 'UTF-8') ?></p>
                        <p class="text-[11px] text-stone-400">Waiting since <?= htmlspecialchars(date('g:i A', strtotime($conv['created_at'])), ENT_QUOTES, 'UTF-8') ?></p>
                    </div>
                    <button type="button" class="claim-btn shrink-0 rounded-full bg-accent px-4 py-2 text-xs font-bold text-white active:opacity-80" data-conversation-id="<?= (string) $conv['conversation_id'] ?>">Accept</button>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<!-- Active conversations -->
<section id="queue-active-section" class="mt-5">
    <?php render_section_header('Active chats (' . count($active_chats) . ')'); ?>
    <?php if (empty($active_chats)): ?>
        <?php render_empty_state('chat-bubble', 'No active conversations'); ?>
    <?php else: ?>
        <div class="divide-y divide-stone-100 lg:grid lg:grid-cols-2 lg:gap-3 lg:divide-y-0 lg:px-6">
            <?php foreach ($active_chats as $conv): ?>
                <a href="/chat/conversation.php?id=<?= (string) $conv['conversation_id'] ?>" class="flex items-center gap-3 bg-white px-4 py-3 active:bg-stone-50 lg:rounded-2xl lg:border lg:border-stone-100 lg:hover:shadow-md lg:transition-shadow">
                    <?php render_avatar($conv['customer_avatar_url'] ?? null, $conv['customer_name'], 'w-10 h-10', $conv['other_last_active_at'] ?? null); ?>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-bold text-stone-900"><?= htmlspecialchars($conv['customer_name'], ENT_QUOTES, 'UTF-8') ?></p>
                        <p class="text-[11px] text-stone-400">Last activity <?= htmlspecialchars(date('M j, g:i A', strtotime($conv['last_message_at'])), ENT_QUOTES, 'UTF-8') ?></p>
                    </div>
                    <span class="shrink-0 rounded-full bg-green-100 px-2.5 py-1 text-[10px] font-bold uppercase text-green-700">Active</span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<!-- Resolved -->
<?php if (!empty($resolved_chats)): ?>
    <section class="mt-5">
        <?php render_section_header('Resolved (' . count($resolved_chats) . ')'); ?>
        <div class="divide-y divide-stone-100 opacity-70">
            <?php foreach (array_slice($resolved_chats, 0, 5) as $conv): ?>
                <div class="flex items-center gap-3 bg-white px-4 py-2.5">
                    <?php render_avatar($conv['customer_avatar_url'] ?? null, $conv['customer_name'], 'w-8 h-8'); ?>
                    <p class="truncate text-[13px] font-semibold text-stone-600"><?= htmlspecialchars($conv['customer_name'], ENT_QUOTES, 'UTF-8') ?></p>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<script>
document.querySelectorAll('.claim-btn').forEach(function (btn) {
    btn.addEventListener('click', async function () {
        const conversationId = btn.dataset.conversationId;
        const res = await fetch('/queue/claim.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'conversation_id=' + encodeURIComponent(conversationId)
        });
        const data = await res.json();
        if (data.success) {
            window.location.href = '/chat/conversation.php?id=' + conversationId;
        } else {
            window.higoffeToast('Already claimed by another team member.', 'error');
            setTimeout(function () { window.location.reload(); }, 1200);
        }
    });
});
</script>
<script>
function higoffeRunQueueTour() {
    if (!window.HigoffeTour || !window.HigoffeTour.isDone('shell')) return;
    window.HigoffeTour.run('queue', [
        { selector: '#queue-stats', title: "This week's numbers", description: 'Completed orders and revenue over the last 7 days.' },
        { selector: '#queue-order-summary', title: 'Order pipeline', description: 'Tap any status to jump straight to those orders.' },
        { selector: '#queue-waiting-section', title: 'New inquiries', description: 'Customer chats wait here first — oldest on top.' },
        { selector: '.claim-btn', title: 'Accept an inquiry', description: 'Claim it to start replying — only one seller can claim each inquiry.' },
        { selector: '#queue-active-section', title: 'Active chats', description: "Inquiries you've claimed — tap one to keep chatting." }
    ]);
}
document.addEventListener('DOMContentLoaded', higoffeRunQueueTour);
document.addEventListener('turbo:load', higoffeRunQueueTour);
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
