<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/Cafe.php';
require_once __DIR__ . '/../models/Product.php';
require_once __DIR__ . '/../includes/session_bootstrap.php';
higoffe_session_start();
require_once __DIR__ . '/../includes/components.php';

$is_guest = empty($_SESSION['user_id']) || ctype_digit((string) $_SESSION['user_id']);
$keyword = (string) trim($_GET['q'] ?? '');
$filter  = (string) trim($_GET['filter'] ?? '');
$vibe    = (string) trim($_GET['vibe'] ?? '');
if ($vibe !== '' && !isset(Cafe::AMENITY_LABELS[$vibe])) {
    $vibe = '';
}
$raw_lat = $_GET['lat'] ?? $_COOKIE['higoffe_lat'] ?? null;
$raw_lng = $_GET['lng'] ?? $_COOKIE['higoffe_lng'] ?? null;
$lat     = ($raw_lat !== null && is_numeric($raw_lat)) ? (float) $raw_lat : null;
$lng     = ($raw_lng !== null && is_numeric($raw_lng)) ? (float) $raw_lng : null;

$pdo = (new Database())->connect();
$cafeModel = new Cafe($pdo);

if ($vibe !== '') {
    $cafes = $cafeModel->filterByAmenity($vibe, $lat, $lng);
} elseif ($filter === 'nearby' && $lat !== null && $lng !== null) {
    $cafes = $cafeModel->getNearby($lat, $lng, 50);
} elseif ($keyword !== '') {
    $cafes = $cafeModel->search($keyword, $lat, $lng);
} else {
    $cafes = $cafeModel->getAll($lat, $lng);
}

$productModel = new Product($pdo);
$trending = ($keyword === '' && $filter !== 'nearby' && $vibe === '') ? $productModel->getTrending(10) : [];

$chips = ['Coffee', 'Milk Tea', 'Matcha', 'Frappe', 'Pastries'];
$coords_query = ($lat !== null && $lng !== null) ? '&lat=' . urlencode((string) $lat) . '&lng=' . urlencode((string) $lng) : '';

$wants_location = true;
$full_width = $is_guest;
require_once __DIR__ . '/../includes/header.php';
?>

<?php if ($is_guest): ?>
    <div class="border-b border-line bg-surface px-4 py-3 lg:px-8">
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-3">
            <a href="/auth/login.php" class="flex items-center gap-2">
                <img src="/assets/images/logo-nav.png" alt="Higoffe" class="h-6 w-auto dark:hidden">
                <img src="/assets/images/logo-nav-light.png" alt="Higoffe" class="hidden h-6 w-auto dark:block">
            </a>
            <div class="flex items-center gap-2">
                <a href="/auth/login.php" class="rounded-full border border-line px-4 py-1.5 text-xs font-bold text-ink hover:border-accent">Log in</a>
                <a href="/auth/login.php?mode=signup" class="rounded-full bg-accent px-4 py-1.5 text-xs font-bold text-white hover:opacity-95">Join Higoffe</a>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="px-4 pt-3 lg:px-6 lg:pt-6 lg:max-w-2xl">
    <?php render_search_bar('/cafes/discover.php', 'Search cafés...', $keyword); ?>
</div>

<!-- Filter chips (Nearby + Vibe/Amenities + Drink categories) -->
<div class="no-scrollbar mt-3 flex gap-2 overflow-x-auto px-4 lg:px-6">
    <a href="/cafes/discover.php?filter=nearby<?= $coords_query ?>"
       class="location-chip shrink-0 flex items-center gap-1 rounded-full px-3.5 py-1.5 text-xs font-semibold transition-colors <?= $filter === 'nearby' ? 'bg-accent text-white' : 'bg-white text-stone-600 border border-stone-200 hover:border-coffee' ?>">
        <?php icon('map-pin-solid', 'w-3 h-3 ' . ($filter === 'nearby' ? 'text-white' : 'text-accent')); ?>
        Nearby
    </a>
    <?php foreach (Cafe::AMENITY_LABELS as $ak => $alabel): ?>
        <?php $is_vibe_active = $vibe === $ak; ?>
        <a href="/cafes/discover.php?vibe=<?= urlencode($ak) ?><?= $coords_query ?>"
           class="shrink-0 rounded-full px-3.5 py-1.5 text-xs font-semibold transition-colors <?= $is_vibe_active ? 'bg-accent text-white' : 'bg-white text-stone-600 border border-stone-200 hover:border-coffee' ?>">
            <?= htmlspecialchars($alabel, ENT_QUOTES, 'UTF-8') ?>
        </a>
    <?php endforeach; ?>
    <?php foreach ($chips as $chip): ?>
        <?php $is_chip_active = strcasecmp($chip, $keyword) === 0; ?>
        <a href="/cafes/discover.php?q=<?= urlencode($chip) ?><?= $coords_query ?>"
           class="shrink-0 rounded-full px-3.5 py-1.5 text-xs font-semibold <?= $is_chip_active ? 'bg-coffee text-white' : 'bg-white text-stone-600 border border-stone-200' ?>">
            <?= htmlspecialchars($chip, ENT_QUOTES, 'UTF-8') ?>
        </a>
    <?php endforeach; ?>
</div>

<?php if (!empty($trending)): ?>
    <section class="mt-5 lg:mt-8">
        <?php render_section_header('Trending drinks'); ?>
        <div class="no-scrollbar flex gap-3 overflow-x-auto px-4 lg:grid lg:grid-cols-5 lg:gap-4 lg:overflow-visible lg:px-6">
            <?php foreach ($trending as $product): ?>
                <?php render_drink_card($product); ?>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<section class="mt-5 lg:mt-8">
    <?php 
    if ($vibe !== '') {
        $section_title = (Cafe::AMENITY_LABELS[$vibe] ?? 'Filtered') . ' cafés';
    } elseif ($filter === 'nearby') {
        $section_title = 'Cafés near you';
    } elseif ($keyword !== '') {
        $section_title = 'Results for "' . $keyword . '"';
    } else {
        $section_title = 'All cafés';
    }
    render_section_header($section_title);
    ?>

    <?php if (empty($cafes)): ?>
        <?php render_empty_state('magnifying-glass', $filter === 'nearby' ? 'No cafés nearby' : 'No cafés found', $filter === 'nearby' ? 'No cafés with location data found near you yet.' : 'Try a different search or browse the categories above.'); ?>
    <?php else: ?>
        <div class="divide-y divide-stone-100 border-y border-stone-100 lg:grid lg:grid-cols-2 lg:gap-4 lg:divide-y-0 lg:border-0 lg:px-6">
            <?php foreach ($cafes as $cafe): ?>
                <?php render_cafe_card_list($cafe); ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<script src="/includes/location.js"></script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
