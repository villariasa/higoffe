<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../config/Uploads.php';
require_once __DIR__ . '/../models/Cafe.php';
require_once __DIR__ . '/../models/Product.php';
require_once __DIR__ . '/../models/Post.php';
require_once __DIR__ . '/../models/PostImage.php';
require_once __DIR__ . '/../models/PostComment.php';
require_once __DIR__ . '/../models/Follow.php';
require_once __DIR__ . '/../models/CafeReview.php';
require_once __DIR__ . '/../models/Notification.php';
require_once __DIR__ . '/../models/CafePassport.php';
require_once __DIR__ . '/../includes/session_bootstrap.php';
higoffe_session_start();
require_once __DIR__ . '/../includes/components.php';

$cafe_id = trim((string) ($_GET['id'] ?? ''));

$pdo = (new Database())->connect();
$cafeModel = new Cafe($pdo);
$cafe = $cafeModel->getById($cafe_id);

if (!$cafe) {
    header("Location: /cafes/discover.php");
    exit;
}

$viewer_id = (!empty($_SESSION['user_id']) && !ctype_digit((string) $_SESSION['user_id'])) ? (string) $_SESSION['user_id'] : '';
$is_guest = $viewer_id === '';
$is_customer = !$is_guest && ($_SESSION['role'] ?? '') === 'customer';

$passportModel = new CafePassport($pdo);

if ($is_customer && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_follow') {
    $followModel = new Follow($pdo);
    $followModel->toggle($viewer_id, $cafe_id);
    header("Location: /cafes/view.php?id={$cafe_id}");
    exit;
}

if (!$is_guest && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_bookmark') {
    $passportModel->toggleBookmark($viewer_id, $cafe_id);
    header("Location: /cafes/view.php?id={$cafe_id}");
    exit;
}

$reviewModel = new CafeReview($pdo);
$can_review = $is_customer && $reviewModel->canReview($viewer_id, $cafe_id);
$review_error = '';

if ($is_customer && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit_review') {
    $rating = (int) ($_POST['rating'] ?? 0);
    $review_text = (string) trim($_POST['review_text'] ?? '');
    if (!$can_review) {
        $review_error = 'You can only review cafés where you have a completed order.';
    } elseif ($rating < 1 || $rating > 5) {
        $review_error = 'Pick a rating from 1 to 5.';
    } else {
        $reviewModel->upsert($cafe_id, $viewer_id, $rating, $review_text);
        if ((string) $cafe['owner_user_id'] !== $viewer_id) {
            (new Notification($pdo))->create(
                (string) $cafe['owner_user_id'],
                $_SESSION['full_name'] . ' left a ' . $rating . '-star review on ' . $cafe['cafe_name'] . '.',
                '/cafes/view.php?id=' . $cafe_id
            );
        }
        header("Location: /cafes/view.php?id={$cafe_id}");
        exit;
    }
}

$reviews = $reviewModel->getForCafe($cafe_id);
$own_review = $is_customer ? $reviewModel->getOwn($cafe_id, $viewer_id) : null;

$productModel = new Product($pdo);
$products = $productModel->getAvailableByCafe($cafe_id, $viewer_id);

$postModel = new Post($pdo);
$posts = $postModel->getFeed($viewer_id, $cafe_id, null, 50);
$post_ids = array_column($posts, 'post_id');
$images_by_post   = (new PostImage($pdo))->getForPosts($post_ids);
$comments_by_post = (new PostComment($pdo))->getForPosts($post_ids);

$sip_posts = array_values(array_filter($posts, fn($p) => ($p['post_type'] ?? 'moment') === 'sip'));

$follower_stmt = $pdo->prepare("SELECT COUNT(*) FROM follows WHERE cafe_id = :cafe_id");
$follower_stmt->execute(['cafe_id' => $cafe_id]);
$follower_count = (int) $follower_stmt->fetchColumn();

$is_following = false;
if ($is_customer) {
    $followModel = new Follow($pdo);
    $is_following = $followModel->isFollowing($viewer_id, $cafe_id);
}
$is_bookmarked = !$is_guest && $passportModel->isBookmarked($viewer_id, $cafe_id);
$cafe_stamp    = $is_customer ? $passportModel->getStampForCafe($viewer_id, $cafe_id) : null;
$open_info     = Cafe::isOpenNow($cafe);
$cafe_amenities = Cafe::parseAmenities($cafe['amenities'] ?? '');
$weekly_orders = (int) ($cafe['weekly_orders'] ?? 0);

$raw_lat = $_GET['lat'] ?? $_COOKIE['higoffe_lat'] ?? null;
$raw_lng = $_GET['lng'] ?? $_COOKIE['higoffe_lng'] ?? null;
$lat = ($raw_lat !== null && is_numeric($raw_lat)) ? (float) $raw_lat : null;
$lng = ($raw_lng !== null && is_numeric($raw_lng)) ? (float) $raw_lng : null;

