<?php
// Desktop floating mini-messenger (like IG's bottom-right Messages widget).
// Hidden on mobile and hidden inside /chat/* pages.
$cur_script = $_SERVER['SCRIPT_NAME'] ?? '';
if (strpos($cur_script, '/chat/') === 0) {
    return;
}
$mini_unread = $unread_messages ?? 0;
$mini_uid = (string) ($_SESSION['user_id'] ?? '');
?>
<div id="mini-messenger-root" data-user-id="<?= htmlspecialchars($mini_uid, ENT_QUOTES, 'UTF-8') ?>" class="fixed bottom-4 right-5 z-40 hidden lg:block">
    <!-- Collapsed Pill Button -->
    <button type="button" id="mini-messenger-pill" aria-label="Messages" title="Messages"
            class="relative flex items-center gap-2.5 rounded-full border border-line bg-surface px-4 py-2.5 text-ink shadow-lg transition hover:scale-[1.03] hover:border-accent">
        <span class="relative inline-flex text-accent">
            <?php icon('chat-bubble', 'w-5 h-5'); ?>
            <?php if ($mini_unread > 0): ?>
                <span class="absolute -right-0.5 -top-0.5 flex h-2 w-2">
                    <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-rose-500 opacity-75"></span>
                    <span class="relative inline-flex h-2 w-2 rounded-full bg-rose-500"></span>
                </span>
            <?php endif; ?>
        </span>
        <span class="text-xs font-extrabold">Messages</span>
        <?php if ($mini_unread > 0): ?>
            <span id="mini-messenger-badge" class="flex h-5 min-w-5 items-center justify-center rounded-full bg-rose-500 px-1.5 text-[10px] font-bold text-white"><?= $mini_unread > 99 ? '99+' : $mini_unread ?></span>
        <?php endif; ?>
    </button>

    <!-- Expanded Panel -->
    <div id="mini-messenger-panel" style="opacity:0;transform:translateY(12px) scale(0.96);transition:opacity 180ms ease-out,transform 180ms ease-out;" class="hidden h-[460px] w-[350px] origin-bottom-right flex-col overflow-hidden rounded-2xl border border-line bg-surface shadow-2xl">
        <div class="flex items-center justify-between gap-2 border-b border-line px-3.5 py-2.5">
            <div class="flex min-w-0 items-center gap-1.5">
                <button type="button" id="mini-messenger-back" aria-label="Back to chats" class="hidden h-7 w-7 shrink-0 items-center justify-center rounded-full text-muted hover:bg-surface2 hover:text-ink">
                    <?php icon('arrow-left', 'w-4 h-4'); ?>
                </button>
                <span id="mini-messenger-title" class="truncate text-sm font-extrabold text-ink">Messages</span>
            </div>
            <div class="flex shrink-0 items-center gap-1">
                <a id="mini-messenger-order-btn" href="#" class="hidden shrink-0 rounded-full bg-accent px-2.5 py-1 text-[11px] font-bold text-white hover:opacity-90">+ Order</a>
                <a id="mini-messenger-full-link" href="/chat/inbox.php" title="Open full view" class="flex h-7 w-7 items-center justify-center rounded-full text-muted hover:bg-surface2 hover:text-ink">
                    <?php icon('arrow-top-right', 'w-4 h-4'); ?>
                </a>
                <button type="button" id="mini-messenger-close" aria-label="Close" class="flex h-7 w-7 items-center justify-center rounded-full text-muted hover:bg-surface2 hover:text-ink">
                    <?php icon('x-mark', 'w-4 h-4'); ?>
                </button>
            </div>
        </div>
        <div id="mini-messenger-body" class="flex flex-1 flex-col overflow-hidden">
            <div class="flex h-full items-center justify-center text-xs text-muted">Loading…</div>
        </div>
    </div>
</div>
<script src="/includes/mini_messenger.js" defer></script>
