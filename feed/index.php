<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/Post.php';
require_once __DIR__ . '/../models/PostImage.php';
require_once __DIR__ . '/../models/PostComment.php';
require_once __DIR__ . '/../models/Cafe.php';
require_once __DIR__ . '/../models/Product.php';
require_once __DIR__ . '/../models/UserFollow.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/components.php';

$pdo = (new Database())->connect();

$cafeModel = new Cafe($pdo);

$lat = isset($_GET['lat']) && is_numeric($_GET['lat']) ? (float) $_GET['lat'] : null;
$lng = isset($_GET['lng']) && is_numeric($_GET['lng']) ? (float) $_GET['lng'] : null;

$is_nearby = false;
if ($lat !== null && $lng !== null) {
    $nearby_cafes = $cafeModel->getNearby($lat, $lng, 10);
    if (!empty($nearby_cafes)) {
        $display_cafes = $nearby_cafes;
        $is_nearby = true;
    } else {
        $display_cafes = array_slice($cafeModel->getAll($lat, $lng), 0, 10);
    }
} else {
    $display_cafes = array_slice($cafeModel->getAll(), 0, 10);
}

$productModel = new Product($pdo);
$trending = $productModel->getTrending(10);

$userFollowModel = new UserFollow($pdo);
$suggested_users = $userFollowModel->getSuggestions((int) $_SESSION['user_id'], 5);

$postModel = new Post($pdo);
$posts = $postModel->getFeed((int) $_SESSION['user_id']);

$commentModel = new PostComment($pdo);
$comments_by_post = [];
foreach ($posts as $post) {
    $comments_by_post[$post['post_id']] = $commentModel->getForPost((int) $post['post_id']);
}

$postImageModel = new PostImage($pdo);
$images_by_post = $postImageModel->getForPosts(array_column($posts, 'post_id'));

$categories = [
    ['label' => 'Coffee',   'icon' => 'storefront',   'q' => 'coffee'],
    ['label' => 'Milk Tea', 'icon' => 'beaker',       'q' => 'milk tea'],
    ['label' => 'Pastries', 'icon' => 'cake',         'q' => 'pastry'],
    ['label' => 'Matcha',   'icon' => 'sparkles',     'q' => 'matcha'],
    ['label' => 'Frappe',   'icon' => 'fire',         'q' => 'frappe'],
    ['label' => 'Study',    'icon' => 'academic-cap', 'q' => 'study'],
];

$wants_location = true;
require_once __DIR__ . '/../includes/header.php';
?>

<div class="mx-auto max-w-6xl px-4 pb-24 pt-3 lg:grid lg:grid-cols-[minmax(0,1fr)_320px] xl:grid-cols-[minmax(0,1fr)_340px] lg:gap-7 lg:px-6 lg:pt-6 lg:pb-12">
<div class="min-w-0">

    <!-- Mobile search -->
    <div class="pb-2 lg:hidden">
        <?php render_search_bar('/cafes/discover.php', 'Search cafés, drinks, and posts…'); ?>
    </div>

    <!-- Compact Category Chips -->
    <div class="no-scrollbar flex items-center gap-2 overflow-x-auto pb-1">
        <?php foreach ($categories as $cat): ?>
            <a href="/cafes/discover.php?q=<?= urlencode($cat['q']) ?>"
               class="inline-flex shrink-0 items-center gap-1.5 rounded-full border border-stone-200 bg-white px-3.5 py-2 text-xs font-bold text-stone-700 shadow-sm transition hover:border-accent hover:text-accent">
                <?php icon($cat['icon'], 'w-4 h-4 text-coffee'); ?>
                <span><?= htmlspecialchars($cat['label'], ENT_QUOTES, 'UTF-8') ?></span>
            </a>
        <?php endforeach; ?>
    </div>

    <!-- Mobile Discovery Rails -->
    <?php if (!empty($display_cafes)): ?>
        <section id="feed-cafe-rail" class="mt-4 lg:hidden">
            <div class="mb-2 flex items-center justify-between">
                <h2 class="text-sm font-extrabold text-stone-900"><?= $is_nearby ? 'Cafés near you' : 'Popular cafés' ?></h2>
                <a href="/cafes/discover.php" class="text-xs font-bold text-accent">See all</a>
            </div>
            <div class="no-scrollbar -mx-4 flex gap-3 overflow-x-auto px-4">
                <?php foreach ($display_cafes as $cafe): ?>
                    <?php render_cafe_card_h($cafe); ?>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if (!empty($trending)): ?>
        <section id="feed-trending-rail" class="mt-4 lg:hidden">
            <h2 class="mb-2 text-sm font-extrabold text-stone-900">Trending drinks</h2>
            <div class="no-scrollbar -mx-4 flex gap-3 overflow-x-auto px-4">
                <?php foreach ($trending as $product): ?>
                    <?php render_drink_card($product); ?>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <!-- Social Feed -->
    <section class="mt-5">
        <div class="mb-3 flex items-center justify-between gap-2">
            <h1 class="text-base font-extrabold text-stone-900 sm:text-lg">Café moments</h1>
            <a href="/feed/create_post.php"
               class="inline-flex items-center gap-1 rounded-full bg-accent px-3.5 py-1.5 text-xs font-bold text-white shadow-sm hover:opacity-95">
                <?php icon('plus', 'w-3.5 h-3.5'); ?> Share a moment
            </a>
        </div>

        <?php if (empty($posts)): ?>
            <?php render_empty_state('storefront', 'No posts yet', 'Follow cafés and people from Explore, or share your first café moment.'); ?>
        <?php else: ?>
            <div class="space-y-3.5">
                <?php foreach ($posts as $post):
                    $is_cafe_post = !empty($post['cafe_id']);
                    $is_own_post  = (int) $post['author_user_id'] === (int) $_SESSION['user_id'];
                    $caption      = (string) ($post['caption'] ?? '');
                    $long_caption = mb_strlen($caption) > 220;
                ?>
                    <article class="rounded-2xl border border-stone-100 bg-white p-4 shadow-sm">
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
                                <?php foreach ($comments_by_post[$post['post_id']] as $comment): ?>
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
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