$distance_km = null;
if ($lat !== null && $lng !== null && !empty($cafe['latitude']) && !empty($cafe['longitude'])) {
    $c_lat = (float) $cafe['latitude'];
    $c_lng = (float) $cafe['longitude'];
    $theta = $lng - $c_lng;
    $dist = sin(deg2rad($lat)) * sin(deg2rad($c_lat)) + cos(deg2rad($lat)) * cos(deg2rad($c_lat)) * cos(deg2rad($theta));
    $dist = acos(min(1.0, max(-1.0, $dist)));
    $distance_km = rad2deg($dist) * 60 * 1.853159616;
}

function storefrontCategorize(string $name, string $desc): string {
    $text = strtolower($name . ' ' . $desc);
    if (preg_match('/\b(croissant|brioche|cheesecake|brownie|tiramisu|cookie|muffin|loaf|cake|tart|macaron|danish|waffle|eclair|ensaymada|pandesal|churros|pancake|crepe|donut|pain au chocolat|pudding)\b/', $text)) {
        return 'Pastries & Sweets';
    }
    if (preg_match('/\b(panini|sandwich|sando|bagel|toast|quiche|takoyaki|musubi|pasta|nachos|fries|bun)\b/', $text)) {
        return 'Savory';
    }
    if (preg_match('/\b(matcha|chai|tea|boba|macha|hibiscus|wintermelon|taro|hokkaido)\b/', $text)) {
        return 'Matcha & Tea';
    }
    if (preg_match('/\b(shake|smoothie|frappe|cooler|lemonade|spritz|chocolate)\b/', $text) && !preg_match('/\b(espresso|mocha|coffee)\b/', $text)) {
        return 'Shakes & Coolers';
    }
    return 'Coffee';
}

$category_counts = [];
foreach ($products as &$p) {
    $cat = storefrontCategorize((string) $p['product_name'], (string) ($p['description'] ?? ''));
    $p['_category'] = $cat;
    $category_counts[$cat] = ($category_counts[$cat] ?? 0) + 1;
}
unset($p);

$categories = ['All'];
foreach (['Coffee', 'Matcha & Tea', 'Shakes & Coolers', 'Pastries & Sweets', 'Savory'] as $cat) {
    if (!empty($category_counts[$cat])) {
        $categories[] = $cat;
    }
}

$initial_tab = (string) ($_GET['tab'] ?? 'posts');
if (!in_array($initial_tab, ['posts', 'menu', 'sips', 'reviews'], true)) {
    $initial_tab = 'posts';
}

$page_title = (string) $cafe['cafe_name'];
$og_title = (string) $cafe['cafe_name'] . ' · Higoffe';
$og_description = !empty($cafe['description']) ? (string) $cafe['description'] : 'Explore menu, vibes, and reviews on Higoffe.';
$og_image = !empty($cafe['cover_url']) ? Uploads::mediaUrl((string) $cafe['cover_url']) : (!empty($cafe['logo_url']) ? Uploads::mediaUrl((string) $cafe['logo_url']) : '');
$wants_location = true;
$no_shell = true;
$full_width = $is_guest;
require_once __DIR__ . '/../includes/header.php';
?>

