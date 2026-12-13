<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../config/Uploads.php';
require_once __DIR__ . '/../models/Post.php';
require_once __DIR__ . '/../models/PostImage.php';
require_once __DIR__ . '/../models/PostComment.php';
require_once __DIR__ . '/../models/Product.php';
require_once __DIR__ . '/../models/Cafe.php';
require_once __DIR__ . '/../models/UserFollow.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/image_upload_multi_field.php';
require_once __DIR__ . '/../includes/components.php';
require_role(['customer', 'seller']);

$pdo = (new Database())->connect();
$viewer_id = (string) $_SESSION['user_id'];

$raw_lat = $_GET['lat'] ?? $_COOKIE['higoffe_lat'] ?? null;
$raw_lng = $_GET['lng'] ?? $_COOKIE['higoffe_lng'] ?? null;
$lat = ($raw_lat !== null && is_numeric($raw_lat)) ? (float) $raw_lat : null;
$lng = ($raw_lng !== null && is_numeric($raw_lng)) ? (float) $raw_lng : null;
$tab = (string) ($_GET['tab'] ?? 'foryou');
if (!in_array($tab, ['foryou', 'following', 'nearby', 'sips'], true)) {
    $tab = 'foryou';
}

$cafeModel = new Cafe($pdo);
$all_cafes = $cafeModel->getAll();
$own_cafe  = $_SESSION['role'] === 'seller' ? $cafeModel->getByOwner($viewer_id) : null;
$post_as_cafe = $own_cafe !== null;
$tag_product = null;
$tag_product_id = 0;
$upload_auth = Uploads::issueToken($viewer_id, 'post');
$sip_upload_auth = Uploads::issueToken($viewer_id, 'sip');

$productModel = new Product($pdo);
$trending = $productModel->getTrending(5);

$userFollowModel = new UserFollow($pdo);
$suggested_users = $userFollowModel->getSuggestions($viewer_id, 5);

$postModel = new Post($pdo);
if ($tab === 'following') {
    $posts = $postModel->getFollowingFeed($viewer_id, 20);
} elseif ($tab === 'nearby' && $lat !== null && $lng !== null) {
    $posts = $postModel->getNearbyFeed($viewer_id, $lat, $lng, 20);
} elseif ($tab === 'sips') {
    $posts = $postModel->getSipsFeed($viewer_id, 20);
} else {
    $posts = $postModel->getDiscoveryFeed($viewer_id, 20);
}

$post_ids = array_column($posts, 'post_id');
$comments_by_post = (new PostComment($pdo))->getForPosts($post_ids);
$images_by_post   = (new PostImage($pdo))->getForPosts($post_ids);

$wants_location = true;
require_once __DIR__ . '/../includes/header.php';
?>

