<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../config/Uploads.php';
require_once __DIR__ . '/../models/Conversation.php';
require_once __DIR__ . '/../models/Message.php';
require_once __DIR__ . '/../models/Order.php';
require_once __DIR__ . '/../models/Cafe.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/components.php';

$conversation_id = (int) ($_GET['id'] ?? 0);

$pdo = (new Database())->connect();
$conversationModel = new Conversation($pdo);
$conversation = $conversationModel->getById($conversation_id);

if (!$conversation) {
    header("Location: /index.php");
    exit;
}

$user_id = (int) $_SESSION['user_id'];
$role = $_SESSION['role'];
$is_peer = $conversation && ($conversation['conversation_type'] ?? 'cafe') === 'peer';

$is_participant = $conversationModel->isParticipant($conversation, $user_id, $role);

if (!$is_participant) {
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
        $messageModel = new Message($pdo);
        $sent_id = $messageModel->create($conversation_id, $user_id, 'text', $body);
        $conversationModel->touchLastMessageAt($conversation_id);
        $conversationModel->clearTyping($conversation_id, $role);
        $conversationModel->markRead($conversation_id, $role, $sent_id);
    }
    header("Location: /chat/conversation.php?id={$conversation_id}");
    exit;
}

$messageModel     = new Message($pdo);
$messages         = $messageModel->getAllForConversation($conversation_id);
$reactions_by_msg = $messageModel->getReactionsForConversation($conversation_id, $user_id);
$orderModel       = new Order($pdo);
$upload_auth      = Uploads::issueToken($user_id, 'chat');

// Sender & partner identities
$userModel = new User($pdo);
$me        = $userModel->getById($user_id);
$my_name   = $me['full_name'] ?? 'You';
$my_avatar = $me['avatar_url'] ?? null;

$other_last_active_at = null;
$other_profile_url = null;
if ($is_peer) {
    $other_uid = ((int) $conversation['customer_user_id'] === $user_id)
        ? (int) $conversation['peer_user_id']
        : (int) $conversation['customer_user_id'];
    $other = $userModel->getById($other_uid);
    $other_name = $other['full_name'] ?? 'Friend';
    $other_avatar = $other['avatar_url'] ?? null;
    $other_last_active_at = $other['last_active_at'] ?? null;
    $other_profile_url = '/profile/view.php?id=' . $other_uid;
    $back = '/chat/inbox.php';
} elseif ($role === 'customer') {
    $cafeModel    = new Cafe($pdo);
    $other        = $cafeModel->getById((int) $conversation['cafe_id']);
    $other_name   = $other['cafe_name'] ?? 'Café';
    $other_avatar = $other['logo_url'] ?? null;
    $other_profile_url = '/cafes/view.php?id=' . (int) $conversation['cafe_id'];
    if (!empty($conversation['assigned_seller_user_id'])) {
        $seller_row = $userModel->getById((int) $conversation['assigned_seller_user_id']);
        $other_last_active_at = $seller_row['last_active_at'] ?? null;
    }
    $back = '/chat/inbox.php';
} else {
    $other        = $userModel->getById((int) $conversation['customer_user_id']);
    $other_name   = $other['full_name'] ?? 'Customer';
    $other_avatar = $other['avatar_url'] ?? null;
    $other_last_active_at = $other['last_active_at'] ?? null;
    $other_profile_url = '/profile/view.php?id=' . (int) $conversation['customer_user_id'];
    $back = '/queue/index.php';
}

$quick_replies = [
    "Hi! What can I get started for you today? ☕",
    "That's available — any size or add-ons?",
    "Got it, I'm preparing your order now.",
    "Your order is confirmed! We'll get it ready soon.",
    "Your order is ready for pickup! 🎉",
    "Payment confirmed, thank you! 🙏",
    "Sorry, that item is currently unavailable. Can I suggest something else?",
    "Could you please send your payment proof?",
];

$no_shell = true;
$hide_bottom_nav = true;
require_once __DIR__ . '/../includes/header.php';
?>