<div class="mx-auto max-w-6xl px-4 pb-24 pt-3 lg:px-6 lg:pb-12">

    <!-- Cover Banner -->
    <div class="relative h-44 w-full overflow-hidden rounded-2xl bg-surface2 sm:h-56 lg:h-[260px] lg:rounded-3xl">
        <?php if (!empty($cafe['cover_url'])): ?>
            <img src="<?= htmlspecialchars(Uploads::mediaUrl($cafe['cover_url']), ENT_QUOTES, 'UTF-8') ?>"
                 alt="<?= htmlspecialchars($cafe['cafe_name'], ENT_QUOTES, 'UTF-8') ?>"
                 class="h-full w-full object-cover">
            <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-black/30 via-transparent to-transparent"></div>
        <?php else: ?>
            <div class="flex h-full w-full items-center justify-center bg-accent/10 text-accent">
                <?php icon('storefront', 'w-14 h-14'); ?>
            </div>
        <?php endif; ?>

        <a href="/cafes/discover.php" aria-label="Back"
           class="absolute left-3 top-3 flex h-9 w-9 items-center justify-center rounded-full bg-surface/90 text-ink shadow-md lg:hidden">
            <?php icon('arrow-left', 'w-5 h-5'); ?>
        </a>
    </div>

    <!-- Profile Header Card + Integrated Page Tabs -->
    <div class="mt-3 rounded-2xl border border-line bg-surface lg:rounded-3xl">
        <div class="p-4 sm:p-5 lg:px-6 lg:pt-5 lg:pb-4">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                <div class="flex items-start gap-3.5 sm:gap-4 min-w-0">
                    <div class="relative z-10 h-14 w-14 shrink-0 overflow-hidden rounded-full border-2 border-line bg-surface shadow-sm sm:-mt-12 sm:h-20 sm:w-20 sm:border-4 sm:border-surface sm:shadow-md lg:-mt-14 lg:h-24 lg:w-24">
                        <?php if (!empty($cafe['logo_url'])): ?>
                            <img src="<?= htmlspecialchars(Uploads::mediaUrl($cafe['logo_url']), ENT_QUOTES, 'UTF-8') ?>" alt="" class="h-full w-full object-cover">
                        <?php else: ?>
                            <div class="flex h-full w-full items-center justify-center bg-coffee text-2xl font-extrabold text-white">
                                <?= htmlspecialchars(mb_substr($cafe['cafe_name'], 0, 1), ENT_QUOTES, 'UTF-8') ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h1 class="text-lg font-black tracking-tight text-ink sm:text-xl lg:text-2xl">
                                <?= htmlspecialchars($cafe['cafe_name'], ENT_QUOTES, 'UTF-8') ?>
                            </h1>
                            <?php if ($cafe['is_verified']): ?>
                                <span title="Verified Café" class="inline-flex items-center gap-1 rounded-full bg-accent/15 px-2 py-0.5 text-[11px] font-bold text-accent">
                                    <?php icon('check-badge-solid', 'w-3.5 h-3.5 text-accent'); ?> Verified
                                </span>
                            <?php endif; ?>
                            <span class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[11px] font-bold <?= $open_info['open'] ? 'bg-emerald-500/15 text-emerald-600' : 'bg-surface2 text-muted' ?>">
                                <span class="h-1.5 w-1.5 rounded-full <?= $open_info['open'] ? 'bg-emerald-500' : 'bg-muted' ?>"></span>
                                <?= htmlspecialchars($open_info['label'], ENT_QUOTES, 'UTF-8') ?> &middot; <?= htmlspecialchars($open_info['hours'], ENT_QUOTES, 'UTF-8') ?>
                            </span>
                        </div>
                        <p class="mt-0.5 text-xs font-semibold text-muted">
                            <?= $follower_count ?> follower<?= $follower_count === 1 ? '' : 's' ?>
                            <?php if (!empty($cafe['rating_count'])): ?>
                                &middot; <?= number_format((float) $cafe['rating_avg'], 1) ?> (<?= (int) $cafe['rating_count'] ?> review<?= (int) $cafe['rating_count'] === 1 ? '' : 's' ?>)
                            <?php endif; ?>
                            <?php if ($weekly_orders > 0): ?>
                                &middot; <span class="text-accent"><?= $weekly_orders ?> order<?= $weekly_orders === 1 ? '' : 's' ?> this week</span>
                            <?php endif; ?>
                        </p>
                        <?php if (!empty($cafe_amenities)): ?>
                            <div class="mt-1.5 flex flex-wrap gap-1.5">
                                <?php foreach ($cafe_amenities as $ak): ?>
                                    <?php if (isset(Cafe::AMENITY_LABELS[$ak])): ?>
                                        <span class="rounded-full border border-line bg-surface2 px-2.5 py-0.5 text-[11px] font-semibold text-ink"><?= htmlspecialchars(Cafe::AMENITY_LABELS[$ak], ENT_QUOTES, 'UTF-8') ?></span>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($cafe['description'])): ?>
                            <p class="mt-1.5 max-w-2xl text-xs leading-relaxed text-muted sm:text-sm">
                                <?= nl2br(htmlspecialchars($cafe['description'], ENT_QUOTES, 'UTF-8')) ?>
                            </p>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Actions -->
                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <?php if ($is_guest): ?>
                        <a href="/auth/login.php"
                           class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full bg-accent px-4 py-2.5 text-xs font-bold text-white shadow-sm hover:opacity-95">
                            Sign in to Order
                        </a>
                    <?php elseif ($is_customer): ?>
                        <form method="post" action="/chat/start.php" class="flex-1 sm:flex-initial">
                            <input type="hidden" name="cafe_id" value="<?= $cafe_id ?>">
                            <button type="submit"
                                    class="inline-flex w-full sm:w-auto items-center justify-center gap-1.5 whitespace-nowrap rounded-full bg-accent px-4 py-2.5 text-xs font-bold text-white shadow-sm hover:opacity-95 transition">
                                <?php icon('chat-bubble', 'w-4 h-4 shrink-0'); ?>
                                <span>Chat &amp; Order</span>
                            </button>
                        </form>
                        <form method="post" class="flex-1 sm:flex-initial">
                            <input type="hidden" name="action" value="toggle_follow">
                            <button type="submit"
                                    class="w-full sm:w-auto whitespace-nowrap rounded-full px-4 py-2.5 text-xs font-bold transition <?= $is_following ? 'border border-line bg-surface2 text-ink hover:border-accent' : 'border border-accent text-accent hover:bg-accent/10' ?>">
                                <?= $is_following ? 'Following' : 'Follow' ?>
                            </button>
                        </form>
                    <?php endif; ?>
                    <?php if (!$is_guest): ?>
                        <form method="post" class="shrink-0">
                            <input type="hidden" name="action" value="toggle_bookmark">
                            <button type="submit" title="Save to Want to Try bucket list"
                                    class="inline-flex items-center gap-1 whitespace-nowrap rounded-full border px-3.5 py-2.5 text-xs font-bold transition <?= $is_bookmarked ? 'border-accent bg-accent/15 text-accent' : 'border-line text-muted hover:border-accent hover:text-ink' ?>">
                                <?php icon($is_bookmarked ? 'bookmark-solid' : 'bookmark', 'w-3.5 h-3.5'); ?>
                                <span><?= $is_bookmarked ? 'Saved' : 'Want to Try' ?></span>
                            </button>
                        </form>
                    <?php endif; ?>
                    <button type="button" id="copy-coffee-run-btn"
                            data-run-url="/cafes/view.php?id=<?= htmlspecialchars($cafe_id, ENT_QUOTES, 'UTF-8') ?>&tab=menu"
                            class="inline-flex items-center gap-1 whitespace-nowrap rounded-full border border-line px-3.5 py-2.5 text-xs font-bold text-ink hover:border-accent">
                        <?php icon('share', 'w-3.5 h-3.5'); ?>
                        <span>Coffee Run</span>
                    </button>
                    <?php if (!$is_guest): ?>
                    <form method="post" action="/reports/submit.php" class="report-form shrink-0">
                        <input type="hidden" name="target_type" value="cafe">
                        <input type="hidden" name="target_id" value="<?= $cafe_id ?>">
                        <input type="hidden" name="return_to" value="/cafes/view.php?id=<?= $cafe_id ?>">
                        <input type="hidden" name="reason" class="reason-input">
                        <button type="submit" title="Report café"
                                class="whitespace-nowrap rounded-full border border-line px-3 py-2.5 text-[11px] font-semibold text-muted hover:border-red-400 hover:text-red-500">
                            Report
                        </button>
                    </form>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($is_customer): ?>
                <?php
                $s_goal = max(2, (int) ($cafe['stamp_goal'] ?? 5));
                $s_cur = $cafe_stamp ? (int) $cafe_stamp['stamps_count'] : 0;
                $s_rew = $cafe_stamp ? (int) $cafe_stamp['rewards_earned'] : 0;
                $s_label = (string) ($cafe['stamp_reward'] ?? 'Free Signature Drink');
                ?>
                <div class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-line bg-surface2/70 px-4 py-3">
                    <div class="min-w-0">
                        <p class="text-xs font-extrabold text-ink">
                            Stamp Card: <?= $s_cur ?> / <?= $s_goal ?> stamps
                            <?php if ($s_rew > 0): ?>
                                <span class="ml-1.5 rounded-full bg-accent px-2 py-0.5 text-[10px] font-bold text-white"><?= $s_rew ?> reward<?= $s_rew === 1 ? '' : 's' ?> unlocked!</span>
                            <?php endif; ?>
                        </p>
                        <p class="text-[11px] text-muted">Complete <?= $s_goal ?> orders here to earn: <span class="font-bold text-ink"><?= htmlspecialchars($s_label, ENT_QUOTES, 'UTF-8') ?></span></p>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <?php for ($si = 1; $si <= $s_goal; $si++): ?>
                            <span class="flex h-6 w-6 items-center justify-center rounded-full border text-[10px] font-bold <?= $si <= $s_cur ? 'border-accent bg-accent text-white' : 'border-line bg-surface text-muted' ?>">
                                <?= $si <= $s_cur ? '✓' : $si ?>
                            </span>
                        <?php endfor; ?>
                    </div>
                </div>
            <?php endif; ?>
            <script>
            document.getElementById('copy-coffee-run-btn')?.addEventListener('click', function () {
                const url = window.location.origin + this.dataset.runUrl;
                navigator.clipboard?.writeText(url).then(() => {
                    window.higoffeToast && window.higoffeToast('Coffee Run link copied — share it in friend chat!', 'success');
                }).catch(() => {
                    prompt('Share this Coffee Run link:', url);
                });
            });
            </script>
        </div>

        <!-- Page Tabs -->
        <div class="no-scrollbar flex items-center justify-between gap-1 overflow-x-auto border-t border-line px-3 sm:justify-start sm:px-4 lg:px-6" role="tablist">
            <?php
            $pageTabs = [
                'posts'   => 'Posts (' . count($posts) . ')',
                'menu'    => 'Menu (' . count($products) . ')',
                'sips'    => 'Sips (' . count($sip_posts) . ')',
                'reviews' => 'Reviews (' . count($reviews) . ')',
            ];
            foreach ($pageTabs as $tKey => $tLabel):
                $on = $initial_tab === $tKey;
            ?>
                <button type="button"
                        class="cafe-tab-btn shrink-0 border-b-2 px-4 py-3 text-xs font-extrabold transition <?= $on ? 'border-accent text-accent' : 'border-transparent text-muted hover:text-ink' ?>"
                        data-cafe-tab="<?= $tKey ?>">
                    <?= htmlspecialchars($tLabel, ENT_QUOTES, 'UTF-8') ?>
                </button>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- 2-Column Organized Content: Sticky Details Left + Tabbed Content Right -->
    <div class="mt-5 grid grid-cols-1 gap-5 lg:grid-cols-[320px_minmax(0,1fr)] lg:items-start">

        <!-- Left Sticky Details Column -->
        <aside class="space-y-4 lg:sticky lg:top-5">
            <div class="rounded-2xl border border-line bg-surface p-4">
                <h2 class="text-sm font-extrabold text-ink">Details</h2>
                <div class="mt-3 space-y-2.5 text-xs text-muted">
                    <div class="flex items-center gap-2.5">
                        <span class="text-amber-400 shrink-0"><?php icon('star-solid', 'w-4 h-4'); ?></span>
                        <div>
                            <?php render_stars(isset($cafe['rating_avg']) ? (float) $cafe['rating_avg'] : null, (int) ($cafe['rating_count'] ?? 0)); ?>
                        </div>
                    </div>

                    <?php if (!empty($cafe['address'])): ?>
                        <div class="flex items-start gap-2.5">
                            <span class="mt-0.5 text-accent shrink-0"><?php icon('map-pin-solid', 'w-4 h-4'); ?></span>
                            <div class="min-w-0 flex-1">
                                <p class="text-ink font-medium"><?= htmlspecialchars($cafe['address'], ENT_QUOTES, 'UTF-8') ?></p>
                                <?php if ($distance_km !== null): ?>
                                    <p class="mt-0.5 font-semibold text-accent"><?= number_format($distance_km, 1) ?> km away</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($cafe['latitude']) && !empty($cafe['longitude'])): ?>
                        <a href="https://www.google.com/maps/dir/?api=1&destination=<?= urlencode($cafe['latitude'] . ',' . $cafe['longitude']) ?>"
                           target="_blank" rel="noopener noreferrer"
                           class="inline-flex w-full items-center justify-center gap-1.5 rounded-xl border border-line bg-surface2 py-2 text-xs font-bold text-ink transition hover:border-accent hover:text-accent">
                            <?php icon('arrow-top-right', 'w-3.5 h-3.5'); ?> Get Directions
                        </a>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Menu Preview Card (quick jump to Menu tab) -->
            <?php if (!empty($products)): ?>
                <div class="rounded-2xl border border-line bg-surface p-4">
                    <div class="mb-3 flex items-center justify-between">
                        <h2 class="text-sm font-extrabold text-ink">Menu highlights</h2>
                        <button type="button" data-jump-tab="menu" class="text-xs font-bold text-accent hover:underline">See all (<?= count($products) ?>)</button>
                    </div>
                    <div class="space-y-2.5">
                        <?php foreach (array_slice($products, 0, 4) as $mp): ?>
                            <a href="/menu/view.php?id=<?= (string) $mp['product_id'] ?>" class="flex items-center gap-2.5 rounded-xl p-1 transition hover:bg-surface2">
                                <div class="h-10 w-10 shrink-0 overflow-hidden rounded-lg bg-surface2">
                                    <?php if (!empty($mp['image_url'])): ?>
                                        <img src="<?= htmlspecialchars(Uploads::mediaUrl($mp['image_url']), ENT_QUOTES, 'UTF-8') ?>" alt="" loading="lazy" class="h-full w-full object-cover">
                                    <?php else: ?>
                                        <div class="flex h-full w-full items-center justify-center text-muted"><?php icon('beaker', 'w-4 h-4'); ?></div>
                                    <?php endif; ?>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-xs font-bold text-ink"><?= htmlspecialchars($mp['product_name'], ENT_QUOTES, 'UTF-8') ?></p>
                                    <p class="text-[11px] font-bold text-accent">&#8369;<?= number_format((float) $mp['base_price'], 2) ?></p>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </aside>

        <!-- Right Tabbed Main Column -->
        <div class="min-w-0">

            <!-- TAB 1: POSTS (Scrollable Feed) -->
            <section id="cafe-pane-posts" class="cafe-tab-pane <?= $initial_tab === 'posts' ? '' : 'hidden' ?>">
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="text-base font-extrabold text-ink">Posts</h2>
                    <a href="/feed/create_post.php" class="inline-flex items-center gap-1 rounded-full border border-line bg-surface px-3.5 py-1.5 text-xs font-bold text-ink hover:border-accent hover:text-accent">
                        <?php icon('plus', 'w-3.5 h-3.5'); ?> Share a moment
                    </a>
                </div>
                <?php if (empty($posts)): ?>
                    <?php render_empty_state('photo', 'No posts yet', 'Be the first to share a moment at this café.'); ?>
                <?php else: ?>
                    <div id="cafe-posts-container" class="space-y-4">
                        <?php foreach ($posts as $post): ?>
                            <?php include __DIR__ . '/../feed/_post_card.php'; ?>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

            <!-- TAB 2: MENU -->
            <section id="cafe-pane-menu" class="cafe-tab-pane <?= $initial_tab === 'menu' ? '' : 'hidden' ?>">
                <div class="mb-3 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex items-baseline gap-2">
                        <h2 class="text-base font-extrabold text-ink">Menu</h2>
                        <span class="text-xs font-semibold text-muted"><?= count($products) ?> items</span>
                    </div>
                    <?php if (!empty($products)): ?>
                        <div class="relative w-full sm:w-64">
                            <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-muted">
                                <?php icon('magnifying-glass', 'w-4 h-4'); ?>
                            </span>
                            <input type="search" id="storefront-search" placeholder="Search menu…"
                                   class="w-full rounded-full border border-line bg-surface py-2 pl-9 pr-4 text-xs text-ink placeholder:text-muted focus:border-accent focus:outline-none">
                        </div>
                    <?php endif; ?>
                </div>

                <?php if (!empty($products) && count($categories) > 1): ?>
                    <div class="no-scrollbar mb-4 flex gap-1.5 overflow-x-auto pb-1" id="storefront-categories">
                        <?php foreach ($categories as $idx => $cat): ?>
                            <button type="button"
                                    data-cat="<?= htmlspecialchars($cat, ENT_QUOTES, 'UTF-8') ?>"
                                    class="store-cat-btn shrink-0 rounded-full px-3.5 py-1.5 text-xs font-bold transition <?= $idx === 0 ? 'bg-accent text-white shadow-sm' : 'border border-line bg-surface text-muted hover:text-ink' ?>">
                                <?= htmlspecialchars($cat, ENT_QUOTES, 'UTF-8') ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if (empty($products)): ?>
                    <?php render_empty_state('beaker', 'No menu items yet'); ?>
                <?php else: ?>
                    <div id="storefront-empty-filter" class="hidden rounded-2xl border border-line bg-surface p-8 text-center">
                        <p class="text-sm font-semibold text-muted">No items match your search.</p>
                        <button type="button" id="storefront-reset-btn" class="mt-3 rounded-full bg-accent px-4 py-2 text-xs font-bold text-white">Show all</button>
                    </div>

                    <div id="storefront-grid" class="grid grid-cols-2 gap-3 md:grid-cols-3 lg:gap-4">
                        <?php foreach ($products as $product):
                            $pid = (string) $product['product_id'];
                            $search_blob = strtolower($product['product_name'] . ' ' . ($product['description'] ?? '') . ' ' . $product['_category']);
                        ?>
                            <article class="store-product-card group flex flex-col overflow-hidden rounded-2xl border border-line bg-surface transition hover:-translate-y-0.5 hover:shadow-md"
                                     data-category="<?= htmlspecialchars($product['_category'], ENT_QUOTES, 'UTF-8') ?>"
                                     data-search="<?= htmlspecialchars($search_blob, ENT_QUOTES, 'UTF-8') ?>">
                                <a href="/menu/view.php?id=<?= $pid ?>" class="relative block aspect-[4/3] w-full overflow-hidden bg-surface2">
                                    <?php if (!empty($product['image_url'])): ?>
                                        <img src="<?= htmlspecialchars(Uploads::mediaUrl($product['image_url']), ENT_QUOTES, 'UTF-8') ?>"
                                             alt="<?= htmlspecialchars($product['product_name'], ENT_QUOTES, 'UTF-8') ?>"
                                             loading="lazy" decoding="async"
                                             class="h-full w-full object-cover transition duration-200 group-hover:scale-[1.03]">
                                    <?php else: ?>
                                        <div class="flex h-full w-full items-center justify-center text-muted">
                                            <?php icon('beaker', 'w-9 h-9'); ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if (!empty($product['rating_count'])): ?>
                                        <span class="absolute left-2 top-2 inline-flex items-center gap-0.5 rounded-full bg-surface/95 px-2 py-0.5 text-[10px] font-bold text-ink shadow-sm">
                                            <?php icon('star-solid', 'w-3 h-3 text-amber-400'); ?>
                                            <?= number_format((float) $product['rating_avg'], 1) ?>
                                        </span>
                                    <?php endif; ?>
                                </a>

                                <div class="flex flex-1 flex-col justify-between p-3 sm:p-3.5">
                                    <div>
                                        <a href="/menu/view.php?id=<?= $pid ?>" class="block">
                                            <h3 class="line-clamp-1 text-xs font-extrabold text-ink sm:text-sm group-hover:text-accent">
                                                <?= htmlspecialchars($product['product_name'], ENT_QUOTES, 'UTF-8') ?>
                                            </h3>
                                        </a>
                                        <?php if (!empty($product['description'])): ?>
                                            <p class="mt-1 line-clamp-2 text-[11px] leading-snug text-muted">
                                                <?= htmlspecialchars($product['description'], ENT_QUOTES, 'UTF-8') ?>
                                            </p>
                                        <?php endif; ?>
                                    </div>

                                    <div class="mt-3 flex items-center justify-between gap-2 border-t border-line pt-2">
                                        <div class="min-w-0">
                                            <p class="text-xs font-black text-ink sm:text-sm">
                                                &#8369;<?= number_format((float) $product['base_price'], 2) ?>
                                            </p>
                                            <p class="flex items-center gap-0.5 text-[10px] <?= !empty($product['liked_by_viewer']) ? 'text-accent font-semibold' : 'text-muted' ?>">
                                                <?php icon(!empty($product['liked_by_viewer']) ? 'heart-solid' : 'heart', 'w-3 h-3'); ?>
                                                <span><?= (int) ($product['like_count'] ?? 0) ?></span>
                                            </p>
                                        </div>

                                        <?php if ($is_customer): ?>
                                            <a href="/orders/quick_order.php?cafe_id=<?= $cafe_id ?>&product_id=<?= $pid ?>"
                                               class="shrink-0 rounded-full bg-accent px-3 py-1.5 text-[11px] font-bold text-white shadow-sm hover:opacity-90 transition">
                                                Order Now
                                            </a>
                                        <?php else: ?>
                                            <a href="/menu/view.php?id=<?= $pid ?>"
                                               class="shrink-0 text-[11px] font-bold text-accent hover:underline">
                                                View &rarr;
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

            <!-- TAB 3: SIPS (15s Videos) -->
            <section id="cafe-pane-sips" class="cafe-tab-pane <?= $initial_tab === 'sips' ? '' : 'hidden' ?>">
                <h2 class="mb-3 text-base font-extrabold text-ink">Sips</h2>
                <?php if (empty($sip_posts)): ?>
                    <?php render_empty_state('video-camera', 'No Sips yet', '15-second video clips from this café will appear here.'); ?>
                <?php else: ?>
                    <div class="space-y-4">
                        <?php foreach ($sip_posts as $post): ?>
                            <?php include __DIR__ . '/../feed/_post_card.php'; ?>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

            <!-- TAB 4: REVIEWS -->
            <section id="cafe-pane-reviews" class="cafe-tab-pane <?= $initial_tab === 'reviews' ? '' : 'hidden' ?>">
                <h2 class="mb-3 text-base font-extrabold text-ink">Reviews</h2>
                <div class="space-y-3">
                    <?php if ($review_error !== ''): ?>
                        <script>document.addEventListener('DOMContentLoaded', function () { window.higoffeToast(<?= json_encode($review_error, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>, 'error'); });</script>
                    <?php endif; ?>

                    <?php if ($is_customer): ?>
                        <?php if ($can_review): ?>
                            <form method="post" class="rounded-2xl border border-line bg-surface p-4">
                                <input type="hidden" name="action" value="submit_review">
                                <p class="mb-2 text-xs font-bold uppercase tracking-wide text-muted"><?= $own_review ? 'Update your review' : 'Write a review' ?></p>
                                <div class="flex items-center gap-3">
                                    <select name="rating" required class="rounded-xl border border-line bg-surface2 p-2 text-sm text-ink focus:border-accent focus:outline-none">
                                        <option value="">Rating</option>
                                        <?php for ($i = 5; $i >= 1; $i--): ?>
                                            <option value="<?= $i ?>" <?= $own_review && (int) $own_review['rating'] === $i ? 'selected' : '' ?>><?= $i ?> star<?= $i > 1 ? 's' : '' ?></option>
                                        <?php endfor; ?>
                                    </select>
                                    <span class="text-[11px] text-muted">Verified — you've ordered here</span>
                                </div>
                                <textarea name="review_text" rows="2" maxlength="1000" placeholder="How was it?" class="mt-2 w-full rounded-xl border border-line bg-surface2 p-2.5 text-sm text-ink focus:border-accent focus:outline-none"><?= htmlspecialchars($own_review['review_text'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                                <button type="submit" class="mt-2 rounded-full bg-accent px-4 py-2 text-xs font-bold text-white hover:opacity-90"><?= $own_review ? 'Update review' : 'Post review' ?></button>
                            </form>
                        <?php else: ?>
                            <p class="rounded-2xl border border-line bg-surface p-3.5 text-xs text-muted">Reviews are from verified customers only — complete an order with this café to leave one.</p>
                        <?php endif; ?>
                    <?php endif; ?>

                    <?php if (empty($reviews)): ?>
                        <?php render_empty_state('star', 'No reviews yet'); ?>
                    <?php else: ?>
                        <?php foreach ($reviews as $review): ?>
                            <div class="rounded-2xl border border-line bg-surface p-4">
                                <div class="flex items-center gap-2.5">
                                    <?php render_avatar($review['reviewer_avatar_url'] ?? null, $review['reviewer_name'], 'w-8 h-8'); ?>
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-[13px] font-bold text-ink"><?= htmlspecialchars($review['reviewer_name'], ENT_QUOTES, 'UTF-8') ?></p>
                                        <p class="text-[10px] text-muted"><?= htmlspecialchars(time_ago($review['created_at']), ENT_QUOTES, 'UTF-8') ?> &middot; Verified order</p>
                                    </div>
                                    <span class="inline-flex shrink-0 items-center gap-0.5">
                                        <?php for ($i = 1; $i <= 5; $i++): ?>
                                            <?php icon($i <= (int) $review['rating'] ? 'star-solid' : 'star', 'w-3.5 h-3.5 ' . ($i <= (int) $review['rating'] ? 'text-amber-400' : 'text-muted/40')); ?>
                                        <?php endfor; ?>
                                    </span>
                                </div>
                                <?php if (!empty($review['review_text'])): ?>
                                    <p class="mt-2 whitespace-pre-wrap text-sm text-ink"><?= htmlspecialchars($review['review_text'], ENT_QUOTES, 'UTF-8') ?></p>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </div>
</div>

<script>
(function () {
    // Page tabs (Posts | Menu | Sips | Reviews)
    function activateTab(tabKey) {
        document.querySelectorAll('.cafe-tab-btn').forEach(b => {
            const on = b.dataset.cafeTab === tabKey;
            b.className = 'cafe-tab-btn shrink-0 border-b-2 px-4 py-3 text-xs font-extrabold transition ' +
                (on ? 'border-accent text-accent' : 'border-transparent text-muted hover:text-ink');
        });
        document.querySelectorAll('.cafe-tab-pane').forEach(p => {
            p.classList.toggle('hidden', p.id !== 'cafe-pane-' + tabKey);
        });
        const url = new URL(window.location.href);
        url.searchParams.set('tab', tabKey);
        window.history.replaceState({}, '', url.toString());
    }

    document.querySelectorAll('.cafe-tab-btn').forEach(btn => {
        btn.addEventListener('click', () => activateTab(btn.dataset.cafeTab));
    });
    document.querySelectorAll('[data-jump-tab]').forEach(btn => {
        btn.addEventListener('click', () => {
            activateTab(btn.dataset.jumpTab);
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
    });

    // Menu search & category filter
    const search = document.getElementById('storefront-search');
    const grid   = document.getElementById('storefront-grid');
    const empty  = document.getElementById('storefront-empty-filter');
    const reset  = document.getElementById('storefront-reset-btn');
    if (grid) {
        let activeCat = 'All';
        function filterMenu() {
            const q = search ? search.value.trim().toLowerCase() : '';
            let shown = 0;
            grid.querySelectorAll('.store-product-card').forEach(card => {
                const matchCat = activeCat === 'All' || card.dataset.category === activeCat;
                const matchQ   = q === '' || (card.dataset.search || '').includes(q);
                const show = matchCat && matchQ;
                card.classList.toggle('hidden', !show);
                if (show) shown++;
            });
            if (empty) empty.classList.toggle('hidden', shown > 0);
        }
        document.querySelectorAll('.store-cat-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                activeCat = btn.dataset.cat;
                document.querySelectorAll('.store-cat-btn').forEach(b => {
                    const active = b === btn;
                    b.className = 'store-cat-btn shrink-0 rounded-full px-3.5 py-1.5 text-xs font-bold transition ' +
                        (active ? 'bg-accent text-white shadow-sm' : 'border border-line bg-surface text-muted hover:text-ink');
                });
                filterMenu();
            });
        });
        if (search) search.addEventListener('input', filterMenu);
        if (reset) {
            reset.addEventListener('click', () => {
                if (search) search.value = '';
                document.querySelector('.store-cat-btn[data-cat="All"]')?.click();
            });
        }
    }

    // Post interactions inside Posts & Sips tabs
    document.addEventListener('click', async function (e) {
        const card = e.target.closest('.feed-post-card');
        if (!card) return;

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
            navigator.clipboard.writeText(url).then(() => window.higoffeToast && window.higoffeToast('Link copied!', 'success'));
            return;
        }
        const cmtBtn = e.target.closest('.comment-toggle');
        if (cmtBtn) {
            const sec = card.querySelector('.comment-section');
            if (sec) {
                sec.classList.toggle('hidden');
                if (!sec.classList.contains('hidden')) sec.querySelector('.comment-input')?.focus();
            }
            return;
        }
        const saveBtn = e.target.closest('.save-btn');
        if (saveBtn) {
            const out = saveBtn.querySelector('.bookmark-outline');
            const sol = saveBtn.querySelector('.bookmark-solid');
            const res = await fetch('/feed/save.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'post_id=' + encodeURIComponent(saveBtn.dataset.postId)
            });
            const data = await res.json();
            if (res.ok && data.ok) {
                saveBtn.classList.toggle('text-accent', data.saved);
                saveBtn.classList.toggle('text-muted', !data.saved);
                out.classList.toggle('hidden', data.saved);
                sol.classList.toggle('hidden', !data.saved);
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
            if (res.ok) {
                likeBtn.querySelector('.like-count').textContent = data.like_count;
                likeBtn.classList.toggle('text-accent', data.liked);
                likeBtn.classList.toggle('text-muted', !data.liked);
                likeBtn.querySelector('.heart-outline').classList.toggle('hidden', data.liked);
                likeBtn.querySelector('.heart-solid').classList.toggle('hidden', !data.liked);
            }
        }
    });

    document.addEventListener('submit', async function (e) {
        const form = e.target.closest('.feed-post-card .comment-form');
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
        if (res.ok && data.success) {
            const card = form.closest('.feed-post-card');
            const list = card.querySelector('.comment-list');
            const row = document.createElement('div');
            row.className = 'flex items-start gap-2';
            const p = document.createElement('p');
            p.className = 'rounded-xl bg-surface2 px-3 py-1.5 text-xs text-ink';
            const strong = document.createElement('span');
            strong.className = 'font-bold';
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
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
