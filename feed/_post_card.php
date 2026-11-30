<?php
// Partial — renders one feed post card.
// Expects $post, $comments_by_post, $images_by_post in scope.
$is_cafe_post = !empty($post['cafe_id']);
$is_own_post  = (int) $post['author_user_id'] === (int) $_SESSION['user_id'];
$caption      = (string) ($post['caption'] ?? '');
$long_caption = mb_strlen($caption) > 220;
?>
<article class="feed-post-card rounded-2xl border border-stone-100 bg-white p-4 shadow-sm" data-post-id="<?= (int) $post['post_id'] ?>">
    <!-- Post Header -->
    <div class="flex items-start justify-between gap-3">
        <?php if ($is_cafe_post): ?>
            <a href="/cafes/view.php?id=<?= (int) $post['cafe_id'] ?>" class="flex min-w-0 items-center gap-2.5">
                <?php render_avatar($post['logo_url'] ?? null, $post['cafe_name'], 'w-10 h-10'); ?>
                <div class="min-w-0">
                    <p class="flex items-center gap-1 truncate text-sm font-bold text-stone-900">
                        <span class="truncate"><?= htmlspecialchars($post['cafe_name'], ENT_QUOTES, 'UTF-8') ?></span>
                        <?php icon('check-badge-solid', 'w-4 h-4 shrink-0 text-accent'); ?>
                    </p>
                    <p class="text-[11px] text-stone-400">Café &middot; <?= htmlspecialchars(time_ago($post['created_at']), ENT_QUOTES, 'UTF-8') ?></p>
                </div>
            </a>
        <?php else: ?>
            <a href="/profile/view.php?id=<?= (int) $post['author_user_id'] ?>" class="flex min-w-0 items-center gap-2.5">
                <?php render_avatar($post['author_avatar_url'] ?? null, $post['author_name'], 'w-10 h-10'); ?>
                <div class="min-w-0">
                    <p class="truncate text-sm font-bold text-stone-900"><?= htmlspecialchars($post['author_name'], ENT_QUOTES, 'UTF-8') ?></p>
                    <p class="flex flex-wrap items-center gap-x-1 text-[11px] text-stone-400">
                        <?php if (!empty($post['tagged_cafe_name'])): ?>
                            <?php icon('map-pin-solid', 'w-3 h-3 text-accent'); ?>
                            <span>at <span class="font-semibold text-stone-600"><?= htmlspecialchars($post['tagged_cafe_name'], ENT_QUOTES, 'UTF-8') ?></span> &middot;</span>
                        <?php endif; ?>
                        <span><?= htmlspecialchars(time_ago($post['created_at']), ENT_QUOTES, 'UTF-8') ?></span>
                        <?php if (($post['visibility'] ?? 'public') === 'cafe_only'): ?>
                            <span class="rounded-full bg-stone-100 px-1.5 py-0.5 text-[9px] font-bold uppercase text-stone-500">Café only</span>
                        <?php endif; ?>
                    </p>
                </div>
            </a>
        <?php endif; ?>

        <div class="flex shrink-0 items-center gap-1">
            <?php if ($is_own_post): ?>
                <form method="post" action="/feed/delete_post.php" data-confirm="Delete this post?">
                    <input type="hidden" name="post_id" value="<?= (int) $post['post_id'] ?>">
                    <input type="hidden" name="return_to" value="/feed/index.php">
                    <button type="submit" aria-label="Delete post" class="rounded-full p-1.5 text-stone-300 hover:bg-red-50 hover:text-red-500">
                        <?php icon('trash', 'w-4 h-4'); ?>
                    </button>
                </form>
            <?php else: ?>
                <form method="post" action="/reports/submit.php" class="report-form">
                    <input type="hidden" name="target_type" value="post">
                    <input type="hidden" name="target_id" value="<?= (int) $post['post_id'] ?>">
                    <input type="hidden" name="return_to" value="/feed/index.php">
                    <input type="hidden" name="reason" class="reason-input">
                    <button type="submit" aria-label="Report post" class="rounded-full p-1.5 text-stone-300 hover:bg-stone-100 hover:text-stone-600">
                        <?php icon('ellipsis-vertical', 'w-5 h-5'); ?>
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <!-- Post Caption (with See more toggle for long text) -->
    <?php if ($caption !== ''): ?>
        <div class="mt-2.5 text-sm leading-relaxed text-stone-800">
            <?php if ($long_caption): ?>
                <p class="caption-short whitespace-pre-wrap"><?= htmlspecialchars(mb_substr($caption, 0, 220), ENT_QUOTES, 'UTF-8') ?>…
                    <button type="button" class="see-more-btn ml-1 text-xs font-bold text-coffee hover:underline">See more</button>
                </p>
                <p class="caption-full hidden whitespace-pre-wrap"><?= htmlspecialchars($caption, ENT_QUOTES, 'UTF-8') ?>
                    <button type="button" class="see-less-btn ml-1 text-xs font-bold text-stone-400 hover:underline">See less</button>
                </p>
            <?php else: ?>
                <p class="whitespace-pre-wrap"><?= htmlspecialchars($caption, ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- Media & Tagged Product -->
    <?php render_post_media($post, $images_by_post[$post['post_id']] ?? []); ?>
    <?php render_product_chip($post); ?>

    <!-- Post Footer -->
    <div class="mt-3 flex items-center gap-4 border-t border-stone-100 pt-2.5">
        <button type="button"
                class="like-btn inline-flex items-center gap-1.5 rounded-full px-2 py-1 text-xs font-bold transition hover:bg-cream <?= $post['liked_by_viewer'] ? 'text-accent' : 'text-stone-500' ?>"
                data-post-id="<?= (int) $post['post_id'] ?>">
            <span class="heart-outline <?= $post['liked_by_viewer'] ? 'hidden' : '' ?>"><?php icon('heart', 'w-[18px] h-[18px]'); ?></span>
            <span class="heart-solid <?= $post['liked_by_viewer'] ? '' : 'hidden' ?>"><?php icon('heart-solid', 'w-[18px] h-[18px]'); ?></span>
            <span class="like-count"><?= (int) $post['like_count'] ?></span>
        </button>

        <button type="button"
                class="comment-toggle inline-flex items-center gap-1.5 rounded-full px-2 py-1 text-xs font-bold text-stone-500 transition hover:bg-cream"
                data-post-id="<?= (int) $post['post_id'] ?>">
            <?php icon('chat-bubble', 'w-[18px] h-[18px]'); ?>
            <span><?= (int) $post['comment_count'] ?></span>
        </button>

        <button type="button"
                class="share-btn inline-flex items-center gap-1 rounded-full px-2 py-1 text-xs font-bold text-stone-500 transition hover:bg-cream hover:text-accent"
                data-post-id="<?= (int) $post['post_id'] ?>"
                aria-label="Copy link to post">
            <?php icon('link', 'w-4 h-4'); ?>
            <span class="hidden sm:inline">Share</span>
        </button>

        <?php if ($is_cafe_post && $_SESSION['role'] === 'customer'): ?>
            <form method="post" action="/chat/start.php" class="ml-auto">
                <input type="hidden" name="cafe_id" value="<?= (int) $post['cafe_id'] ?>">
                <button type="submit" class="inline-flex items-center gap-1 rounded-full bg-coffee px-3.5 py-1.5 text-[11px] font-bold text-white hover:opacity-90">
                    <?php icon('chat-bubble', 'w-3.5 h-3.5'); ?> Inquire
                </button>
            </form>
        <?php elseif (!$is_cafe_post && !$is_own_post): ?>
            <form method="post" action="/chat/start_peer.php" class="ml-auto">
                <input type="hidden" name="target_user_id" value="<?= (int) $post['author_user_id'] ?>">
                <button type="submit" class="inline-flex items-center gap-1 rounded-full border border-stone-200 px-3 py-1 text-[11px] font-bold text-stone-600 hover:border-coffee hover:text-coffee">
                    <?php icon('chat-bubble', 'w-3 h-3'); ?> Message
                </button>
            </form>
        <?php endif; ?>
    </div>

    <!-- Comments -->
    <div class="comment-section mt-2 hidden border-t border-stone-100 pt-2.5" data-post-id="<?= (int) $post['post_id'] ?>">
        <div class="comment-list space-y-2" data-post-id="<?= (int) $post['post_id'] ?>">
            <?php foreach (($comments_by_post[$post['post_id']] ?? []) as $comment): ?>
                <div class="flex items-start gap-2">
                    <?php render_avatar($comment['commenter_avatar_url'] ?? null, $comment['commenter_name'], 'w-6 h-6'); ?>
                    <p class="rounded-xl bg-cream px-3 py-1.5 text-xs text-stone-700">
                        <span class="font-bold text-stone-900"><?= htmlspecialchars($comment['commenter_name'], ENT_QUOTES, 'UTF-8') ?></span>
                        <?= htmlspecialchars($comment['comment_text'], ENT_QUOTES, 'UTF-8') ?>
                    </p>
                </div>
            <?php endforeach; ?>
        </div>
        <form class="comment-form mt-2.5 flex items-center gap-2" data-post-id="<?= (int) $post['post_id'] ?>">
            <input type="text" placeholder="Add a comment…" maxlength="500"
                   class="comment-input flex-1 rounded-full border border-stone-200 bg-cream px-3.5 py-2 text-xs focus:border-coffee focus:outline-none">
            <button type="submit" aria-label="Send comment" class="flex h-8 w-8 items-center justify-center rounded-full bg-accent text-white hover:opacity-90">
                <?php icon('paper-airplane', 'w-4 h-4'); ?>
            </button>
        </form>
    </div>
</article>