</div><!-- /main feed -->

<!-- Discovery Sidebar (Desktop Sticky) -->
<aside class="hidden space-y-4 self-start lg:sticky lg:top-6 lg:block">
    <?php render_search_bar('/cafes/discover.php', 'Search cafés, drinks, and posts…'); ?>

    <?php if (!empty($display_cafes)): ?>
        <div class="rounded-2xl border border-stone-100 bg-white p-4 shadow-sm">
            <div class="mb-3 flex items-center justify-between">
                <h2 class="text-sm font-extrabold text-stone-900"><?= $is_nearby ? 'Cafés near you' : 'Popular cafés' ?></h2>
                <a href="/cafes/discover.php" class="text-xs font-bold text-accent hover:underline">See all</a>
            </div>
            <div class="space-y-2">
                <?php foreach (array_slice($display_cafes, 0, 5) as $cafe): ?>
                    <a href="/cafes/view.php?id=<?= (int) $cafe['cafe_id'] ?>" class="flex items-center gap-2.5 rounded-xl p-1.5 transition hover:bg-cream">
                        <?php render_avatar($cafe['logo_url'] ?? ($cafe['cover_url'] ?? null), $cafe['cafe_name'], 'w-10 h-10'); ?>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-xs font-bold text-stone-900"><?= htmlspecialchars($cafe['cafe_name'], ENT_QUOTES, 'UTF-8') ?></p>
                            <p class="flex items-center gap-1.5 text-[11px] text-stone-400">
                                <?php if (!empty($cafe['rating_count'])): ?>
                                    <span class="flex items-center gap-0.5 font-bold text-stone-600"><?php icon('star-solid', 'w-3 h-3 text-amber-400'); ?><?= number_format((float) $cafe['rating_avg'], 1) ?></span>
                                <?php endif; ?>
                                <?php if (isset($cafe['distance_km'])): ?>
                                    <span class="font-semibold text-accent"><?= number_format((float) $cafe['distance_km'], 1) ?> km</span>
                                <?php endif; ?>
                            </p>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!empty($trending)): ?>
        <div class="rounded-2xl border border-stone-100 bg-white p-4 shadow-sm">
            <h2 class="mb-3 text-sm font-extrabold text-stone-900">Trending drinks</h2>
            <div class="space-y-2">
                <?php foreach (array_slice($trending, 0, 5) as $product): ?>
                    <a href="/cafes/view.php?id=<?= (int) $product['cafe_id'] ?>" class="flex items-center gap-2.5 rounded-xl p-1.5 transition hover:bg-cream">
                        <div class="h-10 w-10 shrink-0 overflow-hidden rounded-xl bg-stone-100">
                            <?php if (!empty($product['image_url'])): ?>
                                <img src="<?= htmlspecialchars($product['image_url'], ENT_QUOTES, 'UTF-8') ?>" alt="" loading="lazy" decoding="async" class="h-full w-full object-cover">
                            <?php else: ?>
                                <div class="flex h-full w-full items-center justify-center text-stone-400"><?php icon('beaker', 'w-5 h-5'); ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-xs font-bold text-stone-900"><?= htmlspecialchars($product['product_name'], ENT_QUOTES, 'UTF-8') ?></p>
                            <p class="truncate text-[11px] text-stone-400"><?= htmlspecialchars($product['cafe_name'] ?? '', ENT_QUOTES, 'UTF-8') ?></p>
                        </div>
                        <span class="shrink-0 text-xs font-black text-coffee">&#8369;<?= number_format((float) $product['base_price'], 2) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!empty($suggested_users)): ?>
        <div class="rounded-2xl border border-stone-100 bg-white p-4 shadow-sm">
            <h2 class="mb-3 text-sm font-extrabold text-stone-900">Suggested to follow</h2>
            <div class="space-y-2">
                <?php foreach ($suggested_users as $su): ?>
                    <a href="/profile/view.php?id=<?= (int) $su['user_id'] ?>" class="flex items-center gap-2.5 rounded-xl p-1.5 transition hover:bg-cream">
                        <?php render_avatar($su['avatar_url'] ?? null, $su['full_name'], 'w-10 h-10'); ?>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-xs font-bold text-stone-900"><?= htmlspecialchars($su['full_name'], ENT_QUOTES, 'UTF-8') ?></p>
                            <p class="text-[11px] text-stone-400"><?= (int) $su['follower_count'] ?> follower<?= (int) $su['follower_count'] === 1 ? '' : 's' ?></p>
                        </div>
                        <span class="shrink-0 rounded-full border border-coffee/30 px-2.5 py-1 text-[11px] font-bold text-coffee">View</span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</aside>

