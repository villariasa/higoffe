<?php
// Reusable UI components for the mobile+desktop layout. Heroicons only
// (via includes/icons.php) — no emoji. Pure presentation.
require_once __DIR__ . '/icons.php';
require_once __DIR__ . '/../config/Uploads.php';

// Relative post age: "Just now", "5 mins ago", "3 hrs ago", "2 days
// ago", then the actual date past a week.
function time_ago(string $timestamp): string {
    $seconds = time() - strtotime($timestamp);
    if ($seconds < 60) return 'Just now';
    if ($seconds < 3600) { $m = intdiv($seconds, 60); return $m . ($m === 1 ? ' min ago' : ' mins ago'); }
    if ($seconds < 86400) { $h = intdiv($seconds, 3600); return $h . ($h === 1 ? ' hr ago' : ' hrs ago'); }
    if ($seconds < 604800) { $d = intdiv($seconds, 86400); return $d . ($d === 1 ? ' day ago' : ' days ago'); }
    return date('M j, Y', strtotime($timestamp));
}

// ★★★★☆-style rating row. $avg may be null (no reviews yet).
function render_stars(?float $avg, int $count = 0, string $size = 'w-3.5 h-3.5'): void {
    if ($avg === null || $count === 0) {
        echo '<span class="text-[11px] text-stone-400">No reviews yet</span>';
        return;
    }
    echo '<span class="inline-flex items-center gap-0.5">';
    $rounded = (int) round($avg);
    for ($i = 1; $i <= 5; $i++) {
        icon($i <= $rounded ? 'star-solid' : 'star', $size . ' ' . ($i <= $rounded ? 'text-amber-400' : 'text-stone-300'));
    }
    echo '<span class="ml-1 text-[11px] font-bold text-stone-700">' . number_format($avg, 1) . '</span>';
    echo '<span class="text-[11px] text-stone-400">(' . $count . ')</span>';
    echo '</span>';
}

function render_search_bar(string $action, string $placeholder, string $value = ''): void {
    $lat = isset($_GET['lat']) && is_numeric($_GET['lat']) ? (float) $_GET['lat'] : null;
    $lng = isset($_GET['lng']) && is_numeric($_GET['lng']) ? (float) $_GET['lng'] : null;
    ?>
    <form method="get" action="<?= htmlspecialchars($action, ENT_QUOTES, 'UTF-8') ?>" class="relative">
        <span class="absolute left-3.5 top-1/2 -translate-y-1/2 text-muted"><?php icon('magnifying-glass', 'w-4 h-4'); ?></span>
        <input type="text" name="q" value="<?= htmlspecialchars($value, ENT_QUOTES, 'UTF-8') ?>"
               placeholder="<?= htmlspecialchars($placeholder, ENT_QUOTES, 'UTF-8') ?>"
               class="w-full rounded-full border border-line bg-surface py-2.5 pl-10 pr-4 text-sm text-ink placeholder:text-muted focus:border-accent focus:outline-none">
        <?php if ($lat !== null && $lng !== null): ?>
            <input type="hidden" name="lat" value="<?= htmlspecialchars((string) $lat, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="lng" value="<?= htmlspecialchars((string) $lng, ENT_QUOTES, 'UTF-8') ?>">
        <?php endif; ?>
    </form>
    <?php
}

function render_section_header(string $title, string $see_all_url = ''): void {
    ?>
    <div class="mb-2.5 flex items-center justify-between px-4 lg:px-6">
        <h2 class="text-[15px] font-bold text-stone-900 lg:text-base"><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></h2>
        <?php if ($see_all_url !== ''): ?>
            <a href="<?= htmlspecialchars($see_all_url, ENT_QUOTES, 'UTF-8') ?>" class="text-xs font-semibold text-accent hover:underline">See all</a>
        <?php endif; ?>
    </div>
    <?php
}