<div class="mx-auto max-w-6xl px-4 pb-24 pt-3 lg:grid lg:grid-cols-[minmax(0,1fr)_300px] xl:grid-cols-[minmax(0,1fr)_320px] lg:gap-8 lg:px-6 lg:pt-6 lg:pb-12">
    <!-- Center Feed Column (680-720px max) -->
    <div class="mx-auto w-full min-w-0 max-w-[700px]">
        <!-- Mobile Search bar (desktop uses Top Navigation Header search) -->
        <div class="mb-3 lg:hidden">
            <?php render_search_bar('/cafes/discover.php', 'Search cafés, drinks, and posts…'); ?>
        </div>

        <!-- Desktop Feed Heading -->
        <h1 class="mb-3 hidden text-xl font-extrabold tracking-tight text-ink lg:block">Discover something new</h1>

        <!-- Quick Composer Trigger (Moments + Sips + Daily Brew) -->
        <div class="mb-3 flex items-center gap-2.5 rounded-2xl border border-line bg-surface p-3">
            <?php render_avatar($_SESSION['avatar_url'] ?? null, $_SESSION['full_name'] ?? 'You', 'w-9 h-9'); ?>
            <button type="button" id="open-composer-modal-btn" data-open-type="moment"
                    class="flex-1 rounded-full border border-line bg-surface2 px-4 py-2 text-left text-xs font-medium text-muted transition hover:border-accent hover:text-ink">
                Share a Moment or Daily Brew…
            </button>
            <button type="button" id="open-sip-modal-btn" data-open-type="sip"
                    class="inline-flex shrink-0 items-center gap-1 rounded-full bg-accent/15 px-3 py-2 text-[11px] font-extrabold text-accent transition hover:bg-accent hover:text-white">
                <?php icon('video-camera', 'w-3.5 h-3.5'); ?>
                <span>15s Sip</span>
            </button>
        </div>

        <!-- Feed Filter Tabs + Refresh -->
        <div class="mb-4 flex items-center justify-between gap-2">
            <div class="no-scrollbar flex items-center gap-1.5 overflow-x-auto" role="tablist" aria-label="Feed filter">
                <?php
                $tabs = [
                    'foryou'    => ['label' => 'For You',   'icon' => 'sparkles'],
                    'following' => ['label' => 'Following', 'icon' => 'user-circle'],
                    'nearby'    => ['label' => 'Nearby',    'icon' => 'map-pin'],
                    'sips'      => ['label' => 'Sips',      'icon' => 'video-camera'],
                ];
                foreach ($tabs as $key => $meta):
                    $isActive = $tab === $key;
                ?>
                    <button type="button"
                            class="feed-tab-btn inline-flex items-center gap-1.5 rounded-full px-3.5 py-1.5 text-xs font-bold transition <?= $isActive ? 'bg-accent text-white shadow-sm' : 'border border-line bg-surface text-muted hover:text-ink' ?>"
                            data-tab="<?= $key ?>"
                            role="tab"
                            aria-selected="<?= $isActive ? 'true' : 'false' ?>">
                        <?php icon($meta['icon'], 'w-3.5 h-3.5'); ?>
                        <span><?= $meta['label'] ?></span>
                    </button>
                <?php endforeach; ?>
            </div>

            <button type="button" id="feed-refresh-btn"
                    class="inline-flex shrink-0 items-center gap-1 rounded-full border border-line bg-surface px-3 py-1.5 text-xs font-bold text-muted transition hover:border-accent hover:text-accent disabled:opacity-50"
                    title="Load fresh posts">
                <span>&#x21bb;</span>
                <span class="hidden sm:inline">Refresh</span>
            </button>
        </div>

        <!-- Posts Stream -->
        <div id="feed-posts-container" class="space-y-4 transition-opacity duration-200" data-active-tab="<?= htmlspecialchars($tab, ENT_QUOTES, 'UTF-8') ?>">
            <?php if (empty($posts)): ?>
                <?php
                if ($tab === 'following') {
                    render_empty_state('user-circle', 'No posts from people you follow yet', 'Follow cafés or friends from Suggested or Explore to see their updates here.');
                } elseif ($tab === 'nearby' && ($lat === null || $lng === null)) {
                    render_empty_state('map-pin', 'Location needed for Nearby', 'Tap "Location" at the top to see posts from cafés near you.');
                } else {
                    render_empty_state('storefront', 'No posts yet', 'Follow cafés and people from Explore, or share your first café moment.');
                }
                ?>
            <?php else: ?>
                <?php foreach ($posts as $post): ?>
                    <?php include __DIR__ . '/_post_card.php'; ?>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- Load More -->
        <?php if (count($posts) >= 20): ?>
            <div id="feed-load-more-wrap" class="mt-5 flex justify-center">
                <button type="button" id="feed-load-more-btn"
                        class="rounded-full border border-line bg-surface px-5 py-2 text-xs font-bold text-ink transition hover:border-accent hover:text-accent disabled:opacity-50">
                    Load more posts
                </button>
            </div>
        <?php endif; ?>
    </div>

    <!-- Desktop Right Discovery Sidebar -->
    <aside class="no-scrollbar hidden space-y-4 self-start lg:sticky lg:top-20 lg:block lg:max-h-[calc(100vh-6rem)] lg:overflow-y-auto lg:overscroll-contain lg:pb-16">
        <?php
        $popular_cafes = $all_cafes ?? [];
        usort($popular_cafes, static function ($a, $b) {
            $va = !empty($a['is_verified']) ? 1 : 0;
            $vb = !empty($b['is_verified']) ? 1 : 0;
            if ($va !== $vb) return $vb <=> $va;
            $wa = (int) ($a['weekly_orders'] ?? 0);
            $wb = (int) ($b['weekly_orders'] ?? 0);
            if ($wa !== $wb) return $wb <=> $wa;
            return (int) ($b['rating_count'] ?? 0) <=> (int) ($a['rating_count'] ?? 0);
        });
        $popular_cafes = array_slice($popular_cafes, 0, 3);
        ?>
        <?php if (!empty($popular_cafes)): ?>
            <div class="rounded-2xl border border-line bg-surface p-4">
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="text-sm font-extrabold text-ink">Popular Cafés</h2>
                    <a href="/cafes/discover.php" class="text-xs font-bold text-accent hover:underline">Explore</a>
                </div>
                <div class="space-y-3">
                    <?php foreach ($popular_cafes as $pc): ?>
                        <?php
                        $pc_img = !empty($pc['cover_url']) ? $pc['cover_url'] : ($pc['logo_url'] ?? '');
                        $pc_open = Cafe::isOpenNow($pc);
                        $pc_weekly = (int) ($pc['weekly_orders'] ?? 0);
                        ?>
                        <a href="/cafes/view.php?id=<?= (string) $pc['cafe_id'] ?>" class="group block overflow-hidden rounded-xl border border-line bg-surface2/50 transition hover:border-accent">
                            <?php if ($pc_img !== ''): ?>
                                <div class="relative h-24 w-full overflow-hidden bg-surface2">
                                    <img src="<?= htmlspecialchars(Uploads::mediaUrl($pc_img), ENT_QUOTES, 'UTF-8') ?>" alt="" loading="lazy" decoding="async" class="h-full w-full object-cover transition duration-300 group-hover:scale-[1.03]">
                                    <span class="absolute right-2 top-2 rounded-full px-2 py-0.5 text-[10px] font-bold shadow-sm <?= $pc_open['open'] ? 'bg-emerald-600 text-white' : 'bg-black/70 text-white' ?>">
                                        <?= htmlspecialchars($pc_open['label'], ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                </div>
                            <?php endif; ?>
                            <div class="flex items-center gap-2.5 p-2.5">
                                <?php render_avatar($pc['logo_url'] ?? null, $pc['cafe_name'], 'w-8 h-8'); ?>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center justify-between gap-1.5">
                                        <p class="truncate text-xs font-bold text-ink group-hover:text-accent"><?= htmlspecialchars($pc['cafe_name'], ENT_QUOTES, 'UTF-8') ?></p>
                                        <?php if ($pc_weekly > 0): ?>
                                            <span class="shrink-0 text-[10px] font-bold text-accent"><?= $pc_weekly ?>/wk</span>
                                        <?php endif; ?>
                                    </div>
                                    <p class="mt-0.5 line-clamp-1 text-[11px] text-muted"><?= htmlspecialchars(!empty($pc['description']) ? $pc['description'] : ($pc['address'] ?? 'Local café'), ENT_QUOTES, 'UTF-8') ?></p>
                                </div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!empty($trending)): ?>
            <div class="rounded-2xl border border-line bg-surface p-4">
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="text-sm font-extrabold text-ink">Trending Menu</h2>
                    <a href="/cafes/discover.php" class="text-xs font-bold text-accent hover:underline">See all</a>
                </div>
                <div class="space-y-2">
                    <?php foreach ($trending as $product): ?>
                        <a href="/cafes/view.php?id=<?= (string) $product['cafe_id'] ?>" class="flex items-center gap-2.5 rounded-xl p-1.5 transition hover:bg-surface2">
                            <div class="h-10 w-10 shrink-0 overflow-hidden rounded-xl bg-surface2">
                                <?php if (!empty($product['image_url'])): ?>
                                    <img src="<?= htmlspecialchars(Uploads::mediaUrl($product['image_url']), ENT_QUOTES, 'UTF-8') ?>" alt="" loading="lazy" decoding="async" class="h-full w-full object-cover">
                                <?php else: ?>
                                    <div class="flex h-full w-full items-center justify-center text-muted"><?php icon('beaker', 'w-5 h-5'); ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-xs font-bold text-ink"><?= htmlspecialchars($product['product_name'], ENT_QUOTES, 'UTF-8') ?></p>
                                <p class="truncate text-[11px] text-muted"><?= htmlspecialchars($product['cafe_name'] ?? '', ENT_QUOTES, 'UTF-8') ?></p>
                            </div>
                            <span class="shrink-0 text-xs font-black text-accent">&#8369;<?= number_format((float) $product['base_price'], 2) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!empty($suggested_users)): ?>
            <div class="rounded-2xl border border-line bg-surface p-4">
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="text-sm font-extrabold text-ink">Suggested for you</h2>
                    <a href="/cafes/discover.php" class="text-xs font-bold text-accent hover:underline">See all</a>
                </div>
                <div class="space-y-2.5">
                    <?php foreach ($suggested_users as $u): ?>
                        <div class="flex items-center gap-2.5">
                            <a href="/profile/view.php?id=<?= (string) $u['user_id'] ?>" class="flex min-w-0 flex-1 items-center gap-2.5 rounded-xl p-1 transition hover:bg-surface2">
                                <?php render_avatar($u['avatar_url'] ?? null, $u['full_name'], 'w-9 h-9', $u['last_active_at'] ?? null); ?>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-xs font-bold text-ink"><?= htmlspecialchars($u['full_name'], ENT_QUOTES, 'UTF-8') ?></p>
                                    <p class="truncate text-[11px] text-muted"><?= htmlspecialchars(!empty($u['bio']) ? $u['bio'] : (($u['role'] ?? '') === 'seller' ? 'Café owner' : 'Café lover'), ENT_QUOTES, 'UTF-8') ?></p>
                                </div>
                            </a>
                            <button type="button"
                                    class="follow-user-btn shrink-0 rounded-full bg-accent px-3 py-1 text-[11px] font-bold text-white transition hover:opacity-90"
                                    data-user-id="<?= (string) $u['user_id'] ?>">
                                Follow
                            </button>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </aside>
