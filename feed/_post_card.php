<?php
// Partial — renders one feed post card.
// Expects $post, $comments_by_post, $images_by_post in scope.
$is_cafe_post  = !empty($post['cafe_id']);
$viewer_uid    = (string) ($_SESSION['user_id'] ?? '');
$viewer_role   = (string) ($_SESSION['role'] ?? '');
$is_guest_card = $viewer_uid === '';
$is_own_post   = !$is_guest_card && (string) $post['author_user_id'] === $viewer_uid;
$caption      = (string) ($post['caption'] ?? '');
$long_caption = mb_strlen($caption) > 220;
$is_liked     = !empty($post['liked_by_viewer']);
$is_saved     = !empty($post['saved_by_viewer']);
?>
<article class="feed-post-card rounded-2xl border border-line bg-surface p-4 transition-colors" data-post-id="<?= (string) $post['post_id'] ?>">
    <!-- Post Header -->
    <div class="flex items-start justify-between gap-3">
        <?php if ($is_cafe_post): ?>
            <a href="/cafes/view.php?id=<?= (string) $post['cafe_id'] ?>" class="flex min-w-0 items-center gap-2.5">
                <?php render_avatar($post['logo_url'] ?? null, $post['cafe_name'], 'w-10 h-10'); ?>
                <div class="min-w-0">
                    <p class="flex items-center gap-1 truncate text-sm font-bold text-ink">
                        <span class="truncate"><?= htmlspecialchars($post['cafe_name'], ENT_QUOTES, 'UTF-8') ?></span>
                        <?php icon('check-badge-solid', 'w-4 h-4 shrink-0 text-accent'); ?>
                    </p>
                    <p class="flex flex-wrap items-center gap-x-1 text-[11px] text-muted">
                        <span>Café &middot; <?= htmlspecialchars(time_ago($post['created_at']), ENT_QUOTES, 'UTF-8') ?></span>
                        <?php if (isset($post['distance_km'])): ?>
                            <span>&middot; <span class="font-semibold text-accent"><?= number_format((float) $post['distance_km'], 1) ?> km</span></span>
                        <?php endif; ?>
                    </p>
                </div>
            </a>
        <?php else: ?>
            <a href="/profile/view.php?id=<?= (string) $post['author_user_id'] ?>" class="flex min-w-0 items-center gap-2.5">
                <?php render_avatar($post['author_avatar_url'] ?? null, $post['author_name'], 'w-10 h-10'); ?>
                <div class="min-w-0">
                    <p class="truncate text-sm font-bold text-ink"><?= htmlspecialchars($post['author_name'], ENT_QUOTES, 'UTF-8') ?></p>
                    <p class="flex flex-wrap items-center gap-x-1 text-[11px] text-muted">
                        <?php if (!empty($post['tagged_cafe_name'])): ?>
                            <?php icon('map-pin-solid', 'w-3 h-3 text-accent'); ?>
                            <span>at <span class="font-semibold text-ink"><?= htmlspecialchars($post['tagged_cafe_name'], ENT_QUOTES, 'UTF-8') ?></span> &middot;</span>
                        <?php endif; ?>
                        <span><?= htmlspecialchars(time_ago($post['created_at']), ENT_QUOTES, 'UTF-8') ?></span>
                        <?php if (isset($post['distance_km'])): ?>
                            <span>&middot; <span class="font-semibold text-accent"><?= number_format((float) $post['distance_km'], 1) ?> km</span></span>
                        <?php endif; ?>
                        <?php if (($post['visibility'] ?? 'public') === 'cafe_only'): ?>
                            <span class="rounded-full bg-surface2 px-1.5 py-0.5 text-[9px] font-bold uppercase text-muted">Café only</span>
                        <?php endif; ?>
                    </p>
                </div>
            </a>
        <?php endif; ?>

        <div class="flex shrink-0 items-center gap-1">
            <?php if ($is_own_post): ?>
                <form method="post" action="/feed/delete_post.php" data-confirm="Delete this post?">
                    <input type="hidden" name="post_id" value="<?= (string) $post['post_id'] ?>">
                    <input type="hidden" name="return_to" value="/feed/index.php">
                    <button type="submit" aria-label="Delete post" class="rounded-full p-1.5 text-muted hover:bg-red-500/10 hover:text-red-500">
                        <?php icon('trash', 'w-4 h-4'); ?>
                    </button>
                </form>
            <?php elseif (!$is_guest_card): ?>
                <form method="post" action="/reports/submit.php" class="report-form" data-confirm="Report this post to moderators?">
                    <input type="hidden" name="target_type" value="post">
                    <input type="hidden" name="target_id" value="<?= (string) $post['post_id'] ?>">
                    <input type="hidden" name="return_to" value="/feed/index.php">
                    <input type="hidden" name="reason" value="Reported from feed" class="reason-input">
                    <button type="submit" aria-label="Report post" title="Report post" class="rounded-full p-1.5 text-muted hover:bg-surface2 hover:text-ink">
                        <?php icon('ellipsis-horizontal', 'w-5 h-5'); ?>
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <!-- Daily Brew & Sip Tags (outside media) -->
    <?php $is_sip_post = ($post['post_type'] ?? 'moment') === 'sip' && !empty($post['video_url']); ?>
    <?php if (!empty($post['brew_tag']) || $is_sip_post): ?>
        <div class="mt-2 flex flex-wrap items-center gap-1.5">
            <?php if (!empty($post['brew_tag'])): ?>
                <span class="inline-flex items-center gap-1 rounded-full bg-accent/15 px-2.5 py-0.5 text-[11px] font-bold text-accent">
                    <?php icon('sparkles', 'w-3 h-3'); ?> <?= htmlspecialchars($post['brew_tag'], ENT_QUOTES, 'UTF-8') ?>
                </span>
            <?php endif; ?>
            <?php if ($is_sip_post): ?>
                <?php $sip_dur = !empty($post['video_duration']) ? ' · ' . (int) $post['video_duration'] . 's' : ''; ?>
                <span class="inline-flex items-center gap-1 rounded-full bg-surface2 px-2.5 py-0.5 text-[11px] font-bold text-muted">
                    <?php icon('video-camera', 'w-3 h-3'); ?>
                    <span>Sip<?= htmlspecialchars($sip_dur, ENT_QUOTES, 'UTF-8') ?></span>
                </span>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- Post Caption -->
    <?php if ($caption !== ''): ?>
        <div class="mt-2.5 text-sm leading-relaxed text-ink">
            <?php if ($long_caption): ?>
                <p class="caption-short whitespace-pre-wrap"><?= htmlspecialchars(mb_substr($caption, 0, 220), ENT_QUOTES, 'UTF-8') ?>…
                    <button type="button" class="see-more-btn ml-1 text-xs font-bold text-accent hover:underline">See more</button>
                </p>
                <p class="caption-full hidden whitespace-pre-wrap"><?= htmlspecialchars($caption, ENT_QUOTES, 'UTF-8') ?>
                    <button type="button" class="see-less-btn ml-1 text-xs font-bold text-muted hover:underline">See less</button>
                </p>
            <?php elseif (!$is_guest_card): ?>
                <p class="whitespace-pre-wrap"><?= htmlspecialchars($caption, ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- Media & Tagged Product -->
    <?php render_post_media($post, $images_by_post[$post['post_id']] ?? []); ?>
    <?php render_product_chip($post); ?>

    <!-- Post Actions -->
    <div class="mt-3 flex items-center gap-2 border-t border-line pt-2.5 sm:gap-3">
        <button type="button"
                class="like-btn inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-bold transition hover:bg-surface2 <?= $is_liked ? 'text-accent' : 'text-muted' ?>"
                data-post-id="<?= (string) $post['post_id'] ?>">
            <span class="heart-outline <?= $is_liked ? 'hidden' : '' ?>"><?php icon('heart', 'w-[18px] h-[18px]'); ?></span>
            <span class="heart-solid <?= $is_liked ? '' : 'hidden' ?>"><?php icon('heart-solid', 'w-[18px] h-[18px]'); ?></span>
            <span class="like-count"><?= (int) $post['like_count'] ?></span>
        </button>

        <button type="button"
                class="comment-toggle inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-bold text-muted transition hover:bg-surface2 hover:text-ink"
                data-post-id="<?= (string) $post['post_id'] ?>">
            <?php icon('chat-bubble', 'w-[18px] h-[18px]'); ?>
            <span class="comment-count"><?= (int) $post['comment_count'] ?></span>
        </button>

        <button type="button"
                class="share-btn inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-bold text-muted transition hover:bg-surface2 hover:text-accent"
                data-post-id="<?= (string) $post['post_id'] ?>"
                aria-label="Share post">
            <?php icon('share', 'w-4 h-4'); ?>
            <span class="hidden sm:inline">Share</span>
        </button>

        <button type="button"
                class="save-btn inline-flex items-center gap-1 rounded-full px-2 py-1 text-xs font-bold transition hover:bg-surface2 <?= $is_saved ? 'text-accent' : 'text-muted hover:text-ink' ?>"
                data-post-id="<?= (string) $post['post_id'] ?>"
                aria-label="Save post"
                title="<?= $is_saved ? 'Saved' : 'Save post' ?>">
            <span class="bookmark-outline <?= $is_saved ? 'hidden' : '' ?>"><?php icon('bookmark', 'w-[18px] h-[18px]'); ?></span>
            <span class="bookmark-solid <?= $is_saved ? '' : 'hidden' ?>"><?php icon('bookmark-solid', 'w-[18px] h-[18px]'); ?></span>
        </button>

        <?php if ($is_cafe_post && $viewer_role === 'customer'): ?>
            <form method="post" action="/chat/start.php" class="ml-auto">
                <input type="hidden" name="cafe_id" value="<?= (string) $post['cafe_id'] ?>">
                <button type="submit" class="inline-flex items-center gap-1 rounded-full bg-coffee px-3.5 py-1.5 text-[11px] font-bold text-white hover:opacity-90">
                    <?php icon('chat-bubble', 'w-3.5 h-3.5'); ?> Inquire
                </button>
            </form>
        <?php elseif (!$is_cafe_post && !$is_own_post && !$is_guest_card): ?>
            <form method="post" action="/chat/start_peer.php" class="ml-auto">
                <input type="hidden" name="target_user_id" value="<?= (string) $post['author_user_id'] ?>">
                <button type="submit" class="inline-flex items-center gap-1 rounded-full border border-line px-3 py-1 text-[11px] font-bold text-muted hover:border-accent hover:text-accent">
                    <?php icon('chat-bubble', 'w-3 h-3'); ?> Message
                </button>
            </form>
        <?php endif; ?>
    </div>

    <!-- Comments -->
    <div class="comment-section mt-2.5 hidden border-t border-line pt-2.5" data-post-id="<?= (string) $post['post_id'] ?>">
        <div class="comment-list space-y-2" data-post-id="<?= (string) $post['post_id'] ?>">
            <?php foreach (($comments_by_post[$post['post_id']] ?? []) as $comment): ?>
                <div class="flex items-start gap-2">
                    <?php render_avatar($comment['commenter_avatar_url'] ?? null, $comment['commenter_name'], 'w-6 h-6'); ?>
                    <p class="rounded-xl bg-surface2 px-3 py-1.5 text-xs text-ink">
                        <span class="font-bold"><?= htmlspecialchars($comment['commenter_name'], ENT_QUOTES, 'UTF-8') ?></span>
                        <?= htmlspecialchars($comment['commenter_text'] ?? $comment['comment_text'], ENT_QUOTES, 'UTF-8') ?>
                    </p>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if ($is_guest_card): ?>
            <div class="mt-2.5 flex items-center justify-between rounded-xl border border-line bg-surface2 px-3 py-2 text-xs">
                <span class="text-muted">Sign in to comment.</span>
                <a href="/auth/login.php" class="rounded-full bg-accent px-3 py-1 font-bold text-white">Log in</a>
            </div>
        <?php else: ?>
        <form class="comment-form mt-2.5 flex items-center gap-2" data-post-id="<?= (string) $post['post_id'] ?>">
            <input type="text" placeholder="Add a comment…" maxlength="500"
                   class="comment-input flex-1 rounded-full border border-line bg-surface2 px-3.5 py-2 text-xs text-ink placeholder:text-muted focus:border-accent focus:outline-none">
            <button type="submit" aria-label="Send comment" class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-accent text-white hover:opacity-90">
                <?php icon('paper-airplane', 'w-4 h-4'); ?>
            </button>
        </form>
        <?php endif; ?>
    </div>
</article>
