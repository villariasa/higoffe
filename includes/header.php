<?php
require_once __DIR__ . '/session_bootstrap.php';
higoffe_session_start();

require_once __DIR__ . '/icons.php';
require_once __DIR__ . '/../config/Uploads.php';

// ── Security headers (applied on every page load) ──────────────────────────
if (!headers_sent()) {
    header("X-Frame-Options: SAMEORIGIN");
    header("X-Content-Type-Options: nosniff");
    header("Referrer-Policy: strict-origin-when-cross-origin");
    header("Permissions-Policy: geolocation=(), camera=(), microphone=()");
    $csp_host = '';
    $csp_worker = Uploads::workerUrl();
    if ($csp_worker) {
        $csp_host = (string)(parse_url($csp_worker, PHP_URL_HOST) ?? '');
    }
    // Nominatim (geocoding) + OSM tile servers are free, keyless services
    // used by the location picker — both need explicit CSP allowances or
    // the browser silently blocks the requests.
    $img_src  = "img-src 'self' data: https://*.tile.openstreetmap.org" . ($csp_host ? " https://{$csp_host}" : '');
    $conn_src = "connect-src 'self' https://nominatim.openstreetmap.org" . ($csp_host ? " https://{$csp_host}" : '');
    // CDNs the app bundles: Tailwind play CDN, NProgress, Turbo Drive.
    $script_cdns = "https://cdn.tailwindcss.com https://cdnjs.cloudflare.com https://cdn.jsdelivr.net";
    $style_cdns  = "https://cdnjs.cloudflare.com https://fonts.googleapis.com https://cdn.jsdelivr.net";
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' {$script_cdns}; script-src-elem 'self' 'unsafe-inline' {$script_cdns}; style-src 'self' 'unsafe-inline' {$style_cdns}; style-src-elem 'self' 'unsafe-inline' {$style_cdns}; font-src 'self' https://fonts.gstatic.com; {$img_src}; {$conn_src}; frame-ancestors 'none';");
}

$media_host = Uploads::publicHost();

$current_role = $_SESSION['role'] ?? null;

// Pages can set these BEFORE including header.php:
//   $page_title — renders a sub-page top bar (back arrow + title) on
//                 mobile instead of the main logo bar. $back_url controls
//                 the arrow target. Desktop always shows the navbar.
//   $no_shell   — skip top bars entirely (auth/chat pages draw their own).
$page_title = $page_title ?? null;
$back_url = $back_url ?? '/index.php';
$no_shell = $no_shell ?? false;
$full_width = $full_width ?? false;
$is_admin = $current_role === 'admin';
$is_app_user = $current_role === 'customer' || $current_role === 'seller';

// Desktop navbar destinations (same as bottom nav, role-aware)
if ($current_role === 'customer') {
    $desktop_nav = [
        ['label' => 'Home',    'href' => '/feed/index.php',              'match' => '/feed/index.php',       'icon' => 'home',              'tour' => 'home'],
        ['label' => 'Explore', 'href' => '/cafes/discover.php',          'match' => '/cafes/',               'icon' => 'magnifying-glass',  'tour' => 'explore'],
        ['label' => 'Post',    'href' => '/feed/create_post.php',        'match' => '/feed/create_post.php', 'icon' => 'plus',              'tour' => 'post'],
        ['label' => 'Inbox',   'href' => '/chat/inbox.php',              'match' => '/chat/',                'icon' => 'inbox',             'tour' => 'inbox'],
        ['label' => 'Orders',  'href' => '/orders/customer_history.php', 'match' => '/orders/',              'icon' => 'receipt',           'tour' => 'orders'],
        ['label' => 'Profile', 'href' => '/profile/view.php',            'match' => '/profile/',             'icon' => 'user-circle',       'tour' => 'profile'],
    ];
} elseif ($current_role === 'seller') {
    $desktop_nav = [
        ['label' => 'Home',    'href' => '/queue/index.php',             'match' => '/queue/',               'icon' => 'home',              'tour' => 'home'],
        ['label' => 'Feed',    'href' => '/feed/index.php',              'match' => '/feed/index.php',       'icon' => 'storefront',        'tour' => 'feed'],
        ['label' => 'Post',    'href' => '/feed/create_post.php',        'match' => '/feed/create_post.php', 'icon' => 'plus',              'tour' => 'post'],
        ['label' => 'Menu',    'href' => '/menu/index.php',              'match' => '/menu/',                'icon' => 'queue-list',        'tour' => 'menu'],
        ['label' => 'Orders',  'href' => '/orders/seller_dashboard.php', 'match' => '/orders/',              'icon' => 'receipt',           'tour' => 'orders'],
        ['label' => 'Profile', 'href' => '/profile/view.php',            'match' => '/profile/',             'icon' => 'user-circle',       'tour' => 'profile'],
    ];
} else {
    $desktop_nav = [];
}