</div><!-- /desktop grid -->

<script>
document.querySelectorAll('.see-more-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
        const box = btn.closest('div');
        box.querySelector('.caption-short').classList.add('hidden');
        box.querySelector('.caption-full').classList.remove('hidden');
    });
});
document.querySelectorAll('.see-less-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
        const box = btn.closest('div');
        box.querySelector('.caption-full').classList.add('hidden');
        box.querySelector('.caption-short').classList.remove('hidden');
    });
});

document.querySelectorAll('.share-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
        const url = window.location.origin + '/feed/post.php?id=' + btn.dataset.postId;
        navigator.clipboard.writeText(url).then(function () {
            window.higoffeToast('Link copied!');
        }, function () {
            window.higoffeToast('Could not copy the link.', 'error');
        });
    });
});

document.querySelectorAll('.comment-toggle').forEach(function (btn) {
    btn.addEventListener('click', function () {
        const section = document.querySelector('.comment-section[data-post-id="' + btn.dataset.postId + '"]');
        section.classList.toggle('hidden');
        if (!section.classList.contains('hidden')) {
            section.querySelector('.comment-input').focus();
        }
    });
});

document.querySelectorAll('.like-btn').forEach(function (btn) {
    btn.addEventListener('click', async function () {
        const res = await fetch('/feed/like.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'post_id=' + encodeURIComponent(btn.dataset.postId)
        });
        const data = await res.json();
        btn.querySelector('.like-count').textContent = data.like_count;
        btn.classList.toggle('text-accent', data.liked);
        btn.classList.toggle('text-stone-500', !data.liked);
        btn.querySelector('.heart-outline').classList.toggle('hidden', data.liked);
        btn.querySelector('.heart-solid').classList.toggle('hidden', !data.liked);
    });
});

document.querySelectorAll('.comment-form').forEach(function (form) {
    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        const input = form.querySelector('.comment-input');
        const text = input.value.trim();
        if (!text) return;

        const res = await fetch('/feed/comment.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'post_id=' + encodeURIComponent(form.dataset.postId) + '&comment_text=' + encodeURIComponent(text)
        });
        const data = await res.json();
        if (data.success) {
            const list = document.querySelector('.comment-list[data-post-id="' + form.dataset.postId + '"]');
            const row = document.createElement('div');
            row.className = 'flex items-start gap-2';

            if (data.commenter_avatar_url) {
                const img = document.createElement('img');
                img.src = data.commenter_avatar_url;
                img.loading = 'lazy';
                img.decoding = 'async';
                img.className = 'w-6 h-6 shrink-0 rounded-full object-cover';
                row.appendChild(img);
            } else {
                const initial = document.createElement('div');
                initial.className = 'w-6 h-6 shrink-0 rounded-full bg-coffee/10 flex items-center justify-center text-[11px] font-bold text-coffee';
                initial.textContent = (data.commenter_name || '?').trim().charAt(0).toUpperCase();
                row.appendChild(initial);
            }

            const p = document.createElement('p');
            p.className = 'rounded-xl bg-cream px-3 py-1.5 text-xs text-stone-700';
            const strong = document.createElement('span');
            strong.className = 'font-bold text-stone-900';
            strong.textContent = data.commenter_name + ' ';
            p.appendChild(strong);
            p.appendChild(document.createTextNode(text));
            row.appendChild(p);

            list.appendChild(row);
            input.value = '';
        }
    });
});
</script>
<script src="/includes/location.js"></script>
<script>
function higoffeRunFeedTour() {
    if (!window.HigoffeTour || !window.HigoffeTour.isDone('shell')) return;
    window.HigoffeTour.run('feed', [
        { selector: '#feed-cafe-rail', title: 'Cafés', description: 'Browse cafés near you, or the most popular ones.' },
        { selector: '#feed-trending-rail', title: 'Trending drinks', description: 'The most-ordered drinks across all cafés right now.' },
        { selector: '.like-btn', title: 'Like a post', description: 'Tap the heart to like a café moment.' },
        { selector: '.comment-toggle', title: 'Comment', description: 'Reply to a post — the author gets notified.' },
        { selector: '.share-btn', title: 'Share', description: 'Copy a direct link to this post.' }
    ]);
}
document.addEventListener('DOMContentLoaded', higoffeRunFeedTour);
document.addEventListener('turbo:load', higoffeRunFeedTour);
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