// Compact café card for horizontal rows (mobile) / grids (desktop).
function render_cafe_card_h(array $cafe): void {
    ?>
    <a href="/cafes/view.php?id=<?= (string) $cafe['cafe_id'] ?>" class="w-36 shrink-0 lg:w-auto lg:rounded-2xl lg:bg-white lg:p-2.5 lg:transition-shadow lg:hover:shadow-md">
        <div class="h-24 w-36 overflow-hidden rounded-xl bg-stone-200 lg:h-28 lg:w-full">
            <?php if (!empty($cafe['cover_url'])): ?>
                <img src="<?= htmlspecialchars($cafe['cover_url'], ENT_QUOTES, 'UTF-8') ?>" alt="" loading="lazy" decoding="async" class="h-full w-full object-cover">
            <?php else: ?>
                <div class="flex h-full w-full items-center justify-center text-stone-400"><?php icon('storefront', 'w-8 h-8'); ?></div>
            <?php endif; ?>
        </div>
        <p class="mt-1.5 flex items-center gap-1 truncate text-[13px] font-semibold text-stone-900">
            <span class="truncate"><?= htmlspecialchars($cafe['cafe_name'], ENT_QUOTES, 'UTF-8') ?></span>
            <?php if (!empty($cafe['is_verified'])): ?><?php icon('check-badge-solid', 'w-3.5 h-3.5 shrink-0 text-accent'); ?><?php endif; ?>
        </p>
        <p class="truncate text-[11px] text-stone-500"><?= htmlspecialchars($cafe['address'] ?? '', ENT_QUOTES, 'UTF-8') ?></p>
        <?php if (!empty($cafe['rating_count'])): ?>
            <p class="flex items-center gap-0.5 text-[11px] font-bold text-stone-700">
                <?php icon('star-solid', 'w-3 h-3 text-amber-400'); ?>
                <?= number_format((float) $cafe['rating_avg'], 1) ?>
                <span class="font-normal text-stone-400">(<?= (int) $cafe['rating_count'] ?>)</span>
            </p>
        <?php endif; ?>
        <?php if (isset($cafe['distance_km'])): ?>
            <p class="text-[11px] font-semibold text-accent"><?= number_format((float) $cafe['distance_km'], 1) ?> km</p>
        <?php endif; ?>
    </a>
    <?php
}

// Full-width list/grid café card (Explore results).
function render_cafe_card_list(array $cafe): void {
    $open_info = class_exists('Cafe') ? Cafe::isOpenNow($cafe) : ['open' => true, 'label' => 'Open now'];
    $amenities = class_exists('Cafe') ? array_slice(Cafe::parseAmenities($cafe['amenities'] ?? ''), 0, 3) : [];
    $weekly    = (int) ($cafe['weekly_orders'] ?? 0);
    ?>
    <a href="/cafes/view.php?id=<?= (string) $cafe['cafe_id'] ?>" class="flex gap-3 bg-white px-4 py-3 active:bg-stone-50 lg:rounded-2xl lg:border lg:border-stone-100 lg:transition-shadow lg:hover:shadow-md">
        <div class="h-16 w-16 shrink-0 overflow-hidden rounded-xl bg-stone-200">
            <?php if (!empty($cafe['logo_url'])): ?>
                <img src="<?= htmlspecialchars($cafe['logo_url'], ENT_QUOTES, 'UTF-8') ?>" alt="" loading="lazy" decoding="async" class="h-full w-full object-cover">
            <?php elseif (!empty($cafe['cover_url'])): ?>
                <img src="<?= htmlspecialchars($cafe['cover_url'], ENT_QUOTES, 'UTF-8') ?>" alt="" loading="lazy" decoding="async" class="h-full w-full object-cover">
            <?php else: ?>
                <div class="flex h-full w-full items-center justify-center text-stone-400"><?php icon('storefront', 'w-6 h-6'); ?></div>
            <?php endif; ?>
        </div>
        <div class="min-w-0 flex-1">
            <div class="flex items-center justify-between gap-2">
                <p class="flex min-w-0 items-center gap-1 truncate text-sm font-semibold text-stone-900">
                    <span class="truncate"><?= htmlspecialchars($cafe['cafe_name'], ENT_QUOTES, 'UTF-8') ?></span>
                    <?php if (!empty($cafe['is_verified'])): ?><?php icon('check-badge-solid', 'w-4 h-4 shrink-0 text-accent'); ?><?php endif; ?>
                </p>
                <span class="shrink-0 rounded-full px-2 py-0.5 text-[10px] font-bold <?= $open_info['open'] ? 'bg-emerald-50 text-emerald-700' : 'bg-stone-100 text-stone-500' ?>">
                    <?= htmlspecialchars($open_info['label'], ENT_QUOTES, 'UTF-8') ?>
                </span>
            </div>
            <div class="mt-0.5 flex flex-wrap items-center gap-x-2 text-[11px]">
                <?php if (!empty($cafe['rating_count'])): ?>
                    <span class="flex items-center gap-0.5 font-bold text-stone-700">
                        <?php icon('star-solid', 'w-3 h-3 text-amber-400'); ?>
                        <?= number_format((float) $cafe['rating_avg'], 1) ?>
                        <span class="font-normal text-stone-400">(<?= (int) $cafe['rating_count'] ?>)</span>
                    </span>
                <?php endif; ?>
                <?php if ($weekly > 0): ?>
                    <span class="font-semibold text-accent"><?= $weekly ?> ordered this week</span>
                <?php endif; ?>
            </div>
            <p class="mt-0.5 line-clamp-1 text-xs text-stone-500"><?= htmlspecialchars($cafe['description'] ?? '', ENT_QUOTES, 'UTF-8') ?></p>
            <p class="mt-0.5 flex items-center gap-1 truncate text-[11px] text-stone-400">
                <?php if (!empty($cafe['address'])): ?><?php icon('map-pin', 'w-3 h-3 shrink-0'); ?><?= htmlspecialchars($cafe['address'], ENT_QUOTES, 'UTF-8') ?><?php endif; ?>
            </p>
            <?php if (!empty($amenities)): ?>
                <div class="mt-1.5 flex flex-wrap gap-1">
                    <?php foreach ($amenities as $ak): ?>
                        <?php if (isset(Cafe::AMENITY_LABELS[$ak])): ?>
                            <span class="rounded-full bg-stone-100 px-2 py-0.5 text-[10px] font-semibold text-stone-600"><?= htmlspecialchars(Cafe::AMENITY_LABELS[$ak], ENT_QUOTES, 'UTF-8') ?></span>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php if (isset($cafe['distance_km'])): ?>
                <p class="mt-0.5 text-[11px] font-semibold text-accent"><?= number_format((float) $cafe['distance_km'], 1) ?> km away</p>
            <?php endif; ?>
        </div>
    </a>
    <?php
}