// Admin panel navigation — rendered as a persistent sidebar (desktop)
// and a horizontal scroll bar (mobile) on every admin page.
$admin_nav = [
    ['label' => 'Dashboard', 'href' => '/admin/index.php',        'match' => '/admin/index.php',        'icon' => 'home'],
    ['label' => 'Users',     'href' => '/admin/users.php',        'match' => '/admin/users.php',        'icon' => 'user-circle'],
    ['label' => 'Cafés',     'href' => '/admin/cafes.php',        'match' => '/admin/cafes.php',        'icon' => 'storefront'],
    ['label' => 'Posts',     'href' => '/admin/posts.php',        'match' => '/admin/posts.php',        'icon' => 'photo'],
    ['label' => 'Reports',   'href' => '/admin/reports.php',      'match' => '/admin/reports.php',      'icon' => 'flag'],
    ['label' => 'Sales',     'href' => '/admin/sales_report.php', 'match' => '/admin/sales_report.php', 'icon' => 'receipt'],
    ['label' => 'SMTP',      'href' => '/admin/settings.php',     'match' => '/admin/settings.php',     'icon' => 'cog'],
];
$current_path = $_SERVER['SCRIPT_NAME'] ?? '';

// Unread-notification badge. Reuses the page's existing $pdo (every app
// page connects before including the header) — no extra connection; if a
// page didn't connect, the badge just shows 0.
$unread_notifications = 0;
if ($is_app_user && isset($pdo) && $pdo instanceof PDO) {
    require_once __DIR__ . '/../models/Notification.php';
    $unread_notifications = (new Notification($pdo))->countUnread((int) $_SESSION['user_id']);

    // "Active now" presence (green dot, Messenger/Instagram-style) —
    // throttled to once a minute so this isn't a write on every request.
    if (empty($_SESSION['last_presence_write']) || (time() - $_SESSION['last_presence_write']) > 60) {
        $pdo->prepare("UPDATE users SET last_active_at = NOW() WHERE user_id = :user_id")
            ->execute(["user_id" => (int) $_SESSION['user_id']]);
        $_SESSION['last_presence_write'] = time();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Higoffe</title>
    <link rel="icon" type="image/x-icon" href="/favicon.ico">
    <link rel="icon" type="image/png" sizes="32x32" href="/assets/images/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="/assets/images/favicon-16x16.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/assets/images/apple-touch-icon.png">
    <?php if ($media_host !== ''): ?>
        <link rel="dns-prefetch" href="https://<?= htmlspecialchars($media_host, ENT_QUOTES, 'UTF-8') ?>">
        <link rel="preconnect" href="https://<?= htmlspecialchars($media_host, ENT_QUOTES, 'UTF-8') ?>" crossorigin>
    <?php endif; ?>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
    tailwind.config = {
        theme: {
            extend: {
                colors: {
                    cream:  '#faf7f2',
                    coffee: { light: '#8a6a4f', DEFAULT: '#5c4330', dark: '#3e2d1f' },
                    accent: '#e0701a'
                }
            }
        }
    };
    </script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/nprogress/0.2.0/nprogress.min.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/nprogress/0.2.0/nprogress.min.js"></script>
    <!-- Turbo Drive: intercepts link clicks, fetches the next page over
         AJAX, swaps the <body> and merges the <head>, and updates the URL
         via the History API — SPA-feel navigation, PHP pages unchanged. -->
    <script type="module">
        import * as Turbo from "https://cdn.jsdelivr.net/npm/@hotwired/turbo@8.0.12/dist/turbo.es2017-esm.min.js";
        // Forms submit natively (full reload): our PHP re-renders error
        // states with HTTP 200 on POST, which Turbo Drive refuses to
        // render ("form responses must redirect"). Links stay smooth.
        Turbo.config.forms.mode = "off";
    </script>
    <!-- Don't flash stale cached previews of dynamic pages (feed counts,
         chat messages) between navigations. -->
    <meta name="turbo-cache-control" content="no-preview">
    <script>
    // Head scripts run once — Turbo merges the head and skips scripts it
    // has already seen, so these listeners never double-register.
    NProgress.configure({ showSpinner: false, trickleSpeed: 120 });
    document.addEventListener('turbo:visit', function () { NProgress.start(); });
    document.addEventListener('turbo:load', function () { NProgress.done(); });
    document.addEventListener('DOMContentLoaded', function () { NProgress.done(); });
    // Fallback for native navigations (form submits, auth pages).
    window.addEventListener('beforeunload', function () { NProgress.start(); });
    window.addEventListener('pageshow', function () { NProgress.done(); });
    </script>
    <script src="/includes/ui.js" defer></script>
    <script src="/includes/location.js" defer></script>
    <script src="/includes/lightbox.js" defer></script>
    <script src="/includes/post_carousel.js" defer></script>
    <script src="/includes/push_notify.js" defer></script>
    <script src="/includes/notif_drawer.js" defer></script>
    <!-- Driver.js: guided product tour (vanilla JS, CDN only — no build
         step, matches how Turbo/NProgress are already loaded). -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/driver.js@1.3.1/dist/driver.css">
    <script src="https://cdn.jsdelivr.net/npm/driver.js@1.3.1/dist/driver.js.iife.js"></script>
    <script src="/includes/tour.js" defer></script>
    <!-- Leaflet: interactive OpenStreetMap picker for café location — free,
         keyless, unlike Google Maps which needs a billed API key. -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css">
    <script src="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js"></script>
    <!-- Cropper.js: crop step before any photo upload (profile, posts,
         café logo/cover, products) — vanilla JS, CDN only. -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/cropperjs@1.6.2/dist/cropper.min.css">
    <script src="https://cdn.jsdelivr.net/npm/cropperjs@1.6.2/dist/cropper.min.js"></script>
    <?php if ($is_app_user): ?>
        <script>window.HIGOFFE_USER_ID = <?= (int) $_SESSION['user_id'] ?>;</script>
    <?php endif; ?>
    <style>
        .no-scrollbar::-webkit-scrollbar { display: none; }
        .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
        .line-clamp-1 { display: -webkit-box; -webkit-line-clamp: 1; -webkit-box-orient: vertical; overflow: hidden; }
        #nprogress .bar { background: #e0701a; height: 3px; }
        #nprogress .peg { box-shadow: 0 0 10px #e0701a, 0 0 5px #e0701a; }
        #nprogress .spinner { display: none; }
        .turbo-progress-bar { display: none; } /* NProgress is the one loading bar */
        /* Driver.js theming — match the cream/coffee/accent palette instead
           of its default black-and-white look. */
        .driver-popover { background: #faf7f2; color: #292524; border-radius: 1rem; box-shadow: 0 10px 30px rgba(0,0,0,.25); font-family: inherit; }
        .driver-popover-title { color: #3e2d1f; font-weight: 800; }
        .driver-popover-description { color: #57534e; }
        .driver-popover-progress-text { color: #a8a29e; font-size: 11px; }
        .driver-popover-footer button { border-radius: 9999px !important; font-weight: 700 !important; text-shadow: none !important; }
        .driver-popover-next-btn, .driver-popover-prev-btn { background: #e0701a !important; color: #fff !important; border: none !important; }
        .driver-popover-prev-btn { background: #e7e5e4 !important; color: #44403c !important; }
        .driver-popover-prev-btn.driver-popover-btn-disabled { opacity: .4 !important; }
        .higoffe-tour-skip { background: transparent !important; color: #a8a29e !important; border: none !important; font-size: 12px !important; font-weight: 600 !important; margin-right: auto; }
        .driver-popover-close-btn { color: #a8a29e !important; }
        /* Driver.js spotlights an element without disabling its native click
           behavior — if the highlighted target is a real nav link, a tap
           near it during the tour falls through to the link and navigates
           away, which kills the tour mid-step ("appears then refreshes").
           Block interaction with whatever's currently highlighted; Next/
           Back/Skip in the popover are unaffected since they're outside it. */
        .driver-active-element { border-radius: .75rem !important; pointer-events: none !important; }
    </style>
</head>
<body class="bg-stone-200 text-stone-800"<?= !empty($wants_location) ? ' data-wants-location="1"' : '' ?>>

<div class="relative mx-auto min-h-screen w-full bg-cream <?= $is_admin ? 'max-w-none lg:grid lg:grid-cols-[240px_minmax(0,1fr)]' : ($full_width ? 'max-w-none shadow-none' : ($is_app_user ? 'max-w-md shadow-xl lg:max-w-none lg:shadow-none' : 'max-w-md shadow-xl')) ?> <?= ($is_app_user && empty($hide_bottom_nav)) ? 'pb-20 lg:pb-0' : '' ?>">

<?php if ($is_admin): ?>
    <!-- Admin sidebar (desktop) -->
    <aside class="sticky top-0 hidden h-screen flex-col border-r border-stone-200 bg-coffee-dark px-3 py-5 lg:flex">
        <a href="/admin/index.php" class="flex items-center gap-2 px-3 py-1">
            <img src="/assets/images/logo-nav-light.png" alt="Higoffe" class="h-6 w-auto">
            <span class="rounded bg-white/10 px-1.5 py-0.5 text-[9px] font-bold uppercase tracking-widest text-white/60">Admin</span>
        </a>
        <nav class="mt-6 flex flex-1 flex-col gap-1">
            <?php foreach ($admin_nav as $item): ?>
                <?php $is_nav_active = strpos($current_path, $item['match']) === 0; ?>
                <a href="<?= $item['href'] ?>"
                   class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-[13px] font-semibold transition-colors <?= $is_nav_active ? 'bg-accent text-white' : 'text-white/70 hover:bg-white/10 hover:text-white' ?>">
                    <?php icon($item['icon'], 'w-5 h-5'); ?>
                    <?= $item['label'] ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <a href="/auth/logout.php" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-[13px] font-semibold text-white/70 hover:bg-white/10 hover:text-white">
            <?php icon('logout', 'w-5 h-5'); ?> Log out
        </a>
    </aside>

    <div class="min-w-0">
        <!-- Admin mobile top bar + horizontal nav -->
        <header class="sticky top-0 z-40 border-b border-stone-200 bg-coffee-dark lg:hidden">
            <div class="flex items-center justify-between px-4 py-2.5">
                <a href="/admin/index.php" class="flex items-center gap-2">
                    <img src="/assets/images/logo-nav-light.png" alt="Higoffe" class="h-6 w-auto">
                    <span class="rounded bg-white/10 px-1.5 py-0.5 text-[9px] font-bold uppercase tracking-widest text-white/60">Admin</span>
                </a>
                <a href="/auth/logout.php" aria-label="Log out" class="text-white/70"><?php icon('logout', 'w-5 h-5'); ?></a>
            </div>
            <nav class="no-scrollbar flex gap-1 overflow-x-auto px-3 pb-2">
                <?php foreach ($admin_nav as $item): ?>
                    <?php $is_nav_active = strpos($current_path, $item['match']) === 0; ?>
                    <a href="<?= $item['href'] ?>" class="shrink-0 rounded-full px-3 py-1.5 text-[11px] font-bold <?= $is_nav_active ? 'bg-accent text-white' : 'text-white/70' ?>"><?= $item['label'] ?></a>
                <?php endforeach; ?>
            </nav>
        </header>
    <main class="px-4 py-6 lg:px-8">
<?php else: ?>

<?php if ($is_app_user): ?>
    <!-- Desktop top navbar (Grab/Foodpanda pattern) — hidden on mobile, where
         the bottom tab bar + top bar (below) already cover navigation. The
         sidebar pattern is admin-only; customer/seller desktop gets its own
         full-width top nav instead. -->
    <header class="sticky top-0 z-40 hidden border-b border-stone-200 bg-white lg:block">
        <div class="mx-auto flex max-w-[1400px] items-center gap-5 px-6 py-3">
            <a href="/index.php" class="flex shrink-0 items-center">
                <img src="/assets/images/logo-nav.png" alt="Higoffe" class="h-8 w-auto">
            </a>

            <button type="button" class="location-chip flex shrink-0 items-center gap-1.5 rounded-xl border border-stone-200 bg-cream px-3 py-2 text-xs font-semibold text-stone-600 transition-colors hover:border-coffee" title="Click to use current location">
                <?php icon('map-pin-solid', 'w-3.5 h-3.5 text-accent'); ?>
                <span class="location-chip-label">Set location</span>
            </button>

            <nav class="flex flex-1 items-center gap-1">
                <?php foreach ($desktop_nav as $item): ?>
                    <?php $is_nav_active = strpos($current_path, $item['match']) === 0; ?>
                    <a href="<?= $item['href'] ?>" data-tour="nav-<?= $item['tour'] ?>"
                       class="flex items-center gap-2 rounded-xl px-3 py-2 text-[13px] font-semibold transition-colors <?= $is_nav_active ? 'bg-coffee text-white' : 'text-stone-600 hover:bg-cream' ?>">
                        <?php icon($item['icon'], 'w-[18px] h-[18px]'); ?>
                        <?= $item['label'] ?>
                    </a>
                <?php endforeach; ?>
            </nav>

            <a href="/notifications.php" aria-label="Notifications" data-tour="notif-bell"
               class="relative flex h-10 w-10 shrink-0 items-center justify-center rounded-full transition-colors <?= strpos($current_path, '/notifications.php') === 0 ? 'bg-coffee text-white' : 'text-stone-500 hover:bg-cream' ?>">
                <?php icon('bell', 'w-5 h-5'); ?>
                <?php if ($unread_notifications > 0): ?>
                    <span class="absolute right-1 top-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-red-500 px-1 text-[9px] font-bold text-white"><?= $unread_notifications > 9 ? '9+' : $unread_notifications ?></span>
                <?php endif; ?>
            </a>

            <!-- User mini -->
            <div class="flex shrink-0 items-center gap-2.5 rounded-xl border border-stone-200 bg-cream py-1.5 pl-1.5 pr-2.5">
                <a href="/profile/view.php" class="shrink-0">
                    <?php if (!empty($_SESSION['avatar_url'])): ?>
                        <img src="<?= htmlspecialchars($_SESSION['avatar_url'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="h-8 w-8 rounded-full object-cover">
                    <?php else: ?>
                        <span class="flex h-8 w-8 items-center justify-center rounded-full bg-coffee/10 text-sm font-bold text-coffee">
                            <?= htmlspecialchars(mb_strtoupper(mb_substr((string) ($_SESSION['full_name'] ?? '?'), 0, 1)), ENT_QUOTES, 'UTF-8') ?>
                        </span>
                    <?php endif; ?>
                </a>
                <div class="min-w-0 leading-tight">
                    <p class="max-w-[9rem] truncate text-[12px] font-bold text-stone-900"><?= htmlspecialchars((string) ($_SESSION['full_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
                    <p class="text-[10px] capitalize text-stone-400"><?= htmlspecialchars((string) $current_role, ENT_QUOTES, 'UTF-8') ?></p>
                </div>
                <a href="/auth/logout.php" aria-label="Log out" class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-stone-400 hover:bg-stone-200 hover:text-stone-600">
                    <?php icon('logout', 'w-4 h-4'); ?>
                </a>
            </div>
        </div>
    </header>
<?php endif; ?>

<div class="min-w-0 <?= $is_app_user ? 'lg:mx-auto lg:max-w-[1400px] lg:pb-10' : '' ?>">
<?php if (!$no_shell): ?>
    <?php if ($page_title !== null): ?>
        <!-- Mobile sub-page top bar: back + title -->
        <header class="sticky top-0 z-40 flex items-center gap-2 border-b border-stone-200 bg-cream/95 px-2 py-2.5 backdrop-blur lg:hidden">
            <a href="<?= htmlspecialchars($back_url, ENT_QUOTES, 'UTF-8') ?>" aria-label="Back" class="flex h-9 w-9 items-center justify-center rounded-full active:bg-stone-200">
                <?php icon('arrow-left', 'w-5 h-5 text-stone-700'); ?>
            </a>
            <h1 class="truncate text-[15px] font-bold text-stone-900"><?= htmlspecialchars($page_title, ENT_QUOTES, 'UTF-8') ?></h1>
        </header>
        <!-- Desktop gets a slim title strip instead -->
        <div class="hidden items-center gap-2 px-6 pt-5 lg:flex">
            <a href="<?= htmlspecialchars($back_url, ENT_QUOTES, 'UTF-8') ?>" class="flex h-8 w-8 items-center justify-center rounded-full text-stone-500 hover:bg-stone-100">
                <?php icon('arrow-left', 'w-4 h-4'); ?>
            </a>
            <h1 class="text-lg font-black text-stone-900"><?= htmlspecialchars($page_title, ENT_QUOTES, 'UTF-8') ?></h1>
        </div>
    <?php else: ?>
        <!-- Mobile main top bar -->
        <header class="sticky top-0 z-40 border-b border-stone-200 bg-cream/95 px-4 py-2.5 backdrop-blur lg:hidden">
            <div class="flex items-center justify-between">
                <a href="/index.php" class="flex items-center">
                    <img src="/assets/images/logo-nav.png" alt="Higoffe" class="h-7 w-auto">
                </a>
                <div class="flex items-center gap-1">
                    <?php if ($is_app_user): ?>
                        <button type="button" class="location-chip flex items-center gap-1 rounded-full border border-stone-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-stone-600 active:opacity-80" title="Click to use current location">
                            <?php icon('map-pin-solid', 'w-3 h-3 text-accent'); ?>
                            <span class="location-chip-label">Set location</span>
                        </button>
                        <a href="/notifications.php" aria-label="Notifications" data-tour="notif-bell" class="relative flex h-9 w-9 items-center justify-center rounded-full text-stone-500 active:bg-stone-200">
                            <?php icon('bell', 'w-5 h-5'); ?>
                            <?php if ($unread_notifications > 0): ?>
                                <span class="absolute right-0.5 top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-red-500 px-1 text-[9px] font-bold text-white"><?= $unread_notifications > 9 ? '9+' : $unread_notifications ?></span>
                            <?php endif; ?>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </header>
    <?php endif; ?>
<?php endif; ?>

<main>
<?php endif; // admin vs app shell ?>