<div class="lg:grid lg:h-[calc(100vh-6rem)] lg:grid-cols-[360px_minmax(0,1fr)] lg:px-8 lg:pt-4">
    <!-- Desktop conversation list pane -->
    <div class="hidden lg:block lg:overflow-y-auto lg:rounded-l-2xl lg:border lg:border-stone-200 lg:bg-white">
        <?php $active_conversation_id = $conversation_id; include __DIR__ . '/_conversation_list.php'; ?>
    </div>

<div class="relative flex h-[100dvh] w-full flex-col lg:h-full lg:rounded-r-2xl lg:border lg:border-l-0 lg:border-stone-200 lg:bg-white">
    <!-- Chat top bar -->
    <header class="sticky top-0 z-40 flex items-center gap-2 border-b border-stone-200 bg-cream/95 px-2 py-2 backdrop-blur lg:rounded-t-2xl lg:border lg:bg-white">
        <a href="<?= $back ?>" aria-label="Back" class="flex h-9 w-9 items-center justify-center rounded-full active:bg-stone-200">
            <?php icon('arrow-left', 'w-5 h-5 text-stone-700'); ?>
        </a>
        <a href="<?= htmlspecialchars($other_profile_url ?? '#', ENT_QUOTES, 'UTF-8') ?>" class="flex min-w-0 flex-1 items-center gap-2">
            <?php render_avatar($other_avatar, $other_name, 'w-8 h-8', $other_last_active_at); ?>
            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-bold text-stone-900"><?= htmlspecialchars($other_name, ENT_QUOTES, 'UTF-8') ?></p>
                <p class="text-[10px] uppercase tracking-wide text-stone-400"><?= $is_peer ? 'Direct message' : htmlspecialchars($conversation['status'], ENT_QUOTES, 'UTF-8') ?></p>
            </div>
        </a>
        <?php if (!$is_peer && $role === 'customer'): ?>
            <a href="/orders/create_order_card.php?conversation_id=<?= $conversation_id ?>" class="shrink-0 rounded-full bg-accent px-3 py-1.5 text-[11px] font-bold text-white">+ Order</a>
        <?php elseif (!$is_peer && $role === 'seller' && $conversation['status'] === 'active'): ?>
            <?php $active_order = $orderModel->getActiveForConversation($conversation_id); ?>
            <?php if ($active_order): ?>
                <a href="/orders/view.php?id=<?= (int) $active_order['order_id'] ?>" class="shrink-0 rounded-full bg-amber-100 px-3 py-1.5 text-[11px] font-bold text-amber-700">
                    Order: <?= htmlspecialchars($active_order['status_label'], ENT_QUOTES, 'UTF-8') ?>
                </a>
            <?php endif; ?>
            <form method="post" data-confirm="Mark this inquiry resolved?" class="shrink-0">
                <input type="hidden" name="action" value="resolve">
                <button type="submit" class="px-2 text-[11px] font-semibold text-stone-400">Resolve</button>
            </form>
        <?php endif; ?>
    </header>

    <!-- Messages -->
    <div id="message-list" class="flex-1 overflow-y-auto px-3 py-3"
         data-conversation-id="<?= $conversation_id ?>"
         data-after-id="<?= !empty($messages) ? (int) end($messages)['message_id'] : 0 ?>">
        <?php if (empty($messages)): ?>
            <div id="chat-empty-state" class="flex h-full flex-col items-center justify-center py-10 text-center">
                <p class="text-sm font-bold text-stone-600">No messages yet</p>
                <p class="mt-1 text-xs text-stone-400">Say hello or start an order to begin the conversation.</p>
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
            class="hidden absolute bottom-24 left-1/2 -translate-x-1/2 z-30 rounded-full bg-coffee px-3.5 py-1.5 text-xs font-bold text-white shadow-lg">
        New messages &darr;
    </button>

    <!-- Quick replies (seller only) -->
    <?php if ($role === 'seller'): ?>
        <div class="no-scrollbar flex gap-2 overflow-x-auto border-t border-stone-100 bg-cream px-3 py-2">
            <?php foreach ($quick_replies as $qr): ?>
                <button type="button" class="quick-reply shrink-0 rounded-full border border-coffee/30 bg-white px-3 py-1.5 text-[11px] font-semibold text-coffee active:bg-coffee active:text-white"
                        data-text="<?= htmlspecialchars($qr, ENT_QUOTES, 'UTF-8') ?>">
                    <?= htmlspecialchars($qr, ENT_QUOTES, 'UTF-8') ?>
                </button>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- Typing indicator -->
    <p id="typing-indicator" class="hidden items-center gap-1 bg-white px-4 pb-1 text-[11px] italic text-stone-400">
        <span class="flex gap-0.5">
            <span class="h-1 w-1 animate-bounce rounded-full bg-stone-400" style="animation-delay:0ms"></span>
            <span class="h-1 w-1 animate-bounce rounded-full bg-stone-400" style="animation-delay:150ms"></span>
            <span class="h-1 w-1 animate-bounce rounded-full bg-stone-400" style="animation-delay:300ms"></span>
        </span>
        <span><?= htmlspecialchars($other_name, ENT_QUOTES, 'UTF-8') ?> is typing...</span>
    </p>

    <!-- Reply context bar -->
    <div id="reply-preview-bar" class="hidden items-center justify-between gap-2 border-t border-stone-200 bg-cream px-3 py-2">
        <div class="min-w-0 border-l-2 border-accent pl-2.5">
            <p class="text-[11px] font-bold text-coffee-dark">Replying to <span id="reply-preview-sender"></span></p>
            <p id="reply-preview-text" class="truncate text-xs text-stone-500"></p>
        </div>
        <button type="button" id="cancel-reply-btn" class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-sm font-bold text-stone-400 hover:bg-stone-200">&times;</button>
    </div>

    <!-- Image preview bar (shown before uploading/sending) -->
    <div id="image-preview-bar" class="hidden items-center justify-between gap-3 border-t border-stone-200 bg-cream px-3 py-2">
        <div class="flex items-center gap-2.5 min-w-0">
            <img id="image-preview-thumb" src="" alt="Preview" class="h-12 w-12 shrink-0 rounded-xl object-cover border border-stone-200 bg-white">
            <div class="min-w-0">
                <p id="image-preview-name" class="truncate text-xs font-bold text-stone-700"></p>
                <p class="text-[10px] text-stone-400">Add an optional caption below, then press Send</p>
            </div>
        </div>
        <button type="button" id="cancel-image-btn" class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-sm font-bold text-stone-500 hover:bg-stone-200">&times;</button>
    </div>

    <!-- Composer -->
    <form id="send-form" class="flex items-end gap-2 border-t border-stone-200 bg-white px-3 py-2.5 lg:rounded-b-2xl lg:border lg:border-t-stone-200">
        <label class="mb-2 shrink-0 cursor-pointer text-stone-400 hover:text-accent" title="Send a photo">
            <?php icon('camera', 'w-6 h-6'); ?>
            <input type="file" id="chat-image-input" accept="image/jpeg,image/png,image/webp,image/gif" class="hidden">
        </label>
        <textarea id="body-input" rows="1" placeholder="Type a message..."
                  class="max-h-28 min-h-[40px] flex-1 resize-none rounded-2xl border border-stone-200 bg-cream px-4 py-2.5 text-sm focus:border-coffee focus:outline-none"></textarea>
        <button type="submit" id="send-btn" disabled aria-label="Send"
                class="mb-0.5 flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-accent text-white transition hover:opacity-90 active:opacity-80 disabled:opacity-40">
            <?php icon('paper-airplane', 'w-4 h-4'); ?>
        </button>
    </form>
    <p id="chat-status" class="bg-white px-4 pb-1 text-[11px] text-stone-400 empty:hidden"></p>