// Compact drink/product card for horizontal rows (mobile) / grids (desktop).
function render_drink_card(array $product): void {
    ?>
    <a href="/cafes/view.php?id=<?= (string) $product['cafe_id'] ?>" class="w-32 shrink-0 lg:w-auto lg:rounded-2xl lg:bg-white lg:p-2.5 lg:transition-shadow lg:hover:shadow-md">
        <div class="h-28 w-32 overflow-hidden rounded-xl bg-stone-200 lg:h-32 lg:w-full">
            <?php if (!empty($product['image_url'])): ?>
                <img src="<?= htmlspecialchars($product['image_url'], ENT_QUOTES, 'UTF-8') ?>" alt="" loading="lazy" decoding="async" class="h-full w-full object-cover">
            <?php else: ?>
                <div class="flex h-full w-full items-center justify-center text-stone-400"><?php icon('beaker', 'w-8 h-8'); ?></div>
            <?php endif; ?>
        </div>
        <p class="mt-1.5 truncate text-[13px] font-semibold text-stone-900"><?= htmlspecialchars($product['product_name'], ENT_QUOTES, 'UTF-8') ?></p>
        <p class="truncate text-[11px] text-stone-500"><?= htmlspecialchars($product['cafe_name'] ?? '', ENT_QUOTES, 'UTF-8') ?></p>
        <p class="text-xs font-bold text-coffee">&#8369;<?= number_format((float) $product['base_price'], 2) ?></p>
    </a>
    <?php
}

