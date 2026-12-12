<?php
// Partial include — renders one message bubble with sender avatar grouping,
// quoted reply context, reactions, itemized receipt cards, and session dividers.
require_once __DIR__ . '/../includes/icons.php';
require_once __DIR__ . '/../includes/components.php';

if ($m['message_type'] === 'system') {
    $prev_sender_id = null;
    $sysBody = (string) ($m['body'] ?? '');
    $sysBodyClean = trim((string) preg_replace('/^(?:[\x{2600}-\x{27BF}\x{1F300}-\x{1FAFF}]\x{FE0F}?\s*)+/u', '', $sysBody));
    if (stripos($sysBodyClean, 'New inquiry') === 0) {
        ?>
        <div class="my-4 flex items-center gap-3" data-message-id="<?= (string) $m['message_id'] ?>">
            <div class="h-px flex-1 bg-line"></div>
            <span class="rounded-full border border-line bg-surface px-3 py-0.5 text-[10px] font-bold uppercase tracking-wider text-muted"><?= htmlspecialchars($sysBodyClean, ENT_QUOTES, 'UTF-8') ?></span>
            <div class="h-px flex-1 bg-line"></div>
        </div>
        <?php
    } else {
        $sysIcon = 'sparkles';
        if (stripos($sysBodyClean, 'confirmed') !== false || stripos($sysBodyClean, 'Bayad na') !== false || stripos($sysBodyClean, 'completed') !== false || stripos($sysBodyClean, 'ready') !== false || stripos($sysBodyClean, 'delivery') !== false) {
            $sysIcon = 'check-circle';
        } elseif (stripos($sysBodyClean, 'cancelled') !== false) {
            $sysIcon = 'x-circle';
        }
        ?>
        <div class="my-2 flex justify-center" data-message-id="<?= (string) $m['message_id'] ?>">
            <span class="inline-flex items-center gap-1.5 rounded-full bg-surface2 px-3 py-1 text-[11px] font-semibold text-muted">
                <?php icon($sysIcon, 'w-3.5 h-3.5 text-accent shrink-0'); ?>
                <span><?= htmlspecialchars($sysBodyClean, ENT_QUOTES, 'UTF-8') ?></span>
            </span>
        </div>
        <?php
    }
    return;
}

$mid        = (string) $m['message_id'];
$sender_id  = (string) $m['sender_user_id'];
$is_mine    = $sender_id === $user_id;
$is_deleted = !empty($m['is_deleted']);
$show_avatar = ($prev_sender_id !== $sender_id);
$prev_sender_id = $sender_id;

$sender_avatar = $is_mine ? ($my_avatar ?? null) : ($other_avatar ?? null);
$sender_name   = $is_mine ? ($my_name ?? 'You') : ($other_name ?? 'User');
$time_label    = !empty($m['created_at']) ? date('g:i A', strtotime($m['created_at'])) : '';

$emoji_map = ['like' => '👍', 'love' => '❤️', 'laugh' => '😂', 'wow' => '😮', 'sad' => '😢', 'thanks' => '🙏'];
$msg_reactions = $reactions_by_msg[(string) $mid] ?? [];

if (!function_exists('higoffe_linkify_chat')) {
    function higoffe_linkify_chat(string $text): string {
        $escaped = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
        return (string) preg_replace_callback(
            '~(https?://[^\s<>"\']+?)([.,!?;:)\]]*(?:\s|$))~i',
            function (array $m): string {
                $url = $m[1];
                $trail = $m[2];
                return '<a href="' . $url . '" target="_blank" rel="noopener noreferrer" class="underline break-all hover:opacity-80">' . $url . '</a>' . $trail;
            },
            $escaped
        );
    }
}