</div>

<!-- Back to top -->
<button type="button" id="feed-back-to-top"
        aria-label="Back to top & refresh"
        class="fixed bottom-24 right-4 z-40 hidden h-11 w-11 items-center justify-center rounded-full bg-accent text-white shadow-lg transition hover:scale-105 lg:bottom-20 lg:right-5">
    &uarr;
</button>

<script>
(function () {
    const container = document.getElementById('feed-posts-container');
    if (!container) return;

    const refreshBtn = document.getElementById('feed-refresh-btn');
    const topBtn = document.getElementById('feed-back-to-top');
    const loadMoreBtn = document.getElementById('feed-load-more-btn');
    let isLoading = false;

    function getCoords() {
        const url = new URL(window.location.href);
        const lat = url.searchParams.get('lat') || sessionStorage.getItem('higoffe_lat') || localStorage.getItem('higoffe_lat');
        const lng = url.searchParams.get('lng') || sessionStorage.getItem('higoffe_lng') || localStorage.getItem('higoffe_lng');
        return (lat && lng) ? { lat, lng } : null;
    }

    function currentIds() {
        return Array.from(container.querySelectorAll('.feed-post-card[data-post-id]'))
            .map(el => el.dataset.postId)
            .filter(Boolean);
    }

    async function fetchFeed({ tab, append = false, scrollToTop = false } = {}) {
        if (isLoading) return;
        const activeTab = tab || container.dataset.activeTab || 'foryou';
        isLoading = true;
        if (!append) container.style.opacity = '0.55';
        if (refreshBtn) refreshBtn.disabled = true;
        if (loadMoreBtn) loadMoreBtn.disabled = true;

        try {
            const params = new URLSearchParams();
            params.set('tab', activeTab);
            if (append || !tab) {
                const ids = currentIds();
                if (ids.length) params.set('exclude', ids.join(','));
            }
            const coords = getCoords();
            if (coords) {
                params.set('lat', coords.lat);
                params.set('lng', coords.lng);
            }

            const res = await fetch('/feed/refresh_fragment.php?' + params.toString(), {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const html = await res.text();

            if (append) {
                if (html.trim() && !html.includes('No posts')) {
                    container.insertAdjacentHTML('beforeend', html);
                } else if (loadMoreBtn) {
                    loadMoreBtn.textContent = 'No more posts';
                    loadMoreBtn.disabled = true;
                }
            } else {
                container.innerHTML = html;
                container.dataset.activeTab = activeTab;
                if (loadMoreBtn) {
                    loadMoreBtn.textContent = 'Load more posts';
                    loadMoreBtn.disabled = false;
                }
                if (scrollToTop) window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        } catch (err) {
            window.higoffeToast && window.higoffeToast('Could not load feed.', 'error');
        } finally {
            container.style.opacity = '1';
            isLoading = false;
            if (refreshBtn) refreshBtn.disabled = false;
            if (loadMoreBtn && loadMoreBtn.textContent !== 'No more posts') loadMoreBtn.disabled = false;
        }
    }
    window.higoffeLoadMoreFeed = () => fetchFeed({ append: true });

    // Tab switching
    document.querySelectorAll('.feed-tab-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            const tab = btn.dataset.tab;
            if (tab === 'nearby' && !getCoords()) {
                window.higoffeToast && window.higoffeToast('Tap "Location" at the top to enable Nearby posts.', 'info');
                document.querySelector('.location-chip')?.click();
            }
            document.querySelectorAll('.feed-tab-btn').forEach(b => {
                const active = b.dataset.tab === tab;
                b.setAttribute('aria-selected', active ? 'true' : 'false');
                b.className = 'feed-tab-btn inline-flex items-center gap-1.5 rounded-full px-3.5 py-1.5 text-xs font-bold transition ' +
                    (active ? 'bg-accent text-white shadow-sm' : 'border border-line bg-surface text-muted hover:text-ink');
            });
            const url = new URL(window.location.href);
            url.searchParams.set('tab', tab);
            window.history.replaceState({}, '', url.toString());
            fetchFeed({ tab });
        });
    });

    refreshBtn?.addEventListener('click', () => fetchFeed({ scrollToTop: false }));
    topBtn?.addEventListener('click', () => fetchFeed({ scrollToTop: true }));
    loadMoreBtn?.addEventListener('click', () => fetchFeed({ append: true }));

    // Auto-load next posts when scrolling near the bottom of the feed
    if (loadMoreBtn && 'IntersectionObserver' in window) {
        const feedEndObs = new IntersectionObserver((entries) => {
            if (entries.some(e => e.isIntersecting) && !isLoading && loadMoreBtn.textContent.trim() !== 'No more posts') {
                fetchFeed({ append: true });
            }
        }, { rootMargin: '400px 0px' });
        feedEndObs.observe(loadMoreBtn);
    }

    window.addEventListener('scroll', () => {
        if (!topBtn) return;
        const show = window.scrollY > 360;
        topBtn.classList.toggle('hidden', !show);
        topBtn.classList.toggle('flex', show);
    }, { passive: true });

    // Suggested user follow toggle
    document.addEventListener('click', async function (e) {
        const followBtn = e.target.closest('.follow-user-btn');
        if (!followBtn) return;
        const targetId = followBtn.dataset.userId;
        const wasFollowing = followBtn.dataset.following === '1';

        followBtn.disabled = true;
        followBtn.textContent = wasFollowing ? 'Follow' : 'Following';
        followBtn.classList.toggle('bg-accent', wasFollowing);
        followBtn.classList.toggle('text-white', wasFollowing);
        followBtn.classList.toggle('border', !wasFollowing);
        followBtn.classList.toggle('border-line', !wasFollowing);
        followBtn.classList.toggle('bg-surface2', !wasFollowing);
        followBtn.classList.toggle('text-ink', !wasFollowing);

        try {
            const res = await fetch('/profile/follow_ajax.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'user_id=' + encodeURIComponent(targetId)
            });
            const data = await res.json();
            if (!res.ok || !data.ok) throw new Error('Follow failed');
            followBtn.dataset.following = data.following ? '1' : '0';
        } catch (err) {
            // rollback
            followBtn.dataset.following = wasFollowing ? '1' : '0';
            followBtn.textContent = wasFollowing ? 'Following' : 'Follow';
            window.higoffeToast && window.higoffeToast('Could not update follow.', 'error');
        } finally {
            followBtn.disabled = false;
        }
    });

    // Delegated post interactions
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
            if (navigator.share) {
                navigator.share({ title: 'Higoffe Post', url }).catch(() => {});
            } else {
                navigator.clipboard.writeText(url).then(
                    () => window.higoffeToast('Link copied!', 'success'),
                    () => window.higoffeToast('Could not copy the link.', 'error')
                );
            }
            return;
        }

        const cmtBtn = e.target.closest('.comment-toggle');
        if (cmtBtn) {
            const section = container.querySelector('.comment-section[data-post-id="' + cmtBtn.dataset.postId + '"]');
            if (section) {
                section.classList.toggle('hidden');
            }
            return;
        }

        const saveBtn = e.target.closest('.save-btn');
        if (saveBtn) {
            const out = saveBtn.querySelector('.bookmark-outline');
            const sol = saveBtn.querySelector('.bookmark-solid');
            const wasSaved = !sol.classList.contains('hidden');
            const applySaveUI = (saved) => {
                saveBtn.classList.toggle('text-accent', saved);
                saveBtn.classList.toggle('text-muted', !saved);
                out.classList.toggle('hidden', saved);
                sol.classList.toggle('hidden', !saved);
            };
            applySaveUI(!wasSaved);
            try {
                const res = await fetch('/feed/save.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'post_id=' + encodeURIComponent(saveBtn.dataset.postId)
                });
                const data = await res.json();
                if (!res.ok || !data.ok) throw new Error('Save failed');
                applySaveUI(Boolean(data.saved));
                window.higoffeToast && window.higoffeToast(data.saved ? 'Saved post' : 'Removed from saved', 'info');
            } catch (err) {
                applySaveUI(wasSaved);
                window.higoffeToast && window.higoffeToast('Could not save post.', 'error');
            }
            return;
        }

        const likeBtn = e.target.closest('.like-btn');
        if (likeBtn) {
            const countEl = likeBtn.querySelector('.like-count');
            const out = likeBtn.querySelector('.heart-outline');
            const sol = likeBtn.querySelector('.heart-solid');
            const wasLiked = !sol.classList.contains('hidden');
            const prevCount = parseInt(countEl.textContent, 10) || 0;
            const applyLikeUI = (liked, count) => {
                countEl.textContent = count;
                likeBtn.classList.toggle('text-accent', liked);
                likeBtn.classList.toggle('text-muted', !liked);
                out.classList.toggle('hidden', liked);
                sol.classList.toggle('hidden', !liked);
            };
            applyLikeUI(!wasLiked, wasLiked ? Math.max(0, prevCount - 1) : prevCount + 1);
            try {
                const res = await fetch('/feed/like.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'post_id=' + encodeURIComponent(likeBtn.dataset.postId)
                });
                const data = await res.json();
                if (!res.ok) throw new Error('Like failed');
                applyLikeUI(Boolean(data.liked), data.like_count);
            } catch (err) {
                applyLikeUI(wasLiked, prevCount);
                window.higoffeToast && window.higoffeToast('Could not update like.', 'error');
            }
        }
    });

    container.addEventListener('submit', async function (e) {
        const form = e.target.closest('.comment-form');
        if (!form) return;
        e.preventDefault();
        const input = form.querySelector('.comment-input');
        const text = input.value.trim();
        if (!text) return;

        const submitBtn = form.querySelector('button[type="submit"]');
        if (submitBtn) submitBtn.disabled = true;

        try {
            const res = await fetch('/feed/comment.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'post_id=' + encodeURIComponent(form.dataset.postId) + '&comment_text=' + encodeURIComponent(text)
            });
            const data = await res.json();
            if (!res.ok || !data.success) throw new Error('Comment failed');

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
                initial.className = 'w-6 h-6 shrink-0 rounded-full bg-accent/15 flex items-center justify-center text-[11px] font-bold text-accent';
                initial.textContent = (data.commenter_name || '?').trim().charAt(0).toUpperCase();
                row.appendChild(initial);
            }

            const p = document.createElement('p');
            p.className = 'rounded-xl bg-surface2 px-3 py-1.5 text-xs text-ink';
            const strong = document.createElement('span');
            strong.className = 'font-bold';
            strong.textContent = data.commenter_name + ' ';
            p.appendChild(strong);
            p.appendChild(document.createTextNode(text));
            row.appendChild(p);

            list.appendChild(row);
            const cnt = container.querySelector('.comment-toggle[data-post-id="' + form.dataset.postId + '"] .comment-count');
            if (cnt) cnt.textContent = (parseInt(cnt.textContent, 10) || 0) + 1;
            input.value = '';
        } catch (err) {
            window.higoffeToast && window.higoffeToast('Could not post comment.', 'error');
        } finally {
            if (submitBtn) submitBtn.disabled = false;
        }
    });

    // Sip video autoplay/pause is handled globally in includes/footer.php
})();
</script>

