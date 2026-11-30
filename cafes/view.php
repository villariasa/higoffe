<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/Cafe.php';
require_once __DIR__ . '/../models/Product.php';
require_once __DIR__ . '/../models/Post.php';
require_once __DIR__ . '/../models/PostImage.php';
require_once __DIR__ . '/../models/Follow.php';
require_once __DIR__ . '/../models/CafeReview.php';
require_once __DIR__ . '/../models/Notification.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/components.php';

$cafe_id = (int) ($_GET['id'] ?? 0);

$pdo = (new Database())->connect();
$cafeModel = new Cafe($pdo);
$cafe = $cafeModel->getById($cafe_id);

if (!$cafe) {
    header("Location: /cafes/discover.php");
    exit;
}

$is_customer = $_SESSION['role'] === 'customer';

if ($is_customer && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_follow') {
    $followModel = new Follow($pdo);
    $followModel->toggle((int) $_SESSION['user_id'], $cafe_id);
    header("Location: /cafes/view.php?id={$cafe_id}");
    exit;
}

$reviewModel = new CafeReview($pdo);
$can_review = $is_customer && $reviewModel->canReview((int) $_SESSION['user_id'], $cafe_id);
$review_error = '';

if ($is_customer && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit_review') {
    $rating = (int) ($_POST['rating'] ?? 0);
    $review_text = (string) trim($_POST['review_text'] ?? '');
    if (!$can_review) {
        $review_error = 'You can only review cafés where you have a completed order.';
    } elseif ($rating < 1 || $rating > 5) {
        $review_error = 'Pick a rating from 1 to 5.';
    } else {
        $reviewModel->upsert($cafe_id, (int) $_SESSION['user_id'], $rating, $review_text);
        if ((int) $cafe['owner_user_id'] !== (int) $_SESSION['user_id']) {
            (new Notification($pdo))->create(
                (int) $cafe['owner_user_id'],
                $_SESSION['full_name'] . ' left a ' . $rating . '-star review on ' . $cafe['cafe_name'] . '.',
                '/cafes/view.php?id=' . $cafe_id
            );
        }
        header("Location: /cafes/view.php?id={$cafe_id}");
        exit;
    }
}

$reviews = $reviewModel->getForCafe($cafe_id);
$own_review = $is_customer ? $reviewModel->getOwn($cafe_id, (int) $_SESSION['user_id']) : null;

$productModel = new Product($pdo);
$products = $productModel->getAvailableByCafe($cafe_id, (int) $_SESSION['user_id']);

$postModel = new Post($pdo);
$posts = $postModel->getFeed((int) $_SESSION['user_id'], $cafe_id);
$images_by_post = (new PostImage($pdo))->getForPosts(array_column($posts, 'post_id'));

$is_following = false;
if ($is_customer) {
    $followModel = new Follow($pdo);
    $is_following = $followModel->isFollowing((int) $_SESSION['user_id'], $cafe_id);
}

$lat = isset($_GET['lat']) && is_numeric($_GET['lat']) ? (float) $_GET['lat'] : null;
$lng = isset($_GET['lng']) && is_numeric($_GET['lng']) ? (float) $_GET['lng'] : null;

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

$wants_location = true;
$no_shell = true;
require_once __DIR__ . '/../includes/header.php';
?>