</div>
</div><!-- /two-pane grid -->

<!-- Compact Reaction Picker Popover -->
<div id="reaction-picker" class="fixed z-[70] hidden items-center gap-1 rounded-full border border-stone-200 bg-white px-2 py-1 shadow-xl">
    <button type="button" class="rx-pick rounded-full p-1 text-base hover:bg-cream" data-rx="like">👍</button>
    <button type="button" class="rx-pick rounded-full p-1 text-base hover:bg-cream" data-rx="love">❤️</button>
    <button type="button" class="rx-pick rounded-full p-1 text-base hover:bg-cream" data-rx="laugh">😂</button>
    <button type="button" class="rx-pick rounded-full p-1 text-base hover:bg-cream" data-rx="wow">😮</button>
    <button type="button" class="rx-pick rounded-full p-1 text-base hover:bg-cream" data-rx="sad">😢</button>
    <button type="button" class="rx-pick rounded-full p-1 text-base hover:bg-cream" data-rx="thanks">🙏</button>
</div>

<script>
(function () {
    const list           = document.getElementById('message-list');
    const conversationId = list.dataset.conversationId;
    let afterId          = parseInt(list.dataset.afterId, 10) || 0;
    const myUserId       = <?= (int) $user_id ?>;
    const myName         = <?= json_encode($my_name) ?>;
    const myAvatar       = <?= json_encode($my_avatar) ?>;
    const otherName      = <?= json_encode($other_name) ?>;
    const otherAvatar    = <?= json_encode($other_avatar) ?>;
    const status         = document.getElementById('chat-status');
    const bodyInput      = document.getElementById('body-input');
    const sendBtn        = document.getElementById('send-btn');
    const newMsgPill     = document.getElementById('new-messages-pill');

    const EMOJI_MAP = { like: '👍', love: '❤️', laugh: '😂', wow: '😮', sad: '😢', thanks: '🙏' };

    const uploadAuth = {
        workerUrl: <?= json_encode($upload_auth['worker_url']) ?>,
        token:     <?= json_encode($upload_auth['token']) ?>,
        expiry:    <?= (int) $upload_auth['expiry'] ?>,
        userId:    <?= (int) $upload_auth['user_id'] ?>,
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
            return `<img src="${esc(avatar)}" alt="${esc(name)}" class="h-7 w-7 rounded-full object-cover border border-stone-200">`;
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
            const p = document.createElement('p');
            p.className = 'py-0.5 text-center text-[11px] italic text-stone-400';
            p.dataset.messageId = m.message_id;
            p.textContent = m.body || '';
            return p;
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
        wrap.className = `msg-row group flex flex-col ${isMine ? 'items-end' : 'items-start'} ${showAvatar ? 'mt-2' : 'mt-0.5'}`;
        wrap.dataset.messageId  = m.message_id;
        wrap.dataset.senderId   = m.sender_user_id;
        wrap.dataset.senderName = sName;
        wrap.dataset.msgType    = m.message_type || 'text';
        wrap.dataset.msgBody    = m.body || '';
        wrap.dataset.msgImage   = m.image_url || '';
        wrap.dataset.deleted    = isDeleted ? '1' : '0';
        wrap.dataset.mine       = isMine ? '1' : '0';

        let replyHtml = '';
        if (!isDeleted && m.reply_to_message_id) {
            const rSender = String(m.reply_sender_id) === String(myUserId) ? myName : otherName;
            const rText = m.reply_is_deleted
                ? 'Deleted message'
                : (m.reply_type === 'image' ? (m.reply_body || 'Photo') : (m.reply_body || 'Message'));
            const rThumb = (!m.reply_is_deleted && m.reply_type === 'image' && m.reply_image_url)
                ? `<img src="${esc(m.reply_image_url)}" alt="" class="h-7 w-7 shrink-0 rounded object-cover">`
                : '';
            replyHtml = `<button type="button" class="reply-jump-btn mb-1.5 flex w-full items-center gap-2 rounded-xl px-2.5 py-1.5 text-left text-[11px] ${isMine ? 'bg-black/15 text-white/90' : 'bg-cream text-stone-600 border-l-2 border-accent'}" data-target-id="${m.reply_to_message_id}">
                ${rThumb}
                <span class="min-w-0 flex-1"><span class="block font-bold truncate">${esc(rSender)}</span><span class="block truncate opacity-80">${esc(rText)}</span></span>
            </button>`;
        }

        let contentHtml = '';
        if (isDeleted) {
            contentHtml = '<span class="text-xs">Message deleted</span>';
        } else if (m.message_type === 'order_card') {
            contentHtml = `<a class="underline text-xs font-semibold" href="/orders/view.php?id=${m.order_id}">New order card — view / respond</a>`;
        } else if (m.message_type === 'image' && m.image_url) {
            contentHtml = `<img src="${esc(m.image_url)}" loading="lazy" decoding="async" class="lightbox-img cursor-pointer rounded-xl max-w-full max-h-64 object-cover">` +
                (m.body ? `<p class="mt-1.5 whitespace-pre-wrap break-words">${linkify(m.body)}</p>` : '');
        } else {
            contentHtml = `<p class="whitespace-pre-wrap break-words">${linkify(m.body || '')}</p>`;
        }

        const timeLabel = formatTime(m.created_at);
        const timeHtml = (!isDeleted && timeLabel)
            ? `<span class="mt-1 block text-[9px] opacity-60 ${isMine ? 'text-right' : 'text-left'}">${esc(timeLabel)}</span>`
            : '';

        const actionsHtml = isDeleted ? '' : `<div class="msg-actions flex items-center gap-0.5 opacity-60 sm:opacity-0 sm:group-hover:opacity-100 focus-within:opacity-100 transition">
            <button type="button" class="msg-react-trigger rounded-full p-1 text-xs text-stone-400 hover:bg-stone-100 hover:text-stone-700" title="React" data-message-id="${m.message_id}">😊</button>
            <button type="button" class="msg-reply-btn rounded-full p-1 text-xs text-stone-400 hover:bg-stone-100 hover:text-stone-700" title="Reply" data-message-id="${m.message_id}">↩</button>
            ${m.body ? `<button type="button" class="msg-copy-btn hidden sm:inline-flex rounded-full p-1 text-[11px] text-stone-400 hover:bg-stone-100 hover:text-stone-700" title="Copy" data-message-id="${m.message_id}">⧉</button>` : ''}
            ${(isMine && m.message_type !== 'order_card') ? `<button type="button" class="msg-delete-btn rounded-full p-1 text-[11px] text-stone-400 hover:bg-red-50 hover:text-red-500" title="Delete" data-message-id="${m.message_id}">🗑</button>` : ''}
        </div>`;

        wrap.innerHTML = `<div class="flex max-w-full items-end gap-2 ${isMine ? 'flex-row-reverse' : 'flex-row'}">
            ${showAvatar ? `<div class="shrink-0">${avatarHtml(sAvatar, sName)}</div>` : '<div class="w-7 shrink-0"></div>'}
            <div class="flex items-center gap-1.5 ${isMine ? 'flex-row-reverse' : 'flex-row'}">
                <div class="msg-bubble max-w-[75vw] sm:max-w-[420px] rounded-2xl px-3 py-2 text-sm shadow-sm ${isDeleted ? 'border border-stone-200 bg-stone-50 text-stone-400 italic' : (isMine ? 'rounded-br-md bg-coffee text-white' : 'rounded-bl-md border border-stone-200 bg-white text-stone-800')}">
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
        if (!listRx || !listRx.length) {
            row.innerHTML = '';
            row.classList.add('hidden');
            return;
        }
        row.classList.remove('hidden');
        row.innerHTML = listRx.map(rx =>
            `<button type="button" class="reaction-chip inline-flex items-center gap-1 rounded-full border px-1.5 py-0.5 text-[11px] font-semibold transition ${rx.by_me ? 'border-accent bg-accent/10 text-coffee-dark' : 'border-stone-200 bg-white text-stone-600'}" data-message-id="${messageId}" data-reaction="${esc(rx.type)}">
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
                bubble.className = 'msg-bubble max-w-[75vw] sm:max-w-[420px] rounded-2xl px-3 py-2 text-sm shadow-sm border border-stone-200 bg-stone-50 text-stone-400 italic';
                bubble.innerHTML = '<span class="text-xs">Message deleted</span>';
            }
            const actions = row.querySelector('.msg-actions');
            if (actions) actions.remove();
        });
    }

    function updateReadReceipt(otherReadId) {
        list.querySelectorAll('.seen-label').forEach(el => el.remove());
        if (!otherReadId) return;
        const mine = Array.from(list.querySelectorAll('[data-mine="1"]'))
            .filter(el => parseInt(el.dataset.messageId, 10) <= otherReadId);
        const last = mine[mine.length - 1];
        if (!last) return;
        const seen = document.createElement('span');
        seen.className = 'seen-label mt-0.5 mr-9 text-[10px] text-stone-400';
        seen.textContent = 'Seen';
        last.appendChild(seen);
    }

    let pollInFlight = false;
    async function poll() {
        if (!document.body.contains(list)) { clearInterval(pollTimer); return; }
        if (document.hidden || pollInFlight) return;
        pollInFlight = true;
        try {
            const wasNearBottom = isNearBottom();
            const res = await fetch('/chat/poll_messages.php?conversation_id=' + conversationId + '&after_id=' + afterId + '&my_read_id=' + afterId, { cache: 'no-store' });
            const data = await res.json();
            const rows = data.messages || [];
            let appended = 0;
            rows.forEach(m => {
                if (m.message_id && list.querySelector('[data-message-id="' + m.message_id + '"]')) {
                    afterId = Math.max(afterId, m.message_id);
                    return;
                }
                list.appendChild(renderBubble(m));
                afterId = Math.max(afterId, m.message_id);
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
            typingIndicator.classList.toggle('hidden', !data.other_typing);
            typingIndicator.classList.toggle('flex', !!data.other_typing);
            updateReadReceipt(data.other_read_id || 0);
        } finally {
            pollInFlight = false;
        }
    }

    newMsgPill.addEventListener('click', () => {
        list.scrollTop = list.scrollHeight;
        newMsgPill.classList.add('hidden');
    });
    list.addEventListener('scroll', () => {
        if (isNearBottom()) newMsgPill.classList.add('hidden');
    });

    // Reply mode
    function setReplyMode(row) {
        replyToId = row.dataset.messageId;
        replySenderEl.textContent = row.dataset.senderName || 'User';
        const preview = row.dataset.msgType === 'image'
            ? (row.dataset.msgBody || 'Photo')
            : (row.dataset.msgBody || 'Message');
        replyTextEl.textContent = preview;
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

    // Image preview before upload/send
    function clearPendingImage() {
        pendingFile = null;
        if (pendingUrl) { URL.revokeObjectURL(pendingUrl); pendingUrl = null; }
        imageInput.value = '';
        imgBar.classList.add('hidden');
        imgBar.classList.remove('flex');
        updateSendBtnState();
    }
    document.getElementById('cancel-image-btn').addEventListener('click', clearPendingImage);

    imageInput.addEventListener('change', function (e) {
        const file = e.target.files[0];
        if (!file) return;
        if (pendingUrl) URL.revokeObjectURL(pendingUrl);
        pendingFile = file;
        pendingUrl  = URL.createObjectURL(file);
        imgThumb.src = pendingUrl;
        imgNameEl.textContent = file.name;
        imgBar.classList.remove('hidden');
        imgBar.classList.add('flex');
        updateSendBtnState();
        bodyInput.focus();
    });

    // Reaction picker & message actions delegation
    list.addEventListener('click', async function (e) {
        const reactBtn = e.target.closest('.msg-react-trigger');
        if (reactBtn) {
            e.stopPropagation();
            rxTargetId = reactBtn.dataset.messageId;
            const rect = reactBtn.getBoundingClientRect();
            rxPicker.style.top = Math.max(8, rect.top - 44) + 'px';
            rxPicker.style.left = Math.min(window.innerWidth - 220, Math.max(8, rect.left - 80)) + 'px';
            rxPicker.classList.remove('hidden');
            rxPicker.classList.add('flex');
            return;
        }

        const chip = e.target.closest('.reaction-chip');
        if (chip) {
            const res = await fetch('/chat/react_message.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'message_id=' + encodeURIComponent(chip.dataset.messageId) + '&reaction_type=' + encodeURIComponent(chip.dataset.reaction)
            });
            const data = await res.json();
            if (data.ok) renderReactionsRow(data.message_id, data.reactions);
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
            if (row && navigator.clipboard) {
                navigator.clipboard.writeText(row.dataset.msgBody || '');
                window.higoffeToast && window.higoffeToast('Copied', 'success');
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
            if (data.ok) syncDeletedMessages([parseInt(mid, 10)]);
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

    // Typing & auto-resize textarea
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
        const payload = new URLSearchParams({
            conversation_id: conversationId,
            body: body
        });
        if (replyToId) payload.append('reply_to_message_id', replyToId);
        await fetch('/chat/send_message.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: payload.toString()
        });
        clearReplyMode();
        await poll();
        list.scrollTop = list.scrollHeight;
    }

    document.getElementById('send-form').addEventListener('submit', async function (e) {
        e.preventDefault();
        const body = bodyInput.value.trim();

        if (pendingFile) {
            const rawFile = pendingFile;
            sendBtn.disabled = true;
            status.textContent = 'Optimizing & uploading photo...';
            try {
                const file = window.higoffeOptimizeImage
                    ? await window.higoffeOptimizeImage(rawFile)
                    : rawFile;
                const form = new FormData();
                form.append('file', file);
                form.append('token', uploadAuth.token);
                form.append('expiry', uploadAuth.expiry);
                form.append('user_id', uploadAuth.userId);
                form.append('scope', uploadAuth.scope);

                const res = await fetch(uploadAuth.workerUrl + '/upload', { method: 'POST', body: form });
                const data = await res.json();
                if (!data.ok) {
                    status.textContent = data.error || 'Upload failed.';
                    updateSendBtnState();
                    return;
                }
                const payload = new URLSearchParams({
                    conversation_id: conversationId,
                    type: 'image',
                    image_url: data.url,
                    body: body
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

    list.scrollTop = list.scrollHeight;
    poll();
    const pollTimer = setInterval(poll, 2500);
})();
</script>
<script>
function higoffeRunChatTour() {
    if (!window.HigoffeTour || !window.HigoffeTour.isDone('shell')) return;
    var chatSteps = [];
    <?php if ($role === 'seller'): ?>
    chatSteps.push({ selector: '.quick-reply', title: 'Quick replies', description: 'Common responses, one tap — no retyping the same answers all day.' });
    <?php else: ?>
    chatSteps.push({ selector: 'a[href^="/orders/create_order_card.php"]', title: 'Start an order', description: 'Turn this conversation into an order once you know what to get.' });
    <?php endif; ?>
    chatSteps.push({ selector: '#body-input', title: 'Message', description: 'Type here — the other side sees a live "typing..." indicator.' });
    chatSteps.push({ selector: 'label[title="Send a photo"]', title: 'Send a photo', description: 'Share a picture — handy for payment proof or a specific drink.' });
    chatSteps.push({ selector: '#message-list', title: 'Read receipts', description: '"Seen" appears under your message once the other side has read it.' });
    window.HigoffeTour.run('chat', chatSteps);
}
document.addEventListener('DOMContentLoaded', higoffeRunChatTour);
document.addEventListener('turbo:load', higoffeRunChatTour);
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