<!-- In-Feed Create Moment / Sip Modal (bottom-sheet slider on mobile, centered modal on desktop) -->
<div id="create-post-modal" class="fixed inset-0 z-[80] hidden items-end justify-center bg-black/60 backdrop-blur-sm sm:items-center sm:p-4">
    <div id="create-post-sheet" class="flex max-h-[92dvh] w-full max-w-lg translate-y-6 flex-col overflow-hidden rounded-t-3xl border border-line bg-cream text-ink opacity-0 shadow-2xl transition-all duration-200 ease-out sm:max-h-[90dvh] sm:translate-y-0 sm:scale-95 sm:rounded-3xl">
        <div class="mx-auto mt-2 h-1 w-10 rounded-full bg-line sm:hidden"></div>
        <div class="flex items-center justify-between border-b border-line bg-surface px-4 py-3">
            <h2 class="text-sm font-extrabold text-ink">Share to Higoffe</h2>
            <button type="button" id="close-composer-modal-btn" class="flex h-8 w-8 items-center justify-center rounded-full text-muted hover:bg-surface2">&times;</button>
        </div>
        <div class="flex-1 overflow-y-auto p-4">
            <?php $composer_is_modal = true; include __DIR__ . '/_composer_form.php'; ?>
        </div>
    </div>