// Avatar circle with image-or-initial fallback. $last_active_at (a
// TIMESTAMPTZ string from the users table) adds a Messenger/Instagram-style
// green "active now" dot when set and recent — distinct from a
// conversation's waiting/active/resolved status pill.
function render_avatar(?string $url, string $name, string $size_classes = 'w-9 h-9', ?string $last_active_at = null): void {
    $is_online = $last_active_at !== null && (time() - strtotime($last_active_at)) < 300; // 5 min
    ?><span class="relative inline-block shrink-0 <?= $size_classes ?>"><?php
    if (!empty($url)) {
        ?><img src="<?= htmlspecialchars(Uploads::mediaUrl($url), ENT_QUOTES, 'UTF-8') ?>" alt="" loading="lazy" decoding="async" class="h-full w-full rounded-full object-cover"><?php
    } else {
        $initial = mb_strtoupper(mb_substr(trim($name) !== '' ? $name : '?', 0, 1));
        ?><div class="flex h-full w-full items-center justify-center rounded-full bg-coffee/10 text-sm font-bold text-coffee"><?= htmlspecialchars($initial, ENT_QUOTES, 'UTF-8') ?></div><?php
    }
    if ($is_online) {
        ?><span class="absolute bottom-0 right-0 h-2.5 w-2.5 rounded-full border-2 border-white bg-green-500" title="Active now"></span><?php
    }
    ?></span><?php
}

// Tagged-product chip rendered inside a post card. Expects a post row
// from Post::getFeed()/getByIdWithMeta() with tagged_product_* columns.
function render_product_chip(array $post): void {
    if (empty($post['product_id']) || empty($post['tagged_product_name'])) {
        return;
    }
    ?>
    <a href="/menu/view.php?id=<?= (string) $post['product_id'] ?>" class="mt-2.5 flex items-center gap-3 rounded-xl border border-line bg-surface2 p-2.5 transition-colors hover:border-accent">
        <div class="h-11 w-11 shrink-0 overflow-hidden rounded-lg bg-surface">
            <?php if (!empty($post['tagged_product_image'])): ?>
                <img src="<?= htmlspecialchars(Uploads::mediaUrl($post['tagged_product_image']), ENT_QUOTES, 'UTF-8') ?>" alt="" loading="lazy" decoding="async" class="h-full w-full object-cover">
            <?php else: ?>
                <div class="flex h-full w-full items-center justify-center text-muted"><?php icon('beaker', 'w-5 h-5'); ?></div>
            <?php endif; ?>
        </div>
        <div class="min-w-0 flex-1">
            <p class="truncate text-[13px] font-bold text-ink"><?= htmlspecialchars($post['tagged_product_name'], ENT_QUOTES, 'UTF-8') ?></p>
            <p class="text-[11px] font-bold text-muted">&#8369;<?= number_format((float) $post['tagged_product_price'], 2) ?></p>
        </div>
        <span class="shrink-0 rounded-full bg-accent px-3 py-1 text-[11px] font-bold text-white">View item</span>
    </a>
    <?php
}