<div class="mx-auto max-w-6xl px-4 pb-24 pt-3 lg:px-6 lg:pb-12">

    <!-- Storefront Cover Banner -->
    <div class="relative h-44 w-full overflow-hidden rounded-2xl bg-stone-200 shadow-sm sm:h-56 lg:h-[290px] lg:rounded-3xl">
        <?php if (!empty($cafe['cover_url'])): ?>
            <img src="<?= htmlspecialchars($cafe['cover_url'], ENT_QUOTES, 'UTF-8') ?>"
                 alt="<?= htmlspecialchars($cafe['cafe_name'], ENT_QUOTES, 'UTF-8') ?>"
                 class="h-full w-full object-cover">
            <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-black/25 via-transparent to-transparent"></div>
        <?php else: ?>
            <div class="flex h-full w-full items-center justify-center bg-coffee/15 text-coffee">
                <?php icon('storefront', 'w-14 h-14'); ?>
            </div>
        <?php endif; ?>

        <a href="/cafes/discover.php" aria-label="Back"
           class="absolute left-3 top-3 flex h-9 w-9 items-center justify-center rounded-full bg-white/95 text-stone-700 shadow-md lg:hidden">
            <?php icon('arrow-left', 'w-5 h-5'); ?>
        </a>
    </div>

    <!-- Profile Header Card (cleanly positioned below cover; only logo slightly overlaps) -->
    <div class="mt-3 rounded-2xl border border-stone-100 bg-white p-4 shadow-sm sm:p-5 lg:rounded-3xl lg:p-6">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div class="flex items-start gap-3.5 sm:gap-4 min-w-0">
                <div class="-mt-10 h-16 w-16 shrink-0 overflow-hidden rounded-2xl border-4 border-white bg-stone-100 shadow-md sm:-mt-12 sm:h-20 sm:w-20 lg:-mt-14 lg:h-24 lg:w-24">
                    <?php if (!empty($cafe['logo_url'])): ?>
                        <img src="<?= htmlspecialchars($cafe['logo_url'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="h-full w-full object-cover">
                    <?php else: ?>
                        <div class="flex h-full w-full items-center justify-center bg-coffee text-2xl font-extrabold text-white">
                            <?= htmlspecialchars(mb_substr($cafe['cafe_name'], 0, 1), ENT_QUOTES, 'UTF-8') ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="text-lg font-black tracking-tight text-stone-900 sm:text-xl lg:text-2xl">
                            <?= htmlspecialchars($cafe['cafe_name'], ENT_QUOTES, 'UTF-8') ?>
                        </h1>
                        <?php if ($cafe['is_verified']): ?>
                            <span title="Verified Café" class="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-bold text-accent">
                                <?php icon('check-badge-solid', 'w-3.5 h-3.5 text-accent'); ?> Verified
                            </span>
                        <?php endif; ?>
                    </div>

                    <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-stone-500">
                        <div class="flex items-center">
                            <?php render_stars(isset($cafe['rating_avg']) ? (float) $cafe['rating_avg'] : null, (int) ($cafe['rating_count'] ?? 0)); ?>
                        </div>
                        <?php if (!empty($cafe['address'])): ?>
                            <span class="flex items-center gap-1">
                                <?php icon('map-pin-solid', 'w-3.5 h-3.5 text-accent'); ?>
                                <?= htmlspecialchars($cafe['address'], ENT_QUOTES, 'UTF-8') ?>
                            </span>
                        <?php endif; ?>
                        <?php if ($distance_km !== null): ?>
                            <span class="rounded-full bg-cream px-2 py-0.5 text-[11px] font-bold text-coffee">
                                <?= number_format($distance_km, 1) ?> km away
                            </span>
                        <?php endif; ?>
                        <?php if (!empty($cafe['latitude']) && !empty($cafe['longitude'])): ?>
                            <a href="https://www.google.com/maps/dir/?api=1&destination=<?= urlencode($cafe['latitude'] . ',' . $cafe['longitude']) ?>"
                               target="_blank" rel="noopener noreferrer"
                               class="inline-flex items-center gap-1 font-bold text-accent hover:underline">
                                <?php icon('arrow-top-right', 'w-3 h-3'); ?> Directions
                            </a>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($cafe['description'])): ?>
                        <p class="mt-2 max-w-2xl text-xs leading-relaxed text-stone-600 sm:text-sm">
                            <?= nl2br(htmlspecialchars($cafe['description'], ENT_QUOTES, 'UTF-8')) ?>
                        </p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Actions -->
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <?php if ($is_customer): ?>
                    <form method="post" class="flex-1 sm:flex-initial">
                        <input type="hidden" name="action" value="toggle_follow">
                        <button type="submit"
                                class="w-full sm:w-auto rounded-full px-5 py-2.5 text-xs font-bold transition <?= $is_following ? 'border border-stone-300 bg-white text-stone-700 hover:bg-stone-50' : 'border border-coffee bg-white text-coffee hover:bg-cream' ?>">
                            <?= $is_following ? 'Following' : 'Follow' ?>
                        </button>
                    </form>
                    <form method="post" action="/chat/start.php" class="flex-1 sm:flex-initial">
                        <input type="hidden" name="cafe_id" value="<?= $cafe_id ?>">
                        <button type="submit"
                                class="w-full sm:w-auto rounded-full bg-accent px-5 py-2.5 text-xs font-bold text-white shadow-sm hover:opacity-95 active:scale-[0.99] transition">
                            Chat &amp; Order
                        </button>
                    </form>
                <?php endif; ?>
                <form method="post" action="/reports/submit.php" class="report-form">
                    <input type="hidden" name="target_type" value="cafe">
                    <input type="hidden" name="target_id" value="<?= $cafe_id ?>">
                    <input type="hidden" name="return_to" value="/cafes/view.php?id=<?= $cafe_id ?>">
                    <input type="hidden" name="reason" class="reason-input">
                    <button type="submit" title="Report café"
                            class="rounded-full border border-stone-200 px-3 py-2 text-[11px] font-semibold text-stone-400 hover:border-red-200 hover:text-red-500">
                        Report
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Menu Section -->
    <section class="mt-6">
        <div class="mb-3 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-baseline gap-2">
                <h2 class="text-lg font-extrabold text-stone-900">Menu</h2>
                <span class="text-xs font-semibold text-stone-400"><?= count($products) ?> items</span>
            </div>
            <?php if (!empty($products)): ?>
                <div class="relative w-full sm:w-64">
                    <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-stone-400">
                        <?php icon('magnifying-glass', 'w-4 h-4'); ?>
                    </span>
                    <input type="search" id="storefront-search" placeholder="Search menu…"
                           class="w-full rounded-full border border-stone-200 bg-white py-2 pl-9 pr-4 text-xs text-stone-800 placeholder:text-stone-400 focus:border-coffee focus:outline-none">
                </div>
            <?php endif; ?>
        </div>

        <?php if (!empty($products) && count($categories) > 1): ?>
            <div class="no-scrollbar mb-4 flex gap-1.5 overflow-x-auto pb-1" id="storefront-categories">
                <?php foreach ($categories as $idx => $cat): ?>
                    <button type="button"
                            data-cat="<?= htmlspecialchars($cat, ENT_QUOTES, 'UTF-8') ?>"
                            class="store-cat-btn shrink-0 rounded-full px-3.5 py-1.5 text-xs font-bold transition <?= $idx === 0 ? 'bg-coffee text-white shadow-sm' : 'border border-stone-200 bg-white text-stone-600 hover:border-coffee/40' ?>">
                        <?= htmlspecialchars($cat, ENT_QUOTES, 'UTF-8') ?>
                    </button>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (empty($products)): ?>
            <?php render_empty_state('beaker', 'No menu items yet'); ?>
        <?php else: ?>
            <div id="storefront-empty-filter" class="hidden rounded-2xl border border-stone-100 bg-white p-8 text-center">
                <p class="text-sm font-semibold text-stone-600">No items match your search.</p>
                <button type="button" id="storefront-reset-btn" class="mt-3 rounded-full bg-coffee px-4 py-2 text-xs font-bold text-white">Show all</button>
            </div>

            <div id="storefront-grid" class="grid grid-cols-2 gap-3 md:grid-cols-3 lg:grid-cols-4 lg:gap-4">
                <?php foreach ($products as $product):
                    $pid = (int) $product['product_id'];
                    $search_blob = strtolower($product['product_name'] . ' ' . ($product['description'] ?? '') . ' ' . $product['_category']);
                ?>
                    <article class="store-product-card group flex flex-col overflow-hidden rounded-2xl border border-stone-100 bg-white shadow-sm transition hover:-translate-y-0.5 hover:shadow-md"
                             data-category="<?= htmlspecialchars($product['_category'], ENT_QUOTES, 'UTF-8') ?>"
                             data-search="<?= htmlspecialchars($search_blob, ENT_QUOTES, 'UTF-8') ?>">
                        <a href="/menu/view.php?id=<?= $pid ?>" class="relative block aspect-[4/3] w-full overflow-hidden bg-stone-100">
                            <?php if (!empty($product['image_url'])): ?>
                                <img src="<?= htmlspecialchars($product['image_url'], ENT_QUOTES, 'UTF-8') ?>"
                                     alt="<?= htmlspecialchars($product['product_name'], ENT_QUOTES, 'UTF-8') ?>"
                                     loading="lazy" decoding="async"
                                     class="h-full w-full object-cover transition duration-200 group-hover:scale-[1.03]">
                            <?php else: ?>
                                <div class="flex h-full w-full items-center justify-center text-stone-300">
                                    <?php icon('beaker', 'w-9 h-9'); ?>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($product['rating_count'])): ?>
                                <span class="absolute left-2 top-2 inline-flex items-center gap-0.5 rounded-full bg-white/95 px-2 py-0.5 text-[10px] font-bold text-stone-800 shadow-sm">
                                    <?php icon('star-solid', 'w-3 h-3 text-amber-400'); ?>
                                    <?= number_format((float) $product['rating_avg'], 1) ?>
                                </span>
                            <?php endif; ?>
                        </a>

                        <div class="flex flex-1 flex-col justify-between p-3 sm:p-3.5">
                            <div>
                                <a href="/menu/view.php?id=<?= $pid ?>" class="block">
                                    <h3 class="line-clamp-1 text-xs font-extrabold text-stone-900 sm:text-sm group-hover:text-coffee">
                                        <?= htmlspecialchars($product['product_name'], ENT_QUOTES, 'UTF-8') ?>
                                    </h3>
                                </a>
                                <?php if (!empty($product['description'])): ?>
                                    <p class="mt-1 line-clamp-2 text-[11px] leading-snug text-stone-500">
                                        <?= htmlspecialchars($product['description'], ENT_QUOTES, 'UTF-8') ?>
                                    </p>
                                <?php endif; ?>
                            </div>

                            <div class="mt-3 flex items-center justify-between gap-2 pt-2 border-t border-stone-100">
                                <div class="min-w-0">
                                    <p class="text-xs font-black text-coffee-dark sm:text-sm">
                                        &#8369;<?= number_format((float) $product['base_price'], 2) ?>
                                    </p>
                                    <p class="flex items-center gap-0.5 text-[10px] <?= !empty($product['liked_by_viewer']) ? 'text-accent font-semibold' : 'text-stone-400' ?>">
                                        <?php icon(!empty($product['liked_by_viewer']) ? 'heart-solid' : 'heart', 'w-3 h-3'); ?>
                                        <span><?= (int) ($product['like_count'] ?? 0) ?></span>
                                    </p>
                                </div>

                                <?php if ($is_customer): ?>
                                    <a href="/orders/quick_order.php?cafe_id=<?= $cafe_id ?>&product_id=<?= $pid ?>"
                                       class="shrink-0 rounded-full bg-accent px-3 py-1.5 text-[11px] font-bold text-white shadow-sm hover:opacity-90 active:scale-95 transition">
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

    <!-- Reviews & Posts (2-column on desktop, stacked on mobile) -->
    <div class="mt-8 grid grid-cols-1 gap-6 lg:grid-cols-12">
        <!-- Reviews -->
        <section class="lg:col-span-5">
            <h2 class="mb-3 text-base font-extrabold text-stone-900">Reviews</h2>
            <div class="space-y-2.5">
                <?php if ($review_error !== ''): ?>
                    <script>document.addEventListener('DOMContentLoaded', function () { window.higoffeToast(<?= json_encode($review_error, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>, 'error'); });</script>
                <?php endif; ?>

                <?php if ($is_customer): ?>
                    <?php if ($can_review): ?>
                        <form method="post" class="rounded-2xl border border-stone-100 bg-white p-4 shadow-sm">
                            <input type="hidden" name="action" value="submit_review">
                            <p class="mb-2 text-xs font-bold uppercase tracking-wide text-stone-400"><?= $own_review ? 'Update your review' : 'Write a review' ?></p>
                            <div class="flex items-center gap-3">
                                <select name="rating" required class="rounded-xl border border-stone-200 bg-cream p-2 text-sm focus:border-coffee focus:outline-none">
                                    <option value="">Rating</option>
                                    <?php for ($i = 5; $i >= 1; $i--): ?>
                                        <option value="<?= $i ?>" <?= $own_review && (int) $own_review['rating'] === $i ? 'selected' : '' ?>><?= $i ?> star<?= $i > 1 ? 's' : '' ?></option>
                                    <?php endfor; ?>
                                </select>
                                <span class="text-[11px] text-stone-400">Verified — you've ordered here</span>
                            </div>
                            <textarea name="review_text" rows="2" maxlength="1000" placeholder="How was it?" class="mt-2 w-full rounded-xl border border-stone-200 bg-cream p-2.5 text-sm focus:border-coffee focus:outline-none"><?= htmlspecialchars($own_review['review_text'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                            <button type="submit" class="mt-2 rounded-full bg-accent px-4 py-2 text-xs font-bold text-white hover:opacity-90"><?= $own_review ? 'Update review' : 'Post review' ?></button>
                        </form>
                    <?php else: ?>
                        <p class="rounded-2xl border border-stone-100 bg-white p-3.5 text-xs text-stone-500">Reviews are from verified customers only — complete an order with this café to leave one.</p>
                    <?php endif; ?>
                <?php endif; ?>

                <?php if (empty($reviews)): ?>
                    <?php render_empty_state('star', 'No reviews yet'); ?>
                <?php else: ?>
                    <?php foreach ($reviews as $review): ?>
                        <div class="rounded-2xl border border-stone-100 bg-white p-4 shadow-sm">
                            <div class="flex items-center gap-2.5">
                                <?php render_avatar($review['reviewer_avatar_url'] ?? null, $review['reviewer_name'], 'w-8 h-8'); ?>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-[13px] font-bold text-stone-900"><?= htmlspecialchars($review['reviewer_name'], ENT_QUOTES, 'UTF-8') ?></p>
                                    <p class="text-[10px] text-stone-400"><?= htmlspecialchars(time_ago($review['created_at']), ENT_QUOTES, 'UTF-8') ?> · Verified order</p>
                                </div>
                                <span class="inline-flex shrink-0 items-center gap-0.5">
                                    <?php for ($i = 1; $i <= 5; $i++): ?>
                                        <?php icon($i <= (int) $review['rating'] ? 'star-solid' : 'star', 'w-3.5 h-3.5 ' . ($i <= (int) $review['rating'] ? 'text-amber-400' : 'text-stone-300')); ?>
                                    <?php endfor; ?>
                                </span>
                            </div>
                            <?php if (!empty($review['review_text'])): ?>
                                <p class="mt-2 whitespace-pre-wrap text-sm text-stone-700"><?= htmlspecialchars($review['review_text'], ENT_QUOTES, 'UTF-8') ?></p>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </section>

        <!-- Posts -->
        <section class="lg:col-span-7">
            <h2 class="mb-3 text-base font-extrabold text-stone-900">Posts</h2>
            <?php if (empty($posts)): ?>
                <?php render_empty_state('photo', 'No posts yet'); ?>
            <?php else: ?>
                <div class="space-y-3">
                    <?php foreach ($posts as $post): ?>
                        <article class="rounded-2xl border border-stone-100 bg-white p-4 shadow-sm">
                            <?php if (!empty($post['caption'])): ?>
                                <p class="whitespace-pre-wrap text-sm text-stone-800"><?= htmlspecialchars($post['caption'], ENT_QUOTES, 'UTF-8') ?></p>
                            <?php endif; ?>
                            <?php render_post_media($post, $images_by_post[$post['post_id']] ?? []); ?>
                            <p class="mt-2 flex items-center gap-3 text-[11px] text-stone-400">
                                <span class="flex items-center gap-1"><?php icon('heart', 'w-3.5 h-3.5'); ?><?= (int) $post['like_count'] ?></span>
                                <span class="flex items-center gap-1"><?php icon('chat-bubble', 'w-3.5 h-3.5'); ?><?= (int) $post['comment_count'] ?></span>
                            </p>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
</div>

<script>
(function () {
    const search = document.getElementById('storefront-search');
    const grid   = document.getElementById('storefront-grid');
    const empty  = document.getElementById('storefront-empty-filter');
    const reset  = document.getElementById('storefront-reset-btn');
    if (!grid) return;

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
                    (active ? 'bg-coffee text-white shadow-sm' : 'border border-stone-200 bg-white text-stone-600 hover:border-coffee/40');
            });
            filterMenu();
        });
    });

    if (search) search.addEventListener('input', filterMenu);
    if (reset) {
        reset.addEventListener('click', () => {
            if (search) search.value = '';
            const allBtn = document.querySelector('.store-cat-btn[data-cat="All"]');
            if (allBtn) allBtn.click();
        });
    }
})();
</script>
<script src="/includes/location.js"></script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
