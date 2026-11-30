<?php
// Partial include — renders one message bubble with sender avatar grouping,
// quoted reply context, reactions, and hover/tap interaction toolbar.
// Expects $m, $user_id, $orderModel, $my_avatar, $my_name, $other_avatar,
// $other_name, $reactions_by_msg, and $prev_sender_id in scope.
require_once __DIR__ . '/../includes/icons.php';
require_once __DIR__ . '/../includes/components.php';

if ($m['message_type'] === 'system') {
    $prev_sender_id = null;
    ?>
    <p class="py-0.5 text-center text-[11px] italic text-stone-400" data-message-id="<?= (int) $m['message_id'] ?>"><?= htmlspecialchars($m['body'] ?? '', ENT_QUOTES, 'UTF-8') ?></p>
    <?php
    return;
}

$mid        = (int) $m['message_id'];
$sender_id  = (int) $m['sender_user_id'];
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
?>
<div id="msg-<?= $mid ?>"
     class="msg-row group flex flex-col <?= $is_mine ? 'items-end' : 'items-start' ?> <?= $show_avatar ? 'mt-2' : 'mt-0.5' ?>"
     data-message-id="<?= $mid ?>"
     data-sender-id="<?= $sender_id ?>"
     data-sender-name="<?= htmlspecialchars($sender_name, ENT_QUOTES, 'UTF-8') ?>"
     data-msg-type="<?= htmlspecialchars($m['message_type'], ENT_QUOTES, 'UTF-8') ?>"
     data-msg-body="<?= htmlspecialchars($m['body'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
     data-msg-image="<?= htmlspecialchars($m['image_url'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
     data-deleted="<?= $is_deleted ? '1' : '0' ?>"
     data-mine="<?= $is_mine ? '1' : '0' ?>">

    <div class="flex max-w-full items-end gap-2 <?= $is_mine ? 'flex-row-reverse' : 'flex-row' ?>">
        <!-- Sender Avatar (shown on first message of each sender group, including image-only messages) -->
        <?php if ($show_avatar): ?>
            <div class="shrink-0">
                <?php render_avatar($sender_avatar, $sender_name, 'w-7 h-7'); ?>
            </div>
        <?php else: ?>
            <div class="w-7 shrink-0"></div>
        <?php endif; ?>

        <!-- Bubble + Action Toolbar wrapper -->
        <div class="flex items-center gap-1.5 <?= $is_mine ? 'flex-row-reverse' : 'flex-row' ?>">
            <div class="msg-bubble max-w-[75vw] sm:max-w-[420px] rounded-2xl px-3 py-2 text-sm shadow-sm <?= $is_deleted ? 'border border-stone-200 bg-stone-50 text-stone-400 italic' : ($is_mine ? 'rounded-br-md bg-coffee text-white' : 'rounded-bl-md border border-stone-200 bg-white text-stone-800') ?>">
                <?php if ($is_deleted): ?>
                    <span class="text-xs">Message deleted</span>
                <?php else: ?>
                    <?php if (!empty($m['reply_to_message_id'])):
                        $r_sender = ((int) ($m['reply_sender_id'] ?? 0) === $user_id) ? ($my_name ?? 'You') : ($other_name ?? 'User');
                        $r_text = !empty($m['reply_is_deleted'])
                            ? 'Deleted message'
                            : (($m['reply_type'] ?? '') === 'image' ? (!empty($m['reply_body']) ? $m['reply_body'] : 'Photo') : ($m['reply_body'] ?? 'Message'));
                    ?>
                        <button type="button"
                                class="reply-jump-btn mb-1.5 flex w-full items-center gap-2 rounded-xl px-2.5 py-1.5 text-left text-[11px] <?= $is_mine ? 'bg-black/15 text-white/90' : 'bg-cream text-stone-600 border-l-2 border-accent' ?>"
                                data-target-id="<?= (int) $m['reply_to_message_id'] ?>">
                            <?php if (empty($m['reply_is_deleted']) && ($m['reply_type'] ?? '') === 'image' && !empty($m['reply_image_url'])): ?>
                                <img src="<?= htmlspecialchars($m['reply_image_url'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="h-7 w-7 shrink-0 rounded object-cover">
                            <?php endif; ?>
                            <span class="min-w-0 flex-1">
                                <span class="block font-bold truncate"><?= htmlspecialchars($r_sender, ENT_QUOTES, 'UTF-8') ?></span>
                                <span class="block truncate opacity-80"><?= htmlspecialchars($r_text, ENT_QUOTES, 'UTF-8') ?></span>
                            </span>
                        </button>
                    <?php endif; ?>

                    <?php if ($m['message_type'] === 'order_card' && $m['order_id']): ?>
                        <?php $order = $orderModel->getById((int) $m['order_id']); ?>
                        <?php if ($order): ?>
                            <p class="flex items-center gap-1.5 font-bold"><?php icon('shopping-bag', 'w-4 h-4'); ?> Order card — &#8369;<?= number_format((float) $order['total_amount'], 2) ?></p>
                            <p class="text-xs opacity-75">Status: <?= htmlspecialchars($order['status_label'], ENT_QUOTES, 'UTF-8') ?></p>
                            <a href="/orders/view.php?id=<?= (int) $order['order_id'] ?>" class="text-xs font-semibold underline">View / respond</a>
                        <?php endif; ?>
                    <?php elseif ($m['message_type'] === 'image' && !empty($m['image_url'])): ?>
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

            <!-- Compact Interaction Toolbar (hover on desktop, tap button on mobile) -->
            <?php if (!$is_deleted): ?>
                <div class="msg-actions flex items-center gap-0.5 opacity-60 sm:opacity-0 sm:group-hover:opacity-100 focus-within:opacity-100 transition">
                    <button type="button" class="msg-react-trigger rounded-full p-1 text-xs text-stone-400 hover:bg-stone-100 hover:text-stone-700" title="React" data-message-id="<?= $mid ?>">😊</button>
                    <button type="button" class="msg-reply-btn rounded-full p-1 text-xs text-stone-400 hover:bg-stone-100 hover:text-stone-700" title="Reply" data-message-id="<?= $mid ?>">↩</button>
                    <?php if (!empty($m['body'])): ?>
                        <button type="button" class="msg-copy-btn hidden sm:inline-flex rounded-full p-1 text-[11px] text-stone-400 hover:bg-stone-100 hover:text-stone-700" title="Copy" data-message-id="<?= $mid ?>">⧉</button>
                    <?php endif; ?>
                    <?php if ($is_mine && $m['message_type'] !== 'order_card'): ?>
                        <button type="button" class="msg-delete-btn rounded-full p-1 text-[11px] text-stone-400 hover:bg-red-50 hover:text-red-500" title="Delete" data-message-id="<?= $mid ?>">🗑</button>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Reactions row -->
    <div class="msg-reactions-row mt-0.5 flex flex-wrap gap-1 <?= $is_mine ? 'mr-9 justify-end' : 'ml-9 justify-start' ?> <?= empty($msg_reactions) ? 'hidden' : '' ?>" data-reactions-for="<?= $mid ?>">
        <?php foreach ($msg_reactions as $rx): ?>
            <button type="button"
                    class="reaction-chip inline-flex items-center gap-1 rounded-full border px-1.5 py-0.5 text-[11px] font-semibold transition <?= $rx['by_me'] ? 'border-accent bg-accent/10 text-coffee-dark' : 'border-stone-200 bg-white text-stone-600' ?>"
                    data-message-id="<?= $mid ?>"
                    data-reaction="<?= htmlspecialchars($rx['type'], ENT_QUOTES, 'UTF-8') ?>">
                <span><?= $emoji_map[$rx['type']] ?? '👍' ?></span>
                <span><?= (int) $rx['count'] ?></span>
            </button>
        <?php endforeach; ?>
    </div>
</div>