// Post media: a plain image for a single photo, or a Facebook/Instagram-
// style swipeable carousel (CSS scroll-snap, no JS library) when a post
// has more than one. $images is the post_images rows for this post (can
// be empty — falls back to the single posts.image_url cover).
function render_post_media(array $post, array $images): void {
    if (($post['post_type'] ?? 'moment') === 'sip' && !empty($post['video_url'])) {
        $vid_src = Uploads::mediaUrl($post['video_url']);
        ?>
        <div class="sip-media-wrap relative -mx-4 mt-2.5 overflow-hidden bg-black">
            <video src="<?= htmlspecialchars($vid_src, ENT_QUOTES, 'UTF-8') ?>#t=0.001"
                   playsinline loop muted preload="metadata"
                   class="sip-video block max-h-[82dvh] w-full cursor-pointer object-contain"></video>
            <button type="button" aria-label="Toggle sound"
                    class="sip-mute-btn absolute bottom-3 right-3 flex h-8 w-8 items-center justify-center rounded-full bg-black/60 text-white backdrop-blur-sm transition hover:bg-black/80 active:scale-95">
                <svg class="sip-icon-muted h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17.25 9.75 19.5 12m0 0 2.25 2.25M19.5 12l2.25-2.25M19.5 12l-2.25 2.25m-10.5-6 4.72-4.72a.75.75 0 0 1 1.28.53v15.88a.75.75 0 0 1-1.28.53l-4.72-4.72H4.51c-.88 0-1.704-.507-1.938-1.354A9.009 9.009 0 0 1 2.25 12c0-.83.112-1.633.322-2.396C2.806 8.756 3.63 8.25 4.51 8.25H6.75Z"/></svg>
                <svg class="sip-icon-unmuted hidden h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19.114 5.636a9 9 0 0 1 0 12.728M16.463 8.288a5.25 5.25 0 0 1 0 7.424M6.75 8.25l4.72-4.72a.75.75 0 0 1 1.28.53v15.88a.75.75 0 0 1-1.28.53l-4.72-4.72H4.51c-.88 0-1.704-.507-1.938-1.354A9.009 9.009 0 0 1 2.25 12c0-.83.112-1.633.322-2.396C2.806 8.756 3.63 8.25 4.51 8.25H6.75Z"/></svg>
            </button>
        </div>
        <?php
        return;
    }

    if (empty($images)) {
        if (!empty($post['image_url'])) {
            ?><img src="<?= htmlspecialchars(Uploads::mediaUrl($post['image_url']), ENT_QUOTES, 'UTF-8') ?>" alt="" loading="lazy" decoding="async" class="lightbox-img mt-2.5 max-h-[78vh] w-full cursor-pointer rounded-2xl bg-surface2/40 object-contain"><?php
        }
        return;
    }
    if (count($images) === 1) {
        ?><img src="<?= htmlspecialchars(Uploads::mediaUrl($images[0]['image_url']), ENT_QUOTES, 'UTF-8') ?>" alt="" loading="lazy" decoding="async" class="lightbox-img mt-2.5 max-h-[78vh] w-full cursor-pointer rounded-2xl bg-surface2/40 object-contain"><?php
        return;
    }
    ?>
    <div class="post-carousel group relative mt-2.5">
        <div class="carousel-track no-scrollbar flex snap-x snap-mandatory items-center gap-0 overflow-x-auto rounded-2xl bg-surface2/40">
            <?php foreach ($images as $img): ?>
                <img src="<?= htmlspecialchars(Uploads::mediaUrl($img['image_url']), ENT_QUOTES, 'UTF-8') ?>" alt="" loading="lazy" decoding="async" class="lightbox-img max-h-[75vh] w-full shrink-0 snap-center cursor-pointer object-contain">
            <?php endforeach; ?>
        </div>
        <span class="absolute right-2 top-2 rounded-full bg-black/60 px-2 py-0.5 text-[10px] font-bold text-white carousel-counter">1/<?= count($images) ?></span>
        <!-- Desktop has no touch swipe — mouse users need clickable arrows.
             Hidden on mobile (swipe already works there); fade in on hover. -->
        <button type="button" class="carousel-prev absolute left-2 top-1/2 hidden h-8 w-8 -translate-y-1/2 items-center justify-center rounded-full bg-black/50 text-white opacity-0 transition-opacity hover:bg-black/70 group-hover:opacity-100 lg:flex" aria-label="Previous photo">
            <?php icon('chevron-left', 'w-4 h-4'); ?>
        </button>
        <button type="button" class="carousel-next absolute right-2 top-1/2 hidden h-8 w-8 -translate-y-1/2 items-center justify-center rounded-full bg-black/50 text-white opacity-0 transition-opacity hover:bg-black/70 group-hover:opacity-100 lg:flex" aria-label="Next photo">
            <?php icon('chevron-right', 'w-4 h-4'); ?>
        </button>
        <div class="carousel-dots mt-1.5 flex justify-center gap-1">
            <?php foreach ($images as $i => $img): ?>
                <span class="h-1.5 w-1.5 rounded-full <?= $i === 0 ? 'bg-coffee' : 'bg-stone-300' ?>"></span>
            <?php endforeach; ?>
        </div>
    </div>
    <?php
}

// Empty state — $icon_name is a Heroicon name from includes/icons.php.
function render_empty_state(string $icon_name, string $title, string $hint = ''): void {
    ?>
    <div class="flex flex-col items-center rounded-2xl border border-line bg-surface px-6 py-10 text-center">
        <span class="flex h-14 w-14 items-center justify-center rounded-full bg-surface2 text-muted"><?php icon($icon_name, 'w-7 h-7'); ?></span>
        <p class="mt-3 text-sm font-semibold text-ink"><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></p>
        <?php if ($hint !== ''): ?>
            <p class="mt-1 max-w-xs text-xs text-muted"><?= htmlspecialchars($hint, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>
    </div>
    <?php
}