</div>
<script src="/includes/image_upload_multi.js" defer></script>
<script src="/includes/video_upload.js" defer></script>
<script>
(function () {
    const modal = document.getElementById('create-post-modal');
    const sheet = document.getElementById('create-post-sheet');
    if (!modal || !sheet) return;

    function openComposer(type) {
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        requestAnimationFrame(() => {
            sheet.classList.remove('translate-y-6', 'opacity-0', 'sm:scale-95');
            sheet.classList.add('translate-y-0', 'opacity-100', 'sm:scale-100');
        });
        const btn = modal.querySelector('.composer-type-btn[data-type="' + (type === 'sip' ? 'sip' : 'moment') + '"]');
        if (btn) btn.click();
    }
    function closeComposer() {
        sheet.classList.add('translate-y-6', 'opacity-0', 'sm:scale-95');
        sheet.classList.remove('translate-y-0', 'opacity-100', 'sm:scale-100');
        setTimeout(() => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }, 180);
    }

    window.higoffeOpenComposer = openComposer;
    document.getElementById('open-composer-modal-btn')?.addEventListener('click', () => openComposer('moment'));
    document.getElementById('open-sip-modal-btn')?.addEventListener('click', () => openComposer('sip'));
    document.getElementById('close-composer-modal-btn')?.addEventListener('click', closeComposer);
    modal.addEventListener('click', e => { if (e.target === modal) closeComposer(); });

    if (new URLSearchParams(window.location.search).get('compose') === '1') {
        openComposer('moment');
        if (window.history && window.history.replaceState) {
            window.history.replaceState({}, '', window.location.pathname);
        }
    }

    const form = modal.querySelector('.higoffe-composer-form');
    if (form) {
        form.addEventListener('submit', async function (e) {
            e.preventDefault();
            const submitBtn = form.querySelector('.composer-submit-btn');
            if (submitBtn) submitBtn.disabled = true;
            try {
                const res = await fetch('/feed/create_post.php', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                    body: new FormData(form)
                });
                const data = await res.json();
                if (!res.ok || !data.ok) {
                    throw new Error(data.error || 'Could not post.');
                }
                closeComposer();
                window.higoffeToast && window.higoffeToast(data.post_type === 'sip' ? 'Sip shared!' : 'Moment shared!', 'success');
                if (data.post_type === 'sip') {
                    document.querySelector('.feed-tab-btn[data-tab="sips"]')?.click();
                } else {
                    document.getElementById('feed-refresh-btn')?.click();
                }
                form.reset();
            } catch (err) {
                window.higoffeToast && window.higoffeToast(err.message || 'Could not post.', 'error');
            } finally {
                if (submitBtn) submitBtn.disabled = false;
            }
        });
    }
})();
</script>
<script>
function higoffeRunFeedTour() {
    if (!window.HigoffeTour || !window.HigoffeTour.isDone('shell')) return;
    window.HigoffeTour.run('feed', [
        { selector: '.feed-tab-btn', title: 'Filter your feed', description: 'Switch between For You, Following, Nearby, and Sips.' },
        { selector: '.like-btn', title: 'Like a post', description: 'Tap the heart to like a café moment.' },
        { selector: '.comment-toggle', title: 'Comment', description: 'Reply to a post — the author gets notified.' },
        { selector: '.save-btn', title: 'Save', description: 'Bookmark posts you want to revisit.' }
    ]);
}
document.addEventListener('DOMContentLoaded', higoffeRunFeedTour);
document.addEventListener('turbo:load', higoffeRunFeedTour);
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
