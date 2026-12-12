<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../config/Uploads.php';
require_once __DIR__ . '/../config/PayMongo.php';
require_once __DIR__ . '/../models/Conversation.php';
require_once __DIR__ . '/../models/Message.php';
require_once __DIR__ . '/../models/Order.php';
require_once __DIR__ . '/../models/Cafe.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/components.php';

$conversation_id = trim((string) ($_GET['id'] ?? ''));

$pdo = (new Database())->connect();
$conversationModel = new Conversation($pdo);
$conversation = $conversationModel->getById($conversation_id);

if (!$conversation) {
    header("Location: /index.php");
    exit;
}

$user_id = (string) $_SESSION['user_id'];
$role = $_SESSION['role'];
$is_peer = ($conversation['conversation_type'] ?? 'cafe') === 'peer';

if (!$conversationModel->isParticipant($conversation, $user_id, $role)) {
    header("Location: /index.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'send_message';

    if ($action === 'resolve' && $role === 'seller') {
        $conversationModel->resolve($conversation_id);
        header("Location: /queue/index.php");
        exit;
    }

    $body = (string) trim($_POST['body'] ?? '');
    if ($body !== '') {
        $conversationModel->requeueIfResolved($conversation_id, $user_id, $role);
        $slot = $conversationModel->viewerSlot($conversation, $user_id, $role);
        $messageModel = new Message($pdo);
        $sent_id = $messageModel->create($conversation_id, $user_id, 'text', $body);
        $conversationModel->touchLastMessageAt($conversation_id, $sent_id);
        $conversationModel->clearTyping($conversation_id, $slot);
        $conversationModel->markRead($conversation_id, $slot, $sent_id);
    }
    header("Location: /chat/conversation.php?id={$conversation_id}");
    exit;
}

$messageModel     = new Message($pdo);
$messages         = $messageModel->getAllForConversation($conversation_id);
if (!empty($messages)) {
    $slot = $conversationModel->viewerSlot($conversation, $user_id, $role);
    $conversationModel->markRead($conversation_id, $slot, (string) end($messages)['message_id']);
}
$reactions_by_msg = $messageModel->getReactionsForConversation($conversation_id, $user_id);
$orderModel       = new Order($pdo);
$upload_auth      = Uploads::issueToken($user_id, 'chat');

$userModel = new User($pdo);
$me        = $userModel->getById($user_id);
$my_name   = $me['full_name'] ?? 'You';
$my_avatar = $me['avatar_url'] ?? null;

$other_last_active_at = null;
$other_profile_url = null;
if ($is_peer) {
    $other_uid = ((string) $conversation['customer_user_id'] === $user_id)
        ? (string) $conversation['peer_user_id']
        : (string) $conversation['customer_user_id'];
    $other = $userModel->getById($other_uid);
    $other_name = $other['full_name'] ?? 'Friend';
    $other_avatar = $other['avatar_url'] ?? null;
    $other_last_active_at = $other['last_active_at'] ?? null;
    $other_profile_url = '/profile/view.php?id=' . $other_uid;
    $back = '/chat/inbox.php';
} elseif ($role === 'customer') {
    $cafeModel    = new Cafe($pdo);
    $other        = $cafeModel->getById((string) $conversation['cafe_id']);
    $other_name   = $other['cafe_name'] ?? 'Café';
    $other_avatar = $other['logo_url'] ?? null;
    $other_profile_url = '/cafes/view.php?id=' . (string) $conversation['cafe_id'];
    if (!empty($conversation['assigned_seller_user_id'])) {
        $seller_row = $userModel->getById((string) $conversation['assigned_seller_user_id']);
        $other_last_active_at = $seller_row['last_active_at'] ?? null;
    }
    $back = '/chat/inbox.php';
} else {
    $other        = $userModel->getById((string) $conversation['customer_user_id']);
    $other_name   = $other['full_name'] ?? 'Customer';
    $other_avatar = $other['avatar_url'] ?? null;
    $other_last_active_at = $other['last_active_at'] ?? null;
    $other_profile_url = '/profile/view.php?id=' . (string) $conversation['customer_user_id'];
    $back = '/queue/index.php';
}

$active_order_stub = !$is_peer ? $orderModel->getActiveForConversation($conversation_id) : null;
$latest_order_sig = 'none';
if (!$is_peer) {
    $ls_stmt = $pdo->prepare(
        "SELECT o.order_id, os.status_label, o.payment_status
         FROM orders o JOIN order_statuses os ON o.status_id = os.status_id
         WHERE o.conversation_id = :cid ORDER BY o.created_at DESC LIMIT 1"
    );
    $ls_stmt->execute(['cid' => $conversation_id]);
    if ($ls_row = $ls_stmt->fetch()) {
        $latest_order_sig = $ls_row['order_id'] . ':' . $ls_row['status_label'] . ':' . ($ls_row['payment_status'] ?? 'unpaid');
    }
}
$past_orders_list  = (!$is_peer && $role === 'customer') ? $orderModel->getPastForConversation($conversation_id, $active_order_stub ? (string) $active_order_stub['order_id'] : 0, 1) : [];
$last_past_order   = $past_orders_list[0] ?? null;

$batch_order_ids = [];
if ($active_order_stub && !empty($active_order_stub['order_id'])) {
    $batch_order_ids[] = (string) $active_order_stub['order_id'];
}
foreach ($messages as $msg_row) {
    if (($msg_row['message_type'] ?? '') === 'order_card' && empty($msg_row['is_deleted']) && !empty($msg_row['order_id'])) {
        $batch_order_ids[] = (string) $msg_row['order_id'];
    }
}
$orders_by_id = !empty($batch_order_ids) ? $orderModel->getWithItemsBatch($batch_order_ids) : [];

$quick_replies = [
    "Hi! What can I get started for you today?",
    "That's available — any size or add-ons?",
    "Got it, I'm preparing your order now.",
    "Your order is confirmed! We'll get it ready soon.",
    "Your order is ready for pickup!",
    "Payment confirmed, thank you!",
    "Sorry, that item is currently unavailable. Can I suggest something else?",
    "Could you please send your payment proof?",
];

$no_shell = true;
$hide_bottom_nav = true;
require_once __DIR__ . '/../includes/header.php';
?>

<div class="lg:grid lg:h-[100dvh] lg:grid-cols-[minmax(0,1fr)_310px] xl:grid-cols-[260px_minmax(0,1fr)_320px] lg:gap-0 lg:p-3">
    <!-- Pane 1: Desktop Inbox List (xl+ only so lg stays spacious) -->
    <div class="hidden xl:block xl:overflow-hidden xl:rounded-l-2xl xl:border xl:border-line xl:bg-surface">
        <?php $active_conversation_id = $conversation_id; include __DIR__ . '/_conversation_list.php'; ?>
    </div>

    <!-- Pane 2: Center Chat Stream -->
    <div class="fixed inset-0 z-30 flex flex-col overflow-hidden bg-cream lg:static lg:z-auto lg:h-full lg:w-full lg:rounded-l-2xl lg:border lg:border-line lg:bg-surface xl:rounded-l-none xl:border-l-0">
        <!-- Chat Top Bar -->
        <header class="sticky top-0 z-40 flex items-center gap-2 border-b border-line bg-surface/95 px-2.5 py-2 backdrop-blur">
            <a href="<?= $back ?>" aria-label="Back" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-ink hover:bg-surface2">
                <?php icon('arrow-left', 'w-5 h-5'); ?>
            </a>
            <a href="<?= htmlspecialchars($other_profile_url ?? '#', ENT_QUOTES, 'UTF-8') ?>" class="flex min-w-0 flex-1 items-center gap-2.5">
                <?php render_avatar($other_avatar, $other_name, 'w-8 h-8', $other_last_active_at); ?>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-bold text-ink"><?= htmlspecialchars($other_name, ENT_QUOTES, 'UTF-8') ?></p>
                    <p class="text-[10px] text-muted">
                        <?php if ($is_peer): ?>
                            Direct message
                        <?php elseif ($role === 'seller'): ?>
                            <?= htmlspecialchars(ucfirst($conversation['status']), ENT_QUOTES, 'UTF-8') ?>
                        <?php else: ?>
                            <?= ($other_last_active_at && strtotime($other_last_active_at) > time() - 300) ? 'Active now' : 'Café chat' ?>
                        <?php endif; ?>
                    </p>
                </div>
            </a>

            <?php if (!$is_peer && $role === 'customer'): ?>
                <button type="button" class="open-menu-sheet-btn shrink-0 rounded-full bg-accent px-3 py-1.5 text-[11px] font-bold text-white hover:opacity-95">
                    + Order
                </button>
            <?php elseif (!$is_peer && $role === 'seller' && $conversation['status'] === 'active'): ?>
                <form method="post" data-confirm="Mark this inquiry resolved? Your message history stays intact." class="shrink-0">
                    <input type="hidden" name="action" value="resolve">
                    <button type="submit" class="rounded-full border border-line bg-surface2 px-3 py-1 text-[11px] font-bold text-muted hover:text-ink">Resolve</button>
                </form>
            <?php endif; ?>

            <!-- Mobile button to slide up Order / Cash Register / Peer Profile panel -->
            <button type="button" id="open-mobile-order-sheet" aria-label="<?= $is_peer ? 'Profile details' : 'Order details' ?>"
                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-muted hover:bg-surface2 hover:text-ink lg:hidden">
                <?php icon($is_peer ? 'user' : 'receipt', 'w-5 h-5'); ?>
            </button>
        </header>

        <!-- Mobile Pinned Live Order Bar -->
        <?php if (!$is_peer): ?>
            <button type="button" id="mobile-live-order-bar"
                    class="<?= $active_order_stub ? 'flex' : 'hidden' ?> w-full items-center justify-between gap-2 border-b border-line bg-surface2/90 px-3.5 py-2 text-left text-xs lg:hidden">
                <span class="flex min-w-0 items-center gap-2 font-bold text-ink">
                    <?php icon('receipt', 'w-4 h-4 shrink-0 text-accent'); ?>
                    <span id="mobile-live-order-text" class="truncate">
                        <?php if ($active_order_stub): ?>
                            Order #<?= (string) $active_order_stub['order_id'] ?> &middot; <?= htmlspecialchars($active_order_stub['status_label'], ENT_QUOTES, 'UTF-8') ?> &middot; &#8369;<?= number_format((float) $active_order_stub['total_amount'], 2) ?>
                        <?php endif; ?>
                    </span>
                </span>
                <span class="shrink-0 text-[11px] font-bold text-accent">Track &rsaquo;</span>
            </button>
        <?php endif; ?>

        <!-- Messages -->
        <div id="message-list" class="flex-1 overflow-y-auto overscroll-contain px-3 py-3"
             data-conversation-id="<?= htmlspecialchars($conversation_id, ENT_QUOTES, 'UTF-8') ?>"
             data-after-id="<?= !empty($messages) ? htmlspecialchars((string) end($messages)['message_id'], ENT_QUOTES, 'UTF-8') : '' ?>">
            <?php if (empty($messages)): ?>
                <div id="chat-empty-state" class="flex h-full flex-col items-center justify-center py-10 text-center">
                    <p class="text-sm font-bold text-ink">No messages yet</p>
                    <p class="mt-1 text-xs text-muted"><?= $is_peer ? 'Say hello to start chatting.' : 'Say hello or tap Menu to start an order.' ?></p>
                </div>
            <?php endif; ?>
            <?php
            $prev_sender_id = null;
            foreach ($messages as $m) {
                include __DIR__ . '/_message_bubble.php';
            }
            ?>
        </div>

        <!-- New messages floating pill -->
        <button type="button" id="new-messages-pill"
                class="hidden absolute bottom-28 left-1/2 -translate-x-1/2 z-30 rounded-full bg-coffee px-3.5 py-1.5 text-xs font-bold text-white shadow-lg">
            New messages &darr;
        </button>

        <!-- Seller Quick Replies OR Customer Context Chips -->
        <?php if ($role === 'seller'): ?>
            <div class="no-scrollbar flex gap-2 overflow-x-auto border-t border-line bg-surface2/40 px-3 py-2">
                <?php foreach ($quick_replies as $qr): ?>
                    <button type="button" class="quick-reply shrink-0 rounded-full border border-line bg-surface px-3 py-1 text-[11px] font-semibold text-ink hover:border-accent"
                            data-text="<?= htmlspecialchars($qr, ENT_QUOTES, 'UTF-8') ?>">
                        <?= htmlspecialchars($qr, ENT_QUOTES, 'UTF-8') ?>
                    </button>
                <?php endforeach; ?>
            </div>
        <?php elseif (!$is_peer): ?>
            <div class="no-scrollbar flex items-center gap-1.5 overflow-x-auto border-t border-line bg-surface2/40 px-3 py-1.5">
                <button type="button" class="ctx-chip shrink-0 rounded-full border border-line bg-surface px-2.5 py-1 text-[11px] font-semibold text-muted hover:border-accent hover:text-ink" data-msg="Pickup po!">Pickup</button>
                <button type="button" class="ctx-chip shrink-0 rounded-full border border-line bg-surface px-2.5 py-1 text-[11px] font-semibold text-muted hover:border-accent hover:text-ink" data-msg="Delivery po, please.">Delivery</button>
                <?php if ($last_past_order): ?>
                    <a href="/orders/reorder.php?order_id=<?= (string) $last_past_order['order_id'] ?>" class="shrink-0 rounded-full border border-line bg-surface px-2.5 py-1 text-[11px] font-semibold text-accent hover:border-accent">
                        &#x21bb; Same as last (#<?= (string) $last_past_order['order_id'] ?>)
                    </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- Typing indicator -->
        <p id="typing-indicator" class="hidden items-center gap-1 bg-surface px-4 pb-1 text-[11px] italic text-muted">
            <span class="flex gap-0.5">
                <span class="h-1 w-1 animate-bounce rounded-full bg-muted" style="animation-delay:0ms"></span>
                <span class="h-1 w-1 animate-bounce rounded-full bg-muted" style="animation-delay:150ms"></span>
                <span class="h-1 w-1 animate-bounce rounded-full bg-muted" style="animation-delay:300ms"></span>
            </span>
            <span><?= htmlspecialchars($other_name, ENT_QUOTES, 'UTF-8') ?> is typing...</span>
        </p>

        <!-- Reply context bar -->
        <div id="reply-preview-bar" class="hidden items-center justify-between gap-2 border-t border-line bg-surface2 px-3 py-2">
            <div class="min-w-0 border-l-2 border-accent pl-2.5">
                <p class="text-[11px] font-bold text-ink">Replying to <span id="reply-preview-sender"></span></p>
                <p id="reply-preview-text" class="truncate text-xs text-muted"></p>
            </div>
            <button type="button" id="cancel-reply-btn" class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-sm font-bold text-muted hover:bg-surface">&times;</button>
        </div>

        <!-- Image preview bar -->
        <div id="image-preview-bar" class="hidden items-center justify-between gap-3 border-t border-line bg-surface2 px-3 py-2">
            <div class="flex min-w-0 items-center gap-2.5">
                <img id="image-preview-thumb" src="" alt="Preview" class="h-12 w-12 shrink-0 rounded-xl border border-line bg-surface object-cover">
                <div class="min-w-0">
                    <p id="image-preview-name" class="truncate text-xs font-bold text-ink"></p>
                    <p class="text-[10px] text-muted">Add an optional caption below, then press Send</p>
                </div>
            </div>
            <button type="button" id="cancel-image-btn" class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-sm font-bold text-muted hover:bg-surface">&times;</button>
        </div>

        <!-- Composer -->
        <form id="send-form" class="flex items-end gap-2 border-t border-line bg-surface px-3 py-2.5">
            <?php if (!$is_peer && $role === 'customer'): ?>
                <button type="button" class="open-menu-sheet-btn mb-1.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-surface2 text-ink hover:bg-accent hover:text-white" title="Open café menu" aria-label="Open menu">
                    <?php icon('queue-list', 'w-4 h-4'); ?>
                </button>
            <?php endif; ?>
            <label class="mb-2 shrink-0 cursor-pointer text-muted hover:text-accent" title="Send a photo">
                <?php icon('camera', 'w-5 h-5'); ?>
                <input type="file" id="chat-image-input" accept="image/jpeg,image/png,image/webp,image/gif" class="hidden">
            </label>
            <textarea id="body-input" rows="1" placeholder="Type a message…"
                      class="max-h-28 min-h-[40px] flex-1 resize-none rounded-2xl border border-line bg-surface2 px-4 py-2 text-sm text-ink placeholder:text-muted focus:border-accent focus:outline-none"></textarea>
            <button type="submit" id="send-btn" disabled aria-label="Send"
                    class="mb-0.5 flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-accent text-white transition hover:opacity-90 disabled:opacity-40">
                <?php icon('paper-airplane', 'w-4 h-4'); ?>
            </button>
        </form>
        <p id="chat-status" class="bg-surface px-4 pb-1 text-[11px] text-muted empty:hidden"></p>
    </div>

    <!-- Pane 3: Desktop Order Panel (Customer) or Cash Register (Seller) -->
    <aside id="desktop-order-panel" class="hidden lg:block lg:overflow-y-auto lg:rounded-r-2xl lg:border lg:border-l-0 lg:border-line lg:bg-surface">
        <?php
        if ($role === 'seller' && !$is_peer) {
            include __DIR__ . '/_seller_panel.php';
        } else {
            include __DIR__ . '/_order_panel.php';
        }
        ?>
    </aside>
</div>

<!-- Order Panel / Cash Register Modal Slider (mobile bottom sheet + desktop right slider) -->
<div id="mobile-order-sheet" class="fixed inset-0 z-[75] hidden bg-black/50 opacity-0 backdrop-blur-sm transition-opacity duration-200">
    <div id="mobile-order-sheet-panel" class="absolute inset-x-0 bottom-0 flex max-h-[82dvh] translate-y-full flex-col rounded-t-3xl border-t border-line bg-surface text-ink shadow-2xl transition-transform duration-200 ease-out lg:inset-y-0 lg:left-auto lg:right-0 lg:max-h-none lg:w-[400px] lg:translate-y-0 lg:translate-x-full lg:rounded-none lg:rounded-l-3xl lg:border-l lg:border-t-0">
        <div class="flex items-center justify-between border-b border-line px-4 py-3">
            <span class="text-sm font-extrabold"><?= ($role === 'seller' && !$is_peer) ? 'Cash Register' : ($is_peer ? 'Chat Info' : 'Order & Café Info') ?></span>
            <button type="button" id="close-mobile-order-sheet" class="flex h-8 w-8 items-center justify-center rounded-full text-muted hover:bg-surface2">&times;</button>
        </div>
        <div id="mobile-order-sheet-body" class="flex-1 overflow-y-auto">
            <?php
            if ($role === 'seller' && !$is_peer) {
                include __DIR__ . '/_seller_panel.php';
            } else {
                include __DIR__ . '/_order_panel.php';
            }
            ?>
        </div>
    </div>
</div>

<!-- Inline Pay Modal (PayMongo QR + Poll + Proof fallback) -->
<div id="pay-modal-overlay" class="fixed inset-0 z-[85] hidden items-center justify-center bg-black/60 p-4 backdrop-blur-sm">
    <div class="w-full max-w-sm rounded-3xl border border-line bg-surface p-5 text-ink shadow-2xl">
        <div class="flex items-center justify-between">
            <h3 class="text-base font-extrabold">Pay Order #<span id="pay-modal-oid"></span></h3>
            <button type="button" id="close-pay-modal" class="flex h-8 w-8 items-center justify-center rounded-full text-muted hover:bg-surface2">&times;</button>
        </div>
        <p class="mt-0.5 text-xs text-muted">Amount due: <strong class="text-ink">&#8369;<span id="pay-modal-amt"></span></strong></p>

        <div id="pay-modal-qr-area" class="mt-4 flex flex-col items-center justify-center rounded-2xl border border-line bg-surface2/60 p-4 text-center">
            <p class="text-xs text-muted">Generating QR Ph code…</p>
        </div>

        <div id="pay-modal-actions" class="mt-3 space-y-2">
            <?php if (PayMongo::isTestMode()): ?>
                <button type="button" id="pay-modal-sim-btn" class="hidden w-full rounded-xl bg-green-600 py-2.5 text-xs font-extrabold text-white hover:bg-green-700">
                    Test Mode: Simulate QR Payment
                </button>
            <?php endif; ?>
            <a id="pay-modal-proof-link" href="#" class="block w-full rounded-xl border border-line bg-surface2 py-2 text-center text-xs font-bold text-ink hover:border-accent">
                Upload payment screenshot instead &rarr;
            </a>
        </div>
    </div>
</div>

<?php if (!$is_peer && $role === 'customer'): ?>
    <?php include __DIR__ . '/_menu_sheet.php'; ?>
<?php endif; ?>

<!-- Reaction Picker -->
<div id="reaction-picker" class="fixed z-[70] hidden items-center gap-1 rounded-full border border-line bg-surface px-2 py-1 shadow-xl">
    <button type="button" class="rx-pick rounded-full p-1 text-base hover:bg-surface2" data-rx="like">👍</button>
    <button type="button" class="rx-pick rounded-full p-1 text-base hover:bg-surface2" data-rx="love">❤️</button>
    <button type="button" class="rx-pick rounded-full p-1 text-base hover:bg-surface2" data-rx="laugh">😂</button>
    <button type="button" class="rx-pick rounded-full p-1 text-base hover:bg-surface2" data-rx="wow">😮</button>
    <button type="button" class="rx-pick rounded-full p-1 text-base hover:bg-surface2" data-rx="sad">😢</button>
    <button type="button" class="rx-pick rounded-full p-1 text-base hover:bg-surface2" data-rx="thanks">🙏</button>
</div>

<script>
(function () {
    const list           = document.getElementById('message-list');
    const conversationId = list.dataset.conversationId;
    let afterId          = list.dataset.afterId || '';
    const myUserId       = <?= json_encode((string) $user_id) ?>;
    const myName         = <?= json_encode($my_name) ?>;
    const myAvatar       = <?= json_encode($my_avatar) ?>;
    const otherName      = <?= json_encode($other_name) ?>;
    const otherAvatar    = <?= json_encode($other_avatar) ?>;
    const status         = document.getElementById('chat-status');
    const bodyInput      = document.getElementById('body-input');
    const sendBtn        = document.getElementById('send-btn');
    const newMsgPill     = document.getElementById('new-messages-pill');
    const desktopPanel   = document.getElementById('desktop-order-panel');
    const mobileSheet    = document.getElementById('mobile-order-sheet');
    const mobileSheetBody = document.getElementById('mobile-order-sheet-body');
    const mobileBar      = document.getElementById('mobile-live-order-bar');
    const mobileBarText  = document.getElementById('mobile-live-order-text');

    const EMOJI_MAP = { like: '👍', love: '❤️', laugh: '😂', wow: '😮', sad: '😢', thanks: '🙏' };
    let lastOrderSig = <?= json_encode($latest_order_sig) ?>;

    const uploadAuth = {
        workerUrl: <?= json_encode($upload_auth['worker_url']) ?>,
        token:     <?= json_encode($upload_auth['token']) ?>,
        expiry:    <?= (int) $upload_auth['expiry'] ?>,
        userId:    <?= json_encode((string) $upload_auth['user_id']) ?>,
        scope:     <?= json_encode($upload_auth['scope']) ?>,
    };

    const typingIndicator = document.getElementById('typing-indicator');
    const replyBar        = document.getElementById('reply-preview-bar');
    const replySenderEl   = document.getElementById('reply-preview-sender');
    const replyTextEl     = document.getElementById('reply-preview-text');
    const imgBar          = document.getElementById('image-preview-bar');
    const imgThumb        = document.getElementById('image-preview-thumb');
    const imgNameEl       = document.getElementById('image-preview-name');
    const imageInput      = document.getElementById('chat-image-input');
    const rxPicker        = document.getElementById('reaction-picker');

    let replyToId   = null;
    let pendingFile = null;
    let pendingUrl  = null;
    let rxTargetId  = null;

    function esc(s) {
        const d = document.createElement('div');
        d.textContent = s == null ? '' : String(s);
        return d.innerHTML;
    }

    function linkify(s) {
        const safe = esc(s);
        return safe.replace(/(https?:\/\/[^\s<>"']+?)([.,!?;:)\]]*(?:\s|$))/gi, function (_, url, trail) {
            return '<a href="' + url + '" target="_blank" rel="noopener noreferrer" class="underline break-all hover:opacity-80">' + url + '</a>' + trail;
        });
    }

    function updateSendBtnState() {
        const hasText = bodyInput.value.trim() !== '';
        sendBtn.disabled = !hasText && !pendingFile;
    }

    function isNearBottom() {
        return list.scrollHeight - list.scrollTop - list.clientHeight < 120;
    }

    function avatarHtml(avatar, name) {
        if (avatar) {
            return `<img src="${esc(avatar)}" alt="${esc(name)}" class="h-7 w-7 rounded-full object-cover border border-line">`;
        }
        const initial = esc((name || 'U').charAt(0).toUpperCase());
        return `<span class="flex h-7 w-7 items-center justify-center rounded-full bg-coffee text-[11px] font-bold text-white">${initial}</span>`;
    }

    function formatTime(iso) {
        if (!iso) return '';
        let s = String(iso).trim().replace(' ', 'T');
        if (!/[zZ]|[+-]\d{2}(:?\d{2})?$/.test(s)) s += 'Z';
        else s = s.replace(/([+-]\d{2})$/, '$1:00');
        const d = new Date(s);
        if (Number.isNaN(d.getTime())) return '';
        return d.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
    }

    function renderBubble(m) {
        if (m.message_type === 'system') {
            const div = document.createElement('div');
            div.dataset.messageId = m.message_id;
            const text = m.body || '';
            if (/^New inquiry/i.test(text)) {
                div.className = 'my-4 flex items-center gap-3';
                div.innerHTML = `<div class="h-px flex-1 bg-line"></div><span class="rounded-full border border-line bg-surface px-3 py-0.5 text-[10px] font-bold uppercase tracking-wider text-muted">${esc(text)}</span><div class="h-px flex-1 bg-line"></div>`;
            } else {
                div.className = 'my-2 flex justify-center';
                div.innerHTML = `<span class="rounded-full bg-surface2 px-3 py-1 text-[11px] font-semibold text-muted">${esc(text)}</span>`;
            }
            return div;
        }

        const emptyState = document.getElementById('chat-empty-state');
        if (emptyState) emptyState.remove();

        const isMine    = String(m.sender_user_id) === String(myUserId);
        const isDeleted = !!m.is_deleted;
        const rows = list.querySelectorAll('.msg-row');
        const prevRow = rows.length ? rows[rows.length - 1] : null;
        const showAvatar = !prevRow || prevRow.dataset.senderId !== String(m.sender_user_id);

        const sAvatar = isMine ? myAvatar : otherAvatar;
        const sName   = isMine ? myName : otherName;

        const wrap = document.createElement('div');
        wrap.id = 'msg-' + m.message_id;
        wrap.className = `msg-row group flex flex-col ${isMine ? 'items-end' : 'items-start'} ${showAvatar ? 'mt-2.5' : 'mt-0.5'}`;
        wrap.dataset.messageId  = m.message_id;
        wrap.dataset.senderId   = m.sender_user_id;
        wrap.dataset.senderName = sName;
        wrap.dataset.msgType    = m.message_type || 'text';
        wrap.dataset.msgBody    = m.body || '';
        wrap.dataset.msgImage   = m.image_url || '';
        wrap.dataset.deleted    = isDeleted ? '1' : '0';
        wrap.dataset.mine       = isMine ? '1' : '0';

        if (!isDeleted && m.message_type === 'order_card' && m.order_html) {
            wrap.innerHTML = `<div class="flex max-w-full items-end gap-2 ${isMine ? 'flex-row-reverse' : 'flex-row'}">
                ${showAvatar ? `<div class="shrink-0">${avatarHtml(sAvatar, sName)}</div>` : '<div class="w-7 shrink-0"></div>'}
                <div class="flex items-center gap-1.5 ${isMine ? 'flex-row-reverse' : 'flex-row'}">${m.order_html}</div>
            </div>
            <div class="msg-reactions-row mt-0.5 flex flex-wrap gap-1 ${isMine ? 'mr-9 justify-end' : 'ml-9 justify-start'} hidden" data-reactions-for="${m.message_id}"></div>`;
            return wrap;
        }

        let replyHtml = '';
        if (!isDeleted && m.reply_to_message_id) {
            const rSender = String(m.reply_sender_id) === String(myUserId) ? myName : otherName;
            const rText = m.reply_is_deleted ? 'Deleted message' : (m.reply_type === 'image' ? (m.reply_body || 'Photo') : (m.reply_body || 'Message'));
            const rThumb = (!m.reply_is_deleted && m.reply_type === 'image' && m.reply_image_url)
                ? `<img src="${esc(m.reply_image_url)}" alt="" class="h-7 w-7 shrink-0 rounded object-cover">` : '';
            replyHtml = `<button type="button" class="reply-jump-btn mb-1.5 flex w-full items-center gap-2 rounded-xl px-2.5 py-1.5 text-left text-[11px] ${isMine ? 'bg-black/20 text-white/90' : 'bg-surface2 text-muted border-l-2 border-accent'}" data-target-id="${m.reply_to_message_id}">
                ${rThumb}<span class="min-w-0 flex-1"><span class="block font-bold truncate">${esc(rSender)}</span><span class="block truncate opacity-80">${esc(rText)}</span></span>
            </button>`;
        }

        let contentHtml = '';
        if (isDeleted) {
            contentHtml = '<span class="text-xs">Message deleted</span>';
        } else if (m.message_type === 'image' && m.image_url) {
            contentHtml = `<img src="${esc(m.image_url)}" loading="lazy" decoding="async" class="lightbox-img cursor-pointer rounded-xl max-w-full max-h-64 object-cover">` +
                (m.body ? `<p class="mt-1.5 whitespace-pre-wrap break-words">${linkify(m.body)}</p>` : '');
        } else {
            contentHtml = `<p class="whitespace-pre-wrap break-words">${linkify(m.body || '')}</p>`;
        }

        const timeLabel = formatTime(m.created_at);
        const timeHtml = (!isDeleted && timeLabel) ? `<span class="mt-1 block text-[9px] opacity-60 ${isMine ? 'text-right' : 'text-left'}">${esc(timeLabel)}</span>` : '';

        const actionsHtml = isDeleted ? '' : `<div class="msg-actions flex items-center gap-0.5 opacity-60 sm:opacity-0 sm:group-hover:opacity-100 focus-within:opacity-100 transition">
            <button type="button" class="msg-react-trigger rounded-full p-1 text-muted hover:bg-surface2 hover:text-ink" title="React" data-message-id="${m.message_id}"><svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M15.182 15.182a4.5 4.5 0 0 1-6.364 0M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0ZM9.75 9.75c0 .414-.168.75-.375.75S9 10.164 9 9.75 9.168 9 9.375 9s.375.336.375.75Zm-.375 0h.008v.015h-.008V9.75Zm5.625 0c0 .414-.168.75-.375.75s-.375-.336-.375-.75.168-.75.375-.75.375.336.375.75Zm-.375 0h.008v.015h-.008V9.75Z"/></svg></button>
            <button type="button" class="msg-reply-btn rounded-full p-1 text-muted hover:bg-surface2 hover:text-ink" title="Reply" data-message-id="${m.message_id}"><svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 15 3 9m0 0 6-6M3 9h12a6 6 0 0 1 0 12h-3"/></svg></button>
            ${m.body ? `<button type="button" class="msg-copy-btn hidden sm:inline-flex rounded-full p-1 text-muted hover:bg-surface2 hover:text-ink" title="Copy" data-message-id="${m.message_id}"><svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M15.666 3.888A2.25 2.25 0 0 0 13.5 2.25h-3c-1.03 0-1.9.693-2.166 1.638m7.332 0c.055.194.084.4.084.612v0a.75.75 0 0 1-.75.75H9a.75.75 0 0 1-.75-.75v0c0-.212.03-.418.084-.612m7.332 0c.646.049 1.288.11 1.927.184 1.1.128 1.907 1.077 1.907 2.185V19.5a2.25 2.25 0 0 1-2.25 2.25H6.75A2.25 2.25 0 0 1 4.5 19.5V6.257c0-1.108.806-2.057 1.907-2.185a48.208 48.208 0 0 1 1.927-.184"/></svg></button>` : ''}
            ${(isMine && m.message_type !== 'order_card') ? `<button type="button" class="msg-delete-btn rounded-full p-1 text-muted hover:bg-red-500/10 hover:text-red-500" title="Delete" data-message-id="${m.message_id}"><svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0"/></svg></button>` : ''}
        </div>`;

        wrap.innerHTML = `<div class="flex max-w-full items-end gap-2 ${isMine ? 'flex-row-reverse' : 'flex-row'}">
            ${showAvatar ? `<div class="shrink-0">${avatarHtml(sAvatar, sName)}</div>` : '<div class="w-7 shrink-0"></div>'}
            <div class="flex items-center gap-1.5 ${isMine ? 'flex-row-reverse' : 'flex-row'}">
                <div class="msg-bubble max-w-[75vw] sm:max-w-[420px] rounded-2xl px-3.5 py-2 text-sm ${isDeleted ? 'border border-line bg-surface2 text-muted italic' : (isMine ? 'rounded-br-md bg-coffee text-white' : 'rounded-bl-md border border-line bg-surface text-ink')}">
                    ${replyHtml}${contentHtml}${timeHtml}
                </div>
                ${actionsHtml}
            </div>
        </div>
        <div class="msg-reactions-row mt-0.5 flex flex-wrap gap-1 ${isMine ? 'mr-9 justify-end' : 'ml-9 justify-start'} hidden" data-reactions-for="${m.message_id}"></div>`;
        return wrap;
    }

    function renderReactionsRow(messageId, listRx) {
        const row = list.querySelector(`.msg-reactions-row[data-reactions-for="${messageId}"]`);
        if (!row) return;
        if (!listRx || !listRx.length) { row.innerHTML = ''; row.classList.add('hidden'); return; }
        row.classList.remove('hidden');
        row.innerHTML = listRx.map(rx =>
            `<button type="button" class="reaction-chip inline-flex items-center gap-1 rounded-full border px-1.5 py-0.5 text-[11px] font-semibold transition ${rx.by_me ? 'border-accent bg-accent/15 text-accent' : 'border-line bg-surface text-muted'}" data-message-id="${messageId}" data-reaction="${esc(rx.type)}">
                <span>${EMOJI_MAP[rx.type] || '👍'}</span><span>${rx.count}</span>
            </button>`
        ).join('');
    }

    function syncAllReactions(reactionsMap) {
        list.querySelectorAll('.msg-reactions-row').forEach(row => {
            const mid = row.dataset.reactionsFor;
            renderReactionsRow(mid, (reactionsMap && reactionsMap[mid]) ? reactionsMap[mid] : []);
        });
    }

    function syncDeletedMessages(deletedIds) {
        if (!Array.isArray(deletedIds)) return;
        deletedIds.forEach(id => {
            const row = list.querySelector(`.msg-row[data-message-id="${id}"]`);
            if (!row || row.dataset.deleted === '1') return;
            row.dataset.deleted = '1';
            const bubble = row.querySelector('.msg-bubble');
            if (bubble) {
                bubble.className = 'msg-bubble max-w-[75vw] sm:max-w-[420px] rounded-2xl px-3.5 py-2 text-sm border border-line bg-surface2 text-muted italic';
                bubble.innerHTML = '<span class="text-xs">Message deleted</span>';
            }
            const actions = row.querySelector('.msg-actions');
            if (actions) actions.remove();
        });
    }

    function updateReadReceipt(otherReadId) {
        list.querySelectorAll('.seen-label').forEach(el => el.remove());
        if (!otherReadId) return;
        const mine = Array.from(list.querySelectorAll('[data-mine="1"]'));
        const idx = mine.findIndex(el => String(el.dataset.messageId) === String(otherReadId));
        const last = idx >= 0 ? mine[idx] : null;
        if (!last) return;
        const seen = document.createElement('span');
        seen.className = 'seen-label mt-0.5 mr-9 text-[10px] text-muted';
        seen.textContent = 'Seen';
        last.appendChild(seen);
    }

    async function refreshOrderPanels() {
        try {
            const res = await fetch('/chat/order_panel_fragment.php?id=' + conversationId, { cache: 'no-store' });
            if (!res.ok) return;
            const html = await res.text();
            if (desktopPanel) desktopPanel.innerHTML = html;
            if (mobileSheetBody) mobileSheetBody.innerHTML = html;
        } catch (e) {}
    }

    let pollInFlight = false;
    async function poll() {
        if (!document.body.contains(list)) { clearInterval(pollTimer); return; }
        if (document.hidden || pollInFlight) return;
        pollInFlight = true;
        try {
            const wasNearBottom = isNearBottom();
            const res = await fetch('/chat/poll_messages.php?conversation_id=' + conversationId + '&after_id=' + afterId + '&my_read_id=' + afterId + '&order_sig=' + encodeURIComponent(lastOrderSig), { cache: 'no-store' });
            const data = await res.json();
            const rows = data.messages || [];
            let appended = 0;
            rows.forEach(m => {
                if (m.message_id && list.querySelector('[data-message-id="' + m.message_id + '"]')) {
                    afterId = String(m.message_id);
                    return;
                }
                list.appendChild(renderBubble(m));
                if (m.message_id) afterId = String(m.message_id);
                appended++;
            });
            syncAllReactions(data.reactions || {});
            syncDeletedMessages(data.deleted_ids || []);
            if (appended > 0) {
                if (wasNearBottom) {
                    list.scrollTop = list.scrollHeight;
                    newMsgPill.classList.add('hidden');
                } else {
                    newMsgPill.classList.remove('hidden');
                }
            }
            if (data.order_sig !== undefined && data.order_sig !== lastOrderSig) {
                lastOrderSig = data.order_sig;
                refreshOrderPanels();
                if (data.updated_order_id && data.updated_order_html) {
                    list.querySelectorAll('[data-receipt-order-id="' + data.updated_order_id + '"]').forEach(el => {
                        el.outerHTML = data.updated_order_html;
                    });
                }
            }
            if (mobileBar && mobileBarText && data.active_order_sig !== undefined) {
                if (data.active_order_sig === 'none' || !data.active_order_sig) {
                    mobileBar.classList.add('hidden');
                    mobileBar.classList.remove('flex');
                } else {
                    const parts = data.active_order_sig.split(':');
                    mobileBarText.textContent = `Order #${parts[0]} · ${parts[1]}`;
                    mobileBar.classList.remove('hidden');
                    mobileBar.classList.add('flex');
                }
            }
            typingIndicator.classList.toggle('hidden', !data.other_typing);
            typingIndicator.classList.toggle('flex', !!data.other_typing);
            updateReadReceipt(data.other_read_id || 0);
        } finally {
            pollInFlight = false;
        }
    }

    window.addEventListener('higoffe:order-placed', () => {
        poll();
        refreshOrderPanels();
    });

    // Zero-reload AJAX submit for seller status & payment confirmation buttons
    document.addEventListener('submit', async function (e) {
        const form = e.target.closest('.seller-ajax-form');
        if (!form) return;
        e.preventDefault();
        const confirmMsg = form.dataset.confirmAjax;
        if (confirmMsg && !window.confirm(confirmMsg)) return;

        const btn = form.querySelector('button[type="submit"]');
        const prevText = btn ? btn.textContent : '';
        if (btn) { btn.disabled = true; btn.textContent = 'Updating…'; }
        try {
            const res = await fetch(form.action, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: new FormData(form)
            });
            const data = await res.json();
            if (!res.ok || !data.ok) throw new Error('Update failed');
            await poll();
            await refreshOrderPanels();
            window.higoffeToast && window.higoffeToast('Order updated', 'success');
        } catch (err) {
            window.higoffeToast && window.higoffeToast('Could not update order.', 'error');
            if (btn) { btn.disabled = false; btn.textContent = prevText; }
        }
    });

    newMsgPill.addEventListener('click', () => { list.scrollTop = list.scrollHeight; newMsgPill.classList.add('hidden'); });
    list.addEventListener('scroll', () => { if (isNearBottom()) newMsgPill.classList.add('hidden'); });

    // Order / Cash Register Modal Slider
    const mobileSheetPanel = document.getElementById('mobile-order-sheet-panel');
    function openOrderSheet() {
        if (!mobileSheet) return;
        mobileSheet.classList.remove('hidden');
        requestAnimationFrame(() => {
            mobileSheet.classList.remove('opacity-0');
            if (mobileSheetPanel) {
                mobileSheetPanel.classList.remove('translate-y-full', 'lg:translate-x-full');
            }
        });
    }
    function closeOrderSheet() {
        if (!mobileSheet) return;
        mobileSheet.classList.add('opacity-0');
        if (mobileSheetPanel) {
            mobileSheetPanel.classList.add('translate-y-full', 'lg:translate-x-full');
        }
        setTimeout(() => mobileSheet.classList.add('hidden'), 200);
    }
    document.getElementById('open-mobile-order-sheet')?.addEventListener('click', openOrderSheet);
    mobileBar?.addEventListener('click', openOrderSheet);
    document.getElementById('close-mobile-order-sheet')?.addEventListener('click', closeOrderSheet);
    mobileSheet?.addEventListener('click', e => { if (e.target === mobileSheet) closeOrderSheet(); });
    list.addEventListener('click', e => {
        if (e.target.closest('.manage-order-btn')) {
            refreshOrderPanels();
            openOrderSheet();
        }
    });

    // Inline Pay Modal (PayMongo QR + Poll + Test Simulate)
    const payOverlay = document.getElementById('pay-modal-overlay');
    const payOidEl   = document.getElementById('pay-modal-oid');
    const payAmtEl   = document.getElementById('pay-modal-amt');
    const payQrArea  = document.getElementById('pay-modal-qr-area');
    const payProofLk = document.getElementById('pay-modal-proof-link');
    const paySimBtn  = document.getElementById('pay-modal-sim-btn');
    let payPollTimer = null;
    let activePayOid = 0;

    function closePayModal() {
        if (payPollTimer) { clearInterval(payPollTimer); payPollTimer = null; }
        payOverlay?.classList.add('hidden');
        payOverlay?.classList.remove('flex');
        activePayOid = 0;
    }

    async function openPayModal(orderId, amount) {
        activePayOid = orderId;
        payOidEl.textContent = orderId;
        payAmtEl.textContent = amount;
        payProofLk.href = '/orders/view.php?id=' + orderId;
        payQrArea.innerHTML = '<p class="text-xs text-muted">Generating QR Ph code…</p>';
        if (paySimBtn) paySimBtn.classList.add('hidden');
        payOverlay.classList.remove('hidden');
        payOverlay.classList.add('flex');

        try {
            const fd = new URLSearchParams({ order_id: orderId });
            const res = await fetch('/orders/paymongo_qr.php', { method: 'POST', body: fd });
            const data = await res.json();
            if (!res.ok || !data.ok || !data.qr_image) {
                payQrArea.innerHTML = '<p class="text-xs text-muted">QR Ph unavailable — use "Upload payment screenshot" below.</p>';
                return;
            }
            payQrArea.innerHTML = `<img src="${esc(data.qr_image)}" alt="QR Ph" class="h-52 w-52 rounded-2xl bg-white p-2 object-contain"><p class="mt-2 text-[11px] text-muted">Scan with GCash, Maya, or your banking app</p>`;
            if (paySimBtn) paySimBtn.classList.remove('hidden');

            payPollTimer = setInterval(async () => {
                if (!activePayOid) return;
                const pr = await fetch('/orders/paymongo_poll.php?id=' + activePayOid, { cache: 'no-store' });
                const pd = await pr.json();
                if (pd.paid) {
                    closePayModal();
                    window.higoffeToast && window.higoffeToast('Payment confirmed!', 'success');
                    poll();
                    refreshOrderPanels();
                }
            }, 3000);
        } catch (err) {
            payQrArea.innerHTML = '<p class="text-xs text-red-500">Could not load QR. Try uploading proof below.</p>';
        }
    }

    document.addEventListener('click', e => {
        const payBtn = e.target.closest('.pay-order-btn');
        if (payBtn) {
            openPayModal(payBtn.dataset.orderId, payBtn.dataset.amount || '0.00');
            return;
        }
        if (e.target.closest('#close-pay-modal') || e.target === payOverlay) {
            closePayModal();
        }
    });

    paySimBtn?.addEventListener('click', async () => {
        if (!activePayOid) return;
        paySimBtn.disabled = true;
        paySimBtn.textContent = 'Simulating…';
        try {
            const res = await fetch('/orders/paymongo_test_simulate.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'order_id=' + encodeURIComponent(activePayOid)
            });
            const data = await res.json();
            if (data.paid) {
                closePayModal();
                window.higoffeToast && window.higoffeToast('Bayad na! Payment verified.', 'success');
                poll();
                refreshOrderPanels();
            }
        } finally {
            paySimBtn.disabled = false;
            paySimBtn.textContent = 'Test Mode: Simulate QR Payment';
        }
    });

    // Reply mode
    function setReplyMode(row) {
        replyToId = row.dataset.messageId;
        replySenderEl.textContent = row.dataset.senderName || 'User';
        replyTextEl.textContent = row.dataset.msgType === 'image' ? (row.dataset.msgBody || 'Photo') : (row.dataset.msgBody || 'Message');
        replyBar.classList.remove('hidden');
        replyBar.classList.add('flex');
        bodyInput.focus();
    }
    function clearReplyMode() {
        replyToId = null;
        replyBar.classList.add('hidden');
        replyBar.classList.remove('flex');
    }
    document.getElementById('cancel-reply-btn').addEventListener('click', clearReplyMode);

    function clearPendingImage() {
        pendingFile = null;
        if (pendingUrl) { URL.revokeObjectURL(pendingUrl); pendingUrl = null; }
        imageInput.value = '';
        imgBar.classList.add('hidden');
        imgBar.classList.remove('flex');
        updateSendBtnState();
    }
    document.getElementById('cancel-image-btn').addEventListener('click', clearPendingImage);
    imageInput.addEventListener('change', () => {
        const f = imageInput.files && imageInput.files[0];
        if (!f) { clearPendingImage(); return; }
        pendingFile = f;
        if (pendingUrl) URL.revokeObjectURL(pendingUrl);
        pendingUrl = URL.createObjectURL(f);
        imgThumb.src = pendingUrl;
        imgNameEl.textContent = f.name;
        imgBar.classList.remove('hidden');
        imgBar.classList.add('flex');
        updateSendBtnState();
        bodyInput.focus();
    });

    list.addEventListener('click', async function (e) {
        const rxChip = e.target.closest('.reaction-chip');
        if (rxChip) {
            const res = await fetch('/chat/react_message.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'message_id=' + encodeURIComponent(rxChip.dataset.messageId) + '&reaction_type=' + encodeURIComponent(rxChip.dataset.reaction)
            });
            const data = await res.json();
            if (data.ok) renderReactionsRow(data.message_id, data.reactions);
            return;
        }
        const reactBtn = e.target.closest('.msg-react-trigger');
        if (reactBtn) {
            rxTargetId = reactBtn.dataset.messageId;
            const rect = reactBtn.getBoundingClientRect();
            rxPicker.classList.remove('hidden');
            rxPicker.classList.add('flex');
            rxPicker.style.top  = Math.max(8, rect.top - 48) + 'px';
            rxPicker.style.left = Math.min(window.innerWidth - 240, Math.max(8, rect.left - 80)) + 'px';
            return;
        }
        const replyBtn = e.target.closest('.msg-reply-btn');
        if (replyBtn) {
            const row = replyBtn.closest('.msg-row');
            if (row) setReplyMode(row);
            return;
        }
        const copyBtn = e.target.closest('.msg-copy-btn');
        if (copyBtn) {
            const row = copyBtn.closest('.msg-row');
            if (row && row.dataset.msgBody) {
                navigator.clipboard.writeText(row.dataset.msgBody).then(() => window.higoffeToast && window.higoffeToast('Copied!', 'info'));
            }
            return;
        }
        const delBtn = e.target.closest('.msg-delete-btn');
        if (delBtn) {
            const mid = delBtn.dataset.messageId;
            const res = await fetch('/chat/delete_message.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'message_id=' + encodeURIComponent(mid)
            });
            const data = await res.json();
            if (data.ok) syncDeletedMessages([String(mid)]);
            return;
        }
        const jumpBtn = e.target.closest('.reply-jump-btn');
        if (jumpBtn) {
            const target = document.getElementById('msg-' + jumpBtn.dataset.targetId);
            if (target) {
                target.scrollIntoView({ behavior: 'smooth', block: 'center' });
                target.classList.add('ring-2', 'ring-accent', 'rounded-2xl');
                setTimeout(() => target.classList.remove('ring-2', 'ring-accent', 'rounded-2xl'), 1400);
            }
        }
    });

    rxPicker.querySelectorAll('.rx-pick').forEach(btn => {
        btn.addEventListener('click', async () => {
            if (!rxTargetId) return;
            const mid = rxTargetId;
            rxPicker.classList.add('hidden');
            rxPicker.classList.remove('flex');
            const res = await fetch('/chat/react_message.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'message_id=' + encodeURIComponent(mid) + '&reaction_type=' + encodeURIComponent(btn.dataset.rx)
            });
            const data = await res.json();
            if (data.ok) renderReactionsRow(data.message_id, data.reactions);
        });
    });

    document.addEventListener('click', e => {
        if (!rxPicker.contains(e.target) && !e.target.closest('.msg-react-trigger')) {
            rxPicker.classList.add('hidden');
            rxPicker.classList.remove('flex');
        }
    });

    let lastTypingPing = 0;
    function pingTyping() {
        const now = Date.now();
        if (now - lastTypingPing < 1500) return;
        lastTypingPing = now;
        fetch('/chat/typing.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'conversation_id=' + conversationId
        });
    }

    bodyInput.addEventListener('input', () => {
        pingTyping();
        updateSendBtnState();
        bodyInput.style.height = 'auto';
        bodyInput.style.height = Math.min(bodyInput.scrollHeight, 112) + 'px';
    });

    bodyInput.addEventListener('keydown', e => {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            if (!sendBtn.disabled) document.getElementById('send-form').requestSubmit();
        }
    });

    async function sendText(body) {
        if (!body) return;
        const savedReplyTo = replyToId;
        const tempId = 'tmp-' + Date.now() + '-' + Math.random().toString(36).slice(2, 6);
        const optimisticEl = renderBubble({
            message_id: tempId,
            sender_user_id: myUserId,
            message_type: 'text',
            body: body,
            created_at: new Date().toISOString(),
            reply_to_message_id: savedReplyTo || null,
            reply_to_body: savedReplyTo ? (replyTextEl.textContent || '') : '',
            reply_to_sender_name: savedReplyTo ? (replySenderEl.textContent || '') : ''
        });
        optimisticEl.style.opacity = '0.72';
        list.appendChild(optimisticEl);
        list.scrollTop = list.scrollHeight;
        clearReplyMode();

        try {
            const payload = new URLSearchParams({ conversation_id: conversationId, body });
            if (savedReplyTo) payload.append('reply_to_message_id', savedReplyTo);
            const res = await fetch('/chat/send_message.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: payload.toString()
            });
            const data = await res.json();
            if (!res.ok || !data || !data.success || !data.message_id) {
                throw new Error('Send failed');
            }
            const realId = String(data.message_id);
            afterId = realId;
            const existing = list.querySelector('[data-message-id="' + realId + '"]');
            if (existing && existing !== optimisticEl) {
                optimisticEl.remove();
            } else {
                optimisticEl.id = 'msg-' + realId;
                optimisticEl.dataset.messageId = String(realId);
                optimisticEl.style.opacity = '1';
                optimisticEl.querySelectorAll('[data-message-id]').forEach(el => {
                    el.dataset.messageId = String(realId);
                });
                const rxRow = optimisticEl.querySelector('.msg-reactions-row');
                if (rxRow) rxRow.dataset.reactionsFor = String(realId);
            }
        } catch (err) {
            optimisticEl.style.opacity = '1';
            const bubble = optimisticEl.querySelector('.msg-bubble');
            if (bubble) {
                const failNote = document.createElement('span');
                failNote.className = 'mt-1 block text-[10px] font-semibold text-red-300';
                failNote.textContent = 'Failed to send';
                bubble.appendChild(failNote);
            }
        }
    }

    document.getElementById('send-form').addEventListener('submit', async function (e) {
        e.preventDefault();
        const body = bodyInput.value.trim();

        if (pendingFile) {
            const rawFile = pendingFile;
            sendBtn.disabled = true;
            status.textContent = 'Optimizing & uploading photo...';
            try {
                const file = window.higoffeOptimizeImage ? await window.higoffeOptimizeImage(rawFile) : rawFile;
                const form = new FormData();
                form.append('file', file);
                form.append('token', uploadAuth.token);
                form.append('expiry', uploadAuth.expiry);
                form.append('user_id', uploadAuth.userId);
                form.append('scope', uploadAuth.scope);

                const res = await fetch(uploadAuth.workerUrl + '/upload', { method: 'POST', body: form });
                const data = await res.json();
                if (!data.ok) { status.textContent = data.error || 'Upload failed.'; updateSendBtnState(); return; }

                const payload = new URLSearchParams({
                    conversation_id: conversationId,
                    type: 'image',
                    image_url: data.url,
                    body
                });
                if (replyToId) payload.append('reply_to_message_id', replyToId);

                await fetch('/chat/send_message.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: payload.toString()
                });
                bodyInput.value = '';
                bodyInput.style.height = 'auto';
                status.textContent = '';
                clearPendingImage();
                clearReplyMode();
                await poll();
                list.scrollTop = list.scrollHeight;
            } catch (err) {
                status.textContent = 'Upload failed — check your connection.';
                updateSendBtnState();
            }
            return;
        }

        if (!body) return;
        bodyInput.value = '';
        bodyInput.style.height = 'auto';
        updateSendBtnState();
        sendText(body);
    });

    document.querySelectorAll('.quick-reply').forEach(btn => {
        btn.addEventListener('click', () => sendText(btn.dataset.text));
    });
    document.querySelectorAll('.ctx-chip').forEach(btn => {
        btn.addEventListener('click', () => sendText(btn.dataset.msg));
    });

    function scrollToBottom() {
        list.scrollTop = list.scrollHeight;
    }

    let initialPin = true;
    const stopInitialPin = () => { initialPin = false; };
    list.addEventListener('wheel', stopInitialPin, { passive: true, once: true });
    list.addEventListener('touchstart', stopInitialPin, { passive: true, once: true });
    setTimeout(stopInitialPin, 3000);
    list.addEventListener('load', () => {
        if (initialPin || isNearBottom()) scrollToBottom();
    }, true);

    scrollToBottom();
    requestAnimationFrame(scrollToBottom);
    window.addEventListener('load', () => { if (initialPin) scrollToBottom(); });
    document.addEventListener('turbo:load', scrollToBottom);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) poll(); });
    const pollTimer = setInterval(poll, 2500);
})();
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
