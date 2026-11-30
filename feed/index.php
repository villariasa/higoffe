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
$posts = $postModel->getDiscoveryFeed((int) $_SESSION['user_id'], 25);

$commentModel = new PostComment($pdo);
$comments_by_post = $commentModel->getForPosts(array_column($posts, 'post_id'));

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
    <section id="feed-top" class="mt-5">
        <div class="mb-3 flex items-center justify-between gap-2">
            <h1 class="text-base font-extrabold text-stone-900 sm:text-lg">Café moments</h1>
            <div class="flex items-center gap-2">
                <button type="button" id="feed-refresh-btn"
                        class="inline-flex items-center gap-1 rounded-full border border-stone-200 bg-white px-3 py-1.5 text-xs font-bold text-stone-600 shadow-sm hover:border-coffee hover:text-coffee disabled:opacity-50"
                        title="Load fresh posts">
                    <span>&#x21bb;</span>
                    <span>Refresh</span>
                </button>
                <a href="/feed/create_post.php"
                   class="inline-flex items-center gap-1 rounded-full bg-accent px-3.5 py-1.5 text-xs font-bold text-white shadow-sm hover:opacity-95">
                    <?php icon('plus', 'w-3.5 h-3.5'); ?> Share a moment
                </a>
            </div>
        </div>

        <div id="feed-posts-container" class="space-y-3.5 transition-opacity duration-200">
            <?php if (empty($posts)): ?>
                <?php render_empty_state('storefront', 'No posts yet', 'Follow cafés and people from Explore, or share your first café moment.'); ?>
            <?php else: ?>
                <?php foreach ($posts as $post): ?>
                    <?php include __DIR__ . '/_post_card.php'; ?>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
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

<!-- Floating Back to top + Refresh Feed Pill -->
<button type="button" id="feed-back-to-top"
        class="hidden fixed bottom-20 right-4 z-40 items-center gap-1.5 rounded-full bg-coffee-dark px-4 py-2.5 text-xs font-bold text-white shadow-xl transition hover:bg-coffee active:scale-95 lg:bottom-6 lg:right-8">
    <span>&uarr;</span>
    <span>Back to top &middot; Refresh</span>
</button>

<script>
(function () {
    const container  = document.getElementById('feed-posts-container');
    const refreshBtn = document.getElementById('feed-refresh-btn');
    const topBtn     = document.getElementById('feed-back-to-top');
    const feedTop    = document.getElementById('feed-top');
    if (!container) return;

    let isRefreshing = false;

    async function refreshPosts(scrollTop) {
        if (isRefreshing) return;
        isRefreshing = true;
        if (refreshBtn) refreshBtn.disabled = true;
        if (topBtn) topBtn.disabled = true;

        if (scrollTop && feedTop) {
            feedTop.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }

        const currentIds = Array.from(container.querySelectorAll('.feed-post-card'))
            .map(el => el.dataset.postId)
            .filter(Boolean)
            .join(',');

        container.style.opacity = '0.55';
        try {
            const res = await fetch('/feed/refresh_fragment.php?exclude=' + encodeURIComponent(currentIds), { cache: 'no-store' });
            if (res.ok) {
                container.innerHTML = await res.text();
                document.dispatchEvent(new Event('turbo:load'));
                window.higoffeToast && window.higoffeToast('Feed refreshed', 'success');
            }
        } catch (err) {
            window.higoffeToast && window.higoffeToast('Could not refresh feed.', 'error');
        } finally {
            container.style.opacity = '1';
            isRefreshing = false;
            if (refreshBtn) refreshBtn.disabled = false;
            if (topBtn) topBtn.disabled = false;
        }
    }

    refreshBtn?.addEventListener('click', () => refreshPosts(false));
    topBtn?.addEventListener('click', () => refreshPosts(true));

    window.addEventListener('scroll', () => {
        if (!topBtn) return;
        const show = window.scrollY > 360;
        topBtn.classList.toggle('hidden', !show);
        topBtn.classList.toggle('flex', show);
    }, { passive: true });

    // Delegated post interactions (work after partial refresh too)
    container.addEventListener('click', async function (e) {
        const moreBtn = e.target.closest('.see-more-btn');
        if (moreBtn) {
            const box = moreBtn.closest('div');
            box.querySelector('.caption-short').classList.add('hidden');
            box.querySelector('.caption-full').classList.remove('hidden');
            return;
        }
        const lessBtn = e.target.closest('.see-less-btn');
        if (lessBtn) {
            const box = lessBtn.closest('div');
            box.querySelector('.caption-full').classList.add('hidden');
            box.querySelector('.caption-short').classList.remove('hidden');
            return;
        }

        const shareBtn = e.target.closest('.share-btn');
        if (shareBtn) {
            const url = window.location.origin + '/feed/post.php?id=' + shareBtn.dataset.postId;
            navigator.clipboard.writeText(url).then(
                () => window.higoffeToast('Link copied!'),
                () => window.higoffeToast('Could not copy the link.', 'error')
            );
            return;
        }

        const cmtBtn = e.target.closest('.comment-toggle');
        if (cmtBtn) {
            const section = container.querySelector('.comment-section[data-post-id="' + cmtBtn.dataset.postId + '"]');
            if (section) {
                section.classList.toggle('hidden');
                if (!section.classList.contains('hidden')) section.querySelector('.comment-input')?.focus();
            }
            return;
        }

        const likeBtn = e.target.closest('.like-btn');
        if (likeBtn) {
            const res = await fetch('/feed/like.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'post_id=' + encodeURIComponent(likeBtn.dataset.postId)
            });
            const data = await res.json();
            likeBtn.querySelector('.like-count').textContent = data.like_count;
            likeBtn.classList.toggle('text-accent', data.liked);
            likeBtn.classList.toggle('text-stone-500', !data.liked);
            likeBtn.querySelector('.heart-outline').classList.toggle('hidden', data.liked);
            likeBtn.querySelector('.heart-solid').classList.toggle('hidden', !data.liked);
        }
    });

    container.addEventListener('submit', async function (e) {
        const form = e.target.closest('.comment-form');
        if (!form) return;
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
            const list = container.querySelector('.comment-list[data-post-id="' + form.dataset.postId + '"]');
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
})();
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
