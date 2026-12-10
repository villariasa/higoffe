<?php
// Desktop floating mini-messenger (like IG's bottom-right Messages widget).
// Hidden on mobile and hidden inside /chat/* pages.
$cur_script = $_SERVER['SCRIPT_NAME'] ?? '';
if (strpos($cur_script, '/chat/') === 0) {
    return;
}
$mini_unread = $unread_messages ?? 0;
?>
<div id="mini-messenger-root" class="fixed bottom-4 right-5 z-40 hidden lg:block">
    <!-- Collapsed Pill -->
    <button type="button" id="mini-messenger-pill"
            class="flex items-center gap-2.5 rounded-full border border-line bg-surface px-4 py-2.5 text-sm font-bold text-ink shadow-lg transition hover:border-accent">
        <?php icon('chat-bubble', 'w-5 h-5 text-accent'); ?>
        <span>Messages</span>
        <?php if ($mini_unread > 0): ?>
            <span id="mini-messenger-badge" class="flex h-5 min-w-5 items-center justify-center rounded-full bg-accent px-1.5 text-[10px] font-bold text-white"><?= $mini_unread > 99 ? '99+' : $mini_unread ?></span>
        <?php endif; ?>
    </button>

    <!-- Expanded Panel -->
    <div id="mini-messenger-panel" class="hidden h-[460px] w-[350px] flex-col overflow-hidden rounded-2xl border border-line bg-surface shadow-2xl">
        <div class="flex items-center justify-between border-b border-line px-4 py-3">
            <span class="text-sm font-extrabold text-ink">Messages</span>
            <div class="flex items-center gap-1">
                <a href="/chat/inbox.php" title="Open full inbox" class="flex h-7 w-7 items-center justify-center rounded-full text-muted hover:bg-surface2 hover:text-ink">
                    <?php icon('arrow-top-right', 'w-4 h-4'); ?>
                </a>
                <button type="button" id="mini-messenger-close" aria-label="Close" class="flex h-7 w-7 items-center justify-center rounded-full text-muted hover:bg-surface2 hover:text-ink">
                    <?php icon('x-mark', 'w-4 h-4'); ?>
                </button>
            </div>
        </div>
        <div id="mini-messenger-body" class="flex-1 overflow-hidden">
            <div class="flex h-full items-center justify-center text-xs text-muted">Loading…</div>
        </div>
    </div>
</div>
<script src="/includes/mini_messenger.js" defer></script>