$is_order_card = ($m['message_type'] === 'order_card' && !empty($m['order_id']));
?>
<div id="msg-<?= $mid ?>"
     class="msg-row group flex flex-col <?= $is_mine ? 'items-end' : 'items-start' ?> <?= $show_avatar ? 'mt-2.5' : 'mt-0.5' ?>"
     data-message-id="<?= $mid ?>"
     data-sender-id="<?= $sender_id ?>"
     data-sender-name="<?= htmlspecialchars($sender_name, ENT_QUOTES, 'UTF-8') ?>"
     data-msg-type="<?= htmlspecialchars($m['message_type'], ENT_QUOTES, 'UTF-8') ?>"
     data-msg-body="<?= htmlspecialchars($m['body'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
     data-msg-image="<?= htmlspecialchars($m['image_url'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
     data-deleted="<?= $is_deleted ? '1' : '0' ?>"
     data-mine="<?= $is_mine ? '1' : '0' ?>">

    <div class="flex max-w-full items-end gap-2 <?= $is_mine ? 'flex-row-reverse' : 'flex-row' ?>">
        <?php if ($show_avatar): ?>
            <div class="shrink-0">
                <?php render_avatar($sender_avatar, $sender_name, 'w-7 h-7'); ?>
            </div>
        <?php else: ?>
            <div class="w-7 shrink-0"></div>
        <?php endif; ?>

        <div class="flex items-center gap-1.5 <?= $is_mine ? 'flex-row-reverse' : 'flex-row' ?>">
            <?php if ($is_order_card && !$is_deleted): ?>
                <?php $oid_card = (string) $m['order_id']; $order = $orders_by_id[$oid_card] ?? $orderModel->getWithItems($oid_card); ?>
                <?php if ($order): ?>
                    <?php include __DIR__ . '/_receipt_card.php'; ?>
                <?php else: ?>
                    <div class="rounded-2xl border border-line bg-surface px-3 py-2 text-xs text-muted">Order unavailable</div>
                <?php endif; ?>
            <?php else: ?>
                <div class="msg-bubble max-w-[75vw] sm:max-w-[420px] rounded-2xl px-3.5 py-2 text-sm <?= $is_deleted ? 'border border-line bg-surface2 text-muted italic' : ($is_mine ? 'rounded-br-md bg-coffee text-white' : 'rounded-bl-md border border-line bg-surface text-ink') ?>">
                    <?php if ($is_deleted): ?>
                        <span class="text-xs">Message deleted</span>
                    <?php else: ?>
                        <?php if (!empty($m['reply_to_message_id'])):
                            $r_sender = ((string) ($m['reply_sender_id'] ?? '') === $user_id) ? ($my_name ?? 'You') : ($other_name ?? 'User');
                            $r_text = !empty($m['reply_is_deleted'])
                                ? 'Deleted message'
                                : (($m['reply_type'] ?? '') === 'image' ? (!empty($m['reply_body']) ? $m['reply_body'] : 'Photo') : ($m['reply_body'] ?? 'Message'));
                        ?>
                            <button type="button"
                                    class="reply-jump-btn mb-1.5 flex w-full items-center gap-2 rounded-xl px-2.5 py-1.5 text-left text-[11px] <?= $is_mine ? 'bg-black/20 text-white/90' : 'bg-surface2 text-muted border-l-2 border-accent' ?>"
                                    data-target-id="<?= (string) $m['reply_to_message_id'] ?>">
                                <?php if (empty($m['reply_is_deleted']) && ($m['reply_type'] ?? '') === 'image' && !empty($m['reply_image_url'])): ?>
                                    <img src="<?= htmlspecialchars($m['reply_image_url'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="h-7 w-7 shrink-0 rounded object-cover">
                                <?php endif; ?>
                                <span class="min-w-0 flex-1">
                                    <span class="block font-bold truncate"><?= htmlspecialchars($r_sender, ENT_QUOTES, 'UTF-8') ?></span>
                                    <span class="block truncate opacity-80"><?= htmlspecialchars($r_text, ENT_QUOTES, 'UTF-8') ?></span>
                                </span>
                            </button>
                        <?php endif; ?>

                        <?php if ($m['message_type'] === 'image' && !empty($m['image_url'])): ?>
                            <img src="<?= htmlspecialchars($m['image_url'], ENT_QUOTES, 'UTF-8') ?>" alt="" loading="lazy" decoding="async" class="lightbox-img max-h-64 max-w-full cursor-pointer rounded-xl object-cover">
                            <?php if (!empty($m['body'])): ?>
                                <p class="mt-1.5 whitespace-pre-wrap break-words"><?= higoffe_linkify_chat((string) $m['body']) ?></p>
                            <?php endif; ?>
                        <?php else: ?>
                            <p class="whitespace-pre-wrap break-words"><?= higoffe_linkify_chat((string) ($m['body'] ?? '')) ?></p>
                        <?php endif; ?>

                        <?php if ($time_label !== ''): ?>
                            <span class="mt-1 block text-[9px] opacity-60 <?= $is_mine ? 'text-right' : 'text-left' ?>"><?= htmlspecialchars($time_label, ENT_QUOTES, 'UTF-8') ?></span>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if (!$is_deleted): ?>
                <div class="msg-actions flex items-center gap-0.5 opacity-60 sm:opacity-0 sm:group-hover:opacity-100 focus-within:opacity-100 transition">
                    <button type="button" class="msg-react-trigger rounded-full p-1 text-muted hover:bg-surface2 hover:text-ink" title="React" data-message-id="<?= $mid ?>"><?php icon('face-smile', 'w-4 h-4'); ?></button>
                    <button type="button" class="msg-reply-btn rounded-full p-1 text-muted hover:bg-surface2 hover:text-ink" title="Reply" data-message-id="<?= $mid ?>"><?php icon('arrow-uturn-left', 'w-4 h-4'); ?></button>
                    <?php if (!empty($m['body']) && !$is_order_card): ?>
                        <button type="button" class="msg-copy-btn hidden sm:inline-flex rounded-full p-1 text-muted hover:bg-surface2 hover:text-ink" title="Copy" data-message-id="<?= $mid ?>"><?php icon('clipboard', 'w-4 h-4'); ?></button>
                    <?php endif; ?>
                    <?php if ($is_mine && !$is_order_card): ?>
                        <button type="button" class="msg-delete-btn rounded-full p-1 text-muted hover:bg-red-500/10 hover:text-red-500" title="Delete" data-message-id="<?= $mid ?>"><?php icon('trash', 'w-4 h-4'); ?></button>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="msg-reactions-row mt-0.5 flex flex-wrap gap-1 <?= $is_mine ? 'mr-9 justify-end' : 'ml-9 justify-start' ?> <?= empty($msg_reactions) ? 'hidden' : '' ?>" data-reactions-for="<?= $mid ?>">
        <?php foreach ($msg_reactions as $rx): ?>
            <button type="button"
                    class="reaction-chip inline-flex items-center gap-1 rounded-full border px-1.5 py-0.5 text-[11px] font-semibold transition <?= $rx['by_me'] ? 'border-accent bg-accent/15 text-accent' : 'border-line bg-surface text-muted' ?>"
                    data-message-id="<?= $mid ?>"
                    data-reaction="<?= htmlspecialchars($rx['type'], ENT_QUOTES, 'UTF-8') ?>">
                <span><?= $emoji_map[$rx['type']] ?? '👍' ?></span>
                <span><?= (int) $rx['count'] ?></span>
            </button>
        <?php endforeach; ?>
    </div>
</div>
