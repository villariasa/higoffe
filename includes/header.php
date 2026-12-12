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
    header("Permissions-Policy: geolocation=(), camera=(self), microphone=(self)");
    $csp_host = '';
    $csp_worker = Uploads::workerUrl();
    if ($csp_worker) {
        $csp_host = (string)(parse_url($csp_worker, PHP_URL_HOST) ?? '');
    }
    $pub_host = Uploads::publicHost();
    $media_hosts = trim(implode(' ', array_unique(array_filter([
        $csp_host ? "https://{$csp_host}" : '',
        $pub_host ? "https://{$pub_host}" : '',
    ]))));
    $img_src   = "img-src 'self' data: blob: https://*.tile.openstreetmap.org" . ($media_hosts ? " {$media_hosts}" : '');
    $media_src = "media-src 'self' blob:" . ($media_hosts ? " {$media_hosts}" : '');
    $conn_src  = "connect-src 'self' https://nominatim.openstreetmap.org" . ($csp_host ? " https://{$csp_host}" : '');
    $script_cdns = "https://cdn.tailwindcss.com https://cdnjs.cloudflare.com https://cdn.jsdelivr.net";
    $style_cdns  = "https://cdnjs.cloudflare.com https://fonts.googleapis.com https://cdn.jsdelivr.net";
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' {$script_cdns}; script-src-elem 'self' 'unsafe-inline' {$script_cdns}; style-src 'self' 'unsafe-inline' {$style_cdns}; style-src-elem 'self' 'unsafe-inline' {$style_cdns}; font-src 'self' https://fonts.gstatic.com; {$img_src}; {$media_src}; {$conn_src}; frame-ancestors 'none';");
}

$media_host = Uploads::publicHost();
$current_role = $_SESSION['role'] ?? null;

$page_title = $page_title ?? null;
$back_url = $back_url ?? '/index.php';
$no_shell = $no_shell ?? false;
$full_width = $full_width ?? false;
$is_admin = $current_role === 'admin';
$is_app_user = $current_role === 'customer' || $current_role === 'seller';

// Desktop left-sidebar navigation (role-aware, kept clean & minimal)
if ($current_role === 'customer') {
    $desktop_nav = [
        ['label' => 'Home',          'href' => '/feed/index.php',              'match' => '/feed/index.php',       'icon' => 'home',             'tour' => 'home'],
        ['label' => 'Explore',       'href' => '/cafes/discover.php',          'match' => '/cafes/',               'icon' => 'magnifying-glass', 'tour' => 'explore'],
        ['label' => 'Messages',      'href' => '/chat/inbox.php',              'match' => '/chat/',                'icon' => 'chat-bubble',      'tour' => 'inbox', 'badge' => 'messages'],
        ['label' => 'Notifications', 'href' => '/notifications.php',           'match' => '/notifications.php',    'icon' => 'heart',            'tour' => 'notif', 'badge' => 'notifications'],
        ['label' => 'Orders',        'href' => '/orders/customer_history.php', 'match' => '/orders/',              'icon' => 'receipt',          'tour' => 'orders'],
        ['label' => 'Profile',       'href' => '/profile/view.php',            'match' => '/profile/',             'icon' => 'user-circle',      'tour' => 'profile'],
    ];
} elseif ($current_role === 'seller') {
    $desktop_nav = [
        ['label' => 'Home',          'href' => '/queue/index.php',             'match' => '/queue/',        'icon' => 'home',       'tour' => 'home'],
        ['label' => 'Feed',          'href' => '/feed/index.php',              'match' => '/feed/index.php','icon' => 'storefront', 'tour' => 'feed'],
        ['label' => 'Messages',      'href' => '/queue/index.php',             'match' => '/chat/',         'icon' => 'chat-bubble','tour' => 'inbox', 'badge' => 'messages'],
        ['label' => 'Notifications', 'href' => '/notifications.php',           'match' => '/notifications.php','icon' => 'heart',   'tour' => 'notif', 'badge' => 'notifications'],
        ['label' => 'Menu',          'href' => '/menu/index.php',              'match' => '/menu/',         'icon' => 'queue-list', 'tour' => 'menu'],
        ['label' => 'Orders',        'href' => '/orders/seller_dashboard.php', 'match' => '/orders/',       'icon' => 'receipt',    'tour' => 'orders'],
        ['label' => 'Profile',       'href' => '/profile/view.php',            'match' => '/profile/',      'icon' => 'user-circle','tour' => 'profile'],
    ];
} else {
    $desktop_nav = [];
}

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

$unread_notifications = 0;
$unread_messages = 0;
$theme_pref = $_SESSION['theme_pref'] ?? 'system';

if ($is_app_user && isset($pdo) && $pdo instanceof PDO) {
    $uid = (string) $_SESSION['user_id'];
    $cache_stale = empty($_SESSION['badge_cache_at']) || (time() - (int) $_SESSION['badge_cache_at']) > 15;
    if ($cache_stale || strpos($current_path, '/notifications') === 0 || strpos($current_path, '/chat/conversation') === 0) {
        require_once __DIR__ . '/../models/Notification.php';
        require_once __DIR__ . '/../models/Conversation.php';
        $_SESSION['unread_notifications_cache'] = (new Notification($pdo))->countUnread($uid);
        $_SESSION['unread_messages_cache']      = (new Conversation($pdo))->countUnread($uid, (string) $current_role);
        $_SESSION['badge_cache_at'] = time();
    }
    $unread_notifications = (int) ($_SESSION['unread_notifications_cache'] ?? 0);
    $unread_messages      = (int) ($_SESSION['unread_messages_cache'] ?? 0);

    if (empty($_SESSION['theme_pref'])) {
        require_once __DIR__ . '/../models/User.php';
        $_SESSION['theme_pref'] = (new User($pdo))->getThemePref($uid);
    }
    $theme_pref = $_SESSION['theme_pref'];

    if (empty($_SESSION['last_presence_write']) || (time() - $_SESSION['last_presence_write']) > 60) {
        $pdo->prepare("UPDATE users SET last_active_at = NOW() WHERE user_id = :user_id")
            ->execute(["user_id" => $uid]);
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
    <!-- No-flash theme initializer: defaults to system preference, respects saved user choice -->
    <script>
    (function () {
        var dbPref = <?= json_encode($is_app_user ? $theme_pref : null) ?>;
        var stored = null;
        try { stored = localStorage.getItem('higoffe_theme'); } catch (e) {}
        var pref = dbPref || stored || 'system';
        if (dbPref && stored !== dbPref) {
            try { localStorage.setItem('higoffe_theme', dbPref); } catch (e) {}
        }
        var isDark = pref === 'dark' || (pref === 'system' && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
        document.documentElement.classList.toggle('dark', isDark);
        document.documentElement.dataset.themePref = pref;
    })();
    </script>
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
        darkMode: 'class',
        theme: {
            extend: {
                colors: {
                    cream:    'rgb(var(--bg) / <alpha-value>)',
                    surface:  'rgb(var(--surface) / <alpha-value>)',
                    surface2: 'rgb(var(--surface-2) / <alpha-value>)',
                    ink:      'rgb(var(--ink) / <alpha-value>)',
                    muted:    'rgb(var(--muted) / <alpha-value>)',
                    line:     'rgb(var(--line) / <alpha-value>)',
                    coffee:   { light: '#a67a56', DEFAULT: 'rgb(var(--coffee) / <alpha-value>)', dark: '#2e2116' },
                    accent:   'rgb(var(--accent) / <alpha-value>)'
                }
            }
        }
    };
    </script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/nprogress/0.2.0/nprogress.min.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/nprogress/0.2.0/nprogress.min.js"></script>
    <script type="module">
        import * as Turbo from "https://cdn.jsdelivr.net/npm/@hotwired/turbo@8.0.12/dist/turbo.es2017-esm.min.js";
        Turbo.config.forms.mode = "off";
    </script>
    <meta name="turbo-prefetch" content="true">
    <meta name="turbo-cache-control" content="no-preview">
    <script>
    NProgress.configure({ showSpinner: false, trickleSpeed: 120 });
    document.addEventListener('turbo:visit', function () { NProgress.start(); });
    document.addEventListener('turbo:load', function () { NProgress.done(); });
    document.addEventListener('DOMContentLoaded', function () { NProgress.done(); });
    window.addEventListener('beforeunload', function () { NProgress.start(); });
    window.addEventListener('pageshow', function () { NProgress.done(); });
    </script>
    <script src="/includes/theme.js" defer></script>
    <script src="/includes/ui.js" defer></script>
    <script src="/includes/location.js" defer></script>
    <script src="/includes/lightbox.js" defer></script>
    <script src="/includes/post_carousel.js" defer></script>
    <script src="/includes/push_notify.js" defer></script>
    <script src="/includes/notif_drawer.js" defer></script>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/driver.js@1.3.1/dist/driver.css" media="print" onload="this.media='all'">
    <script src="https://cdn.jsdelivr.net/npm/driver.js@1.3.1/dist/driver.js.iife.js" defer></script>
    <script src="/includes/tour.js" defer></script>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css" media="print" onload="this.media='all'">
    <script src="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js" defer></script>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/cropperjs@1.6.2/dist/cropper.min.css" media="print" onload="this.media='all'">
    <script src="https://cdn.jsdelivr.net/npm/cropperjs@1.6.2/dist/cropper.min.js" defer></script>
    <?php if ($is_app_user): ?>
        <script>window.HIGOFFE_USER_ID = <?= json_encode((string) $_SESSION['user_id']) ?>;</script>
    <?php endif; ?>
    <style>
        :root {
            --bg: 250 247 242;
            --surface: 255 255 255;
            --surface-2: 245 240 232;
            --ink: 28 25 23;
            --muted: 120 113 108;
            --line: 231 229 228;
            --accent: 196 105 32;
            --coffee: 92 67 48;
            color-scheme: light;
        }
        .dark {
            --bg: 13 11 10;
            --surface: 24 20 17;
            --surface-2: 36 30 26;
            --ink: 245 240 235;
            --muted: 168 162 158;
            --line: 46 39 34;
            --accent: 224 128 56;
            --coffee: 166 122 86;
            color-scheme: dark;
        }
        /* Legacy utility compatibility so all existing pages look great in dark mode */
        html.dark .bg-white { background-color: rgb(var(--surface)) !important; }
        html.dark .bg-stone-50, html.dark .bg-stone-100 { background-color: rgb(var(--surface-2)) !important; }
        html.dark .bg-stone-200 { background-color: rgb(var(--bg)) !important; }
        html.dark .text-stone-900, html.dark .text-stone-800 { color: rgb(var(--ink)) !important; }
        html.dark .text-stone-700, html.dark .text-stone-600 { color: #d6d3d1 !important; }
        html.dark .text-stone-500, html.dark .text-stone-400 { color: rgb(var(--muted)) !important; }
        html.dark .border-stone-100, html.dark .border-stone-200, html.dark .border-stone-300 { border-color: rgb(var(--line)) !important; }
        html.dark input:not([type="checkbox"]):not([type="radio"]):not([type="range"]),
        html.dark textarea,
        html.dark select {
            background-color: rgb(var(--surface-2));
            color: rgb(var(--ink));
            border-color: rgb(var(--line));
        }

        .no-scrollbar::-webkit-scrollbar { display: none; }
        .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
        .line-clamp-1 { display: -webkit-box; -webkit-line-clamp: 1; -webkit-box-orient: vertical; overflow: hidden; }
        #nprogress .bar { background: rgb(var(--accent)); height: 3px; }
        #nprogress .peg { box-shadow: 0 0 10px rgb(var(--accent)), 0 0 5px rgb(var(--accent)); }
        #nprogress .spinner { display: none; }
        .turbo-progress-bar { display: none; }
        .driver-popover { background: rgb(var(--surface)); color: rgb(var(--ink)); border-radius: 1rem; box-shadow: 0 10px 30px rgba(0,0,0,.35); font-family: inherit; border: 1px solid rgb(var(--line)); }
        .driver-popover-title { color: rgb(var(--ink)); font-weight: 800; }
        .driver-popover-description { color: rgb(var(--muted)); }
        .driver-popover-progress-text { color: rgb(var(--muted)); font-size: 11px; }
        .driver-popover-footer button { border-radius: 9999px !important; font-weight: 700 !important; text-shadow: none !important; }
        .driver-popover-next-btn, .driver-popover-prev-btn { background: rgb(var(--accent)) !important; color: #fff !important; border: none !important; }
        .driver-popover-prev-btn { background: rgb(var(--surface-2)) !important; color: rgb(var(--ink)) !important; }
        .driver-popover-prev-btn.driver-popover-btn-disabled { opacity: .4 !important; }
        .higoffe-tour-skip { background: transparent !important; color: rgb(var(--muted)) !important; border: none !important; font-size: 12px !important; font-weight: 600 !important; margin-right: auto; }
        .driver-popover-close-btn { color: rgb(var(--muted)) !important; }
        .driver-active-element { border-radius: .75rem !important; pointer-events: none !important; }
    </style>
</head>
<body class="bg-cream text-ink antialiased"<?= !empty($wants_location) ? ' data-wants-location="1"' : '' ?>>

<div id="app-shell-grid" class="relative mx-auto min-h-screen w-full bg-cream <?= $is_admin ? 'max-w-none lg:grid lg:grid-cols-[248px_minmax(0,1fr)]' : ($is_app_user ? 'max-w-none lg:grid lg:grid-cols-[72px_minmax(0,1fr)]' : ($full_width ? 'max-w-none shadow-none' : 'max-w-md shadow-xl')) ?> <?= ($is_app_user && empty($hide_bottom_nav)) ? 'pb-20 lg:pb-0' : '' ?>">

<?php if ($is_admin): ?>
    <!-- Admin sidebar (desktop) -->
    <aside class="sticky top-0 hidden h-screen flex-col border-r border-line bg-coffee-dark px-3 py-5 lg:flex">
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
        <div class="mt-auto space-y-2 border-t border-white/10 pt-3">
            <button type="button" data-theme-toggle class="flex w-full items-center justify-between rounded-xl px-3 py-2 text-[12px] font-semibold text-white/75 hover:bg-white/10 hover:text-white">
                <span class="flex items-center gap-2.5">
                    <span class="theme-icon-light hidden"><?php icon('sun', 'w-4 h-4'); ?></span>
                    <span class="theme-icon-dark hidden"><?php icon('moon', 'w-4 h-4'); ?></span>
                    <span class="theme-icon-system"><?php icon('computer-desktop', 'w-4 h-4'); ?></span>
                    <span>Theme</span>
                </span>
                <span data-theme-label class="rounded-full bg-white/10 px-2 py-0.5 text-[10px]">System</span>
            </button>
            <a href="/auth/logout.php" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-[13px] font-semibold text-white/70 hover:bg-white/10 hover:text-white">
                <?php icon('logout', 'w-5 h-5'); ?> Log out
            </a>
        </div>
    </aside>

    <div class="min-w-0">
        <header class="sticky top-0 z-40 border-b border-line bg-coffee-dark lg:hidden">
            <div class="flex items-center justify-between px-4 py-2.5">
                <a href="/admin/index.php" class="flex items-center gap-2">
                    <img src="/assets/images/logo-nav-light.png" alt="Higoffe" class="h-6 w-auto">
                    <span class="rounded bg-white/10 px-1.5 py-0.5 text-[9px] font-bold uppercase tracking-widest text-white/60">Admin</span>
                </a>
                <div class="flex items-center gap-2">
                    <button type="button" data-theme-toggle class="flex h-8 w-8 items-center justify-center rounded-full text-white/80 hover:bg-white/10">
                        <span class="theme-icon-light hidden"><?php icon('sun', 'w-4 h-4'); ?></span>
                        <span class="theme-icon-dark hidden"><?php icon('moon', 'w-4 h-4'); ?></span>
                        <span class="theme-icon-system"><?php icon('computer-desktop', 'w-4 h-4'); ?></span>
                    </button>
                    <a href="/auth/logout.php" aria-label="Log out" class="text-white/70"><?php icon('logout', 'w-5 h-5'); ?></a>
                </div>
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
    <!-- Desktop Left Sidebar (icon rail by default, expands smoothly on hover) -->
    <style>
        #desktop-sidebar .sb-label { display: none; }
        #desktop-sidebar .sb-logo-full { display: none; }
        #desktop-sidebar .sb-logo-mark { display: flex; }
        #desktop-sidebar .sb-header { justify-content: center; padding-left: 0; padding-right: 0; }
        #desktop-sidebar .sb-nav-link { justify-content: center; padding-left: 0; padding-right: 0; position: relative; }
        #desktop-sidebar .sb-badge { position: absolute; top: 4px; right: 6px; min-width: 18px; height: 18px; padding: 0 5px; font-size: 10px; }
        #desktop-sidebar .sb-post-btn { padding-left: 0; padding-right: 0; }
        #desktop-sidebar .sb-loc-btn { justify-content: center; padding-left: 0; padding-right: 0; }
        #desktop-sidebar .sb-theme-full { display: none; }
        #desktop-sidebar .sb-theme-compact { display: flex; }
        #desktop-sidebar .sb-user-card { flex-direction: column; gap: 6px; padding: 6px 4px; }
        #desktop-sidebar .sb-user-meta { display: none; }

        #desktop-sidebar:hover { width: 248px; padding-left: 14px; padding-right: 14px; box-shadow: 0 20px 45px rgba(0,0,0,0.16); }
        #desktop-sidebar:hover .sb-label { display: inline; }
        #desktop-sidebar:hover .sb-logo-full { display: flex; }
        #desktop-sidebar:hover .sb-logo-mark { display: none; }
        #desktop-sidebar:hover .sb-header { justify-content: flex-start; padding-left: 8px; padding-right: 8px; }
        #desktop-sidebar:hover .sb-nav-link { justify-content: space-between; padding-left: 12px; padding-right: 12px; }
        #desktop-sidebar:hover .sb-badge { position: static; }
        #desktop-sidebar:hover .sb-post-btn { padding-left: 16px; padding-right: 16px; }
        #desktop-sidebar:hover .sb-loc-btn { justify-content: flex-start; padding-left: 12px; padding-right: 12px; }
        #desktop-sidebar:hover .sb-theme-full { display: flex; }
        #desktop-sidebar:hover .sb-theme-compact { display: none; }
        #desktop-sidebar:hover .sb-user-card { flex-direction: row; gap: 10px; padding: 6px 8px; }
        #desktop-sidebar:hover .sb-user-meta { display: block; }
    </style>
    <div class="hidden lg:block" aria-hidden="true"></div>
    <aside id="desktop-sidebar" class="fixed left-0 top-0 z-40 hidden h-screen w-[72px] flex-col overflow-hidden whitespace-nowrap border-r border-line bg-surface px-2 py-5 transition-all duration-200 ease-out lg:flex">
        <div class="sb-header flex items-center px-2">
            <a href="/index.php" class="sb-logo-full items-center">
                <img src="/assets/images/logo-nav.png" alt="Higoffe" class="h-7 w-auto dark:hidden">
                <img src="/assets/images/logo-nav-light.png" alt="Higoffe" class="hidden h-7 w-auto dark:block">
            </a>
            <a href="/index.php" class="sb-logo-mark h-9 w-9 items-center justify-center rounded-xl bg-accent/15 text-accent" title="Higoffe">
                <?php icon('storefront', 'w-5 h-5'); ?>
            </a>
        </div>

        <nav class="mt-6 flex flex-1 flex-col gap-1">
            <?php foreach ($desktop_nav as $item): ?>
                <?php
                    $is_nav_active = strpos($current_path, $item['match']) === 0;
                    $badge_count = 0;
                    $badge_kind = $item['badge'] ?? '';
                    if ($badge_kind === 'notifications') $badge_count = $unread_notifications;
                    if ($badge_kind === 'messages') $badge_count = $unread_messages;
                ?>
                <a href="<?= $item['href'] ?>"
                   title="<?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?>"
                   data-tour="<?= ($item['tour'] ?? '') === 'notif' ? 'notif-bell' : 'nav-' . $item['tour'] ?>"
                   class="sb-nav-link flex items-center justify-between rounded-xl px-3 py-2.5 text-[14px] font-semibold transition-colors <?= $is_nav_active ? 'bg-accent/15 text-accent font-bold' : 'text-muted hover:bg-surface2 hover:text-ink' ?>">
                    <span class="relative flex items-center gap-3">
                        <span class="relative inline-flex shrink-0">
                            <?php icon($item['icon'], 'w-5 h-5 shrink-0'); ?>
                            <?php if ($badge_count > 0): ?>
                                <span class="absolute -right-0.5 -top-0.5 flex h-2 w-2">
                                    <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-rose-500 opacity-75"></span>
                                    <span class="relative inline-flex h-2 w-2 rounded-full bg-rose-500"></span>
                                </span>
                            <?php endif; ?>
                        </span>
                        <span class="sb-label"><?= $item['label'] ?></span>
                    </span>
                    <?php if ($badge_count > 0): ?>
                        <span class="sb-badge inline-flex h-5 min-w-5 items-center justify-center gap-0.5 rounded-full bg-rose-500 px-1.5 text-[10px] font-bold text-white shadow-sm">
                            <?php if ($badge_kind === 'notifications'): ?>
                                <span aria-hidden="true">&#9829;</span>
                            <?php endif; ?>
                            <?= $badge_count > 99 ? '99+' : $badge_count ?>
                        </span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>

            <a href="/feed/create_post.php" data-tour="nav-post" title="Create Post"
               class="sb-post-btn mt-3 flex items-center justify-center gap-2 rounded-xl bg-accent px-4 py-2.5 text-sm font-bold text-white shadow-sm transition hover:opacity-95">
                <?php icon('plus', 'w-4 h-4 shrink-0'); ?>
                <span class="sb-label">Create Post</span>
            </a>
        </nav>

        <div class="mt-auto space-y-2.5 border-t border-line pt-3">
            <!-- Location chip -->
            <button type="button" class="location-chip sb-loc-btn flex w-full items-center gap-2 rounded-xl border border-line bg-cream px-3 py-2 text-xs font-semibold text-muted transition-colors hover:border-accent hover:text-ink" title="Click to use current location">
                <?php icon('map-pin-solid', 'w-3.5 h-3.5 shrink-0 text-accent'); ?>
                <span class="location-chip-label sb-label truncate">Set location</span>
            </button>

            <!-- Segmented Theme Switcher: System / Light / Dark -->
            <div class="sb-theme-full flex items-center justify-between rounded-xl border border-line bg-cream p-1 text-[11px] font-bold" role="group" aria-label="Theme">
                <button type="button" data-theme-set="system" class="flex flex-1 items-center justify-center gap-1 rounded-lg py-1.5 transition-colors text-muted hover:text-ink" title="Match system theme">
                    <?php icon('computer-desktop', 'w-3.5 h-3.5'); ?>
                    <span>Auto</span>
                </button>
                <button type="button" data-theme-set="light" class="flex flex-1 items-center justify-center gap-1 rounded-lg py-1.5 transition-colors text-muted hover:text-ink" title="Light theme">
                    <?php icon('sun', 'w-3.5 h-3.5'); ?>
                    <span>Light</span>
                </button>
                <button type="button" data-theme-set="dark" class="flex flex-1 items-center justify-center gap-1 rounded-lg py-1.5 transition-colors text-muted hover:text-ink" title="Dark theme">
                    <?php icon('moon', 'w-3.5 h-3.5'); ?>
                    <span>Dark</span>
                </button>
            </div>
            <button type="button" id="sb-theme-cycle-btn" title="Switch theme"
                    class="sb-theme-compact flex w-full items-center justify-center rounded-xl border border-line bg-cream py-2 text-muted transition-colors hover:border-accent hover:text-ink">
                <?php icon('sun', 'w-4 h-4 dark:hidden'); ?>
                <?php icon('moon', 'hidden w-4 h-4 dark:block'); ?>
            </button>

            <!-- User mini -->
            <div class="sb-user-card flex items-center gap-2.5 rounded-xl border border-line bg-cream py-1.5 pl-2 pr-2">
                <a href="/profile/view.php" class="shrink-0" title="<?= htmlspecialchars((string) ($_SESSION['full_name'] ?? 'Profile'), ENT_QUOTES, 'UTF-8') ?>">
                    <?php if (!empty($_SESSION['avatar_url'])): ?>
                        <img src="<?= htmlspecialchars($_SESSION['avatar_url'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="h-8 w-8 rounded-full object-cover">
                    <?php else: ?>
                        <span class="flex h-8 w-8 items-center justify-center rounded-full bg-accent/15 text-sm font-bold text-accent">
                            <?= htmlspecialchars(mb_strtoupper(mb_substr((string) ($_SESSION['full_name'] ?? '?'), 0, 1)), ENT_QUOTES, 'UTF-8') ?>
                        </span>
                    <?php endif; ?>
                </a>
                <a href="/profile/view.php" class="sb-user-meta min-w-0 flex-1 leading-tight">
                    <p class="truncate text-[12px] font-bold text-ink"><?= htmlspecialchars((string) ($_SESSION['full_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
                    <p class="text-[10px] capitalize text-muted"><?= htmlspecialchars((string) $current_role, ENT_QUOTES, 'UTF-8') ?></p>
                </a>
                <a href="/auth/logout.php" aria-label="Log out" title="Log out" class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-muted hover:bg-surface2 hover:text-ink">
                    <?php icon('logout', 'w-4 h-4'); ?>
                </a>
            </div>
        </div>
    </aside>

    <!-- Desktop Top-Right Floating Notification Bell removed; moved into Top Navigation Header -->

    <script>
    (function () {
        document.addEventListener('click', function (e) {
            if (e.target.closest('#sb-theme-cycle-btn')) {
                var isDark = document.documentElement.classList.contains('dark');
                var target = isDark ? 'light' : 'dark';
                var btn = document.querySelector('[data-theme-set="' + target + '"]');
                if (btn) btn.click();
            }
        });
    })();
    </script>
<?php endif; ?>

<div class="min-w-0 <?= ($is_app_user && empty($hide_bottom_nav)) ? 'lg:pb-10' : '' ?>">
    <?php if ($is_app_user && empty($no_shell)): ?>
        <!-- Desktop Top Navigation Header: Brand | Global Search | Create / Notifications / Profile -->
        <header class="sticky top-0 z-30 hidden h-14 items-center justify-between gap-6 border-b border-line bg-surface/95 px-6 backdrop-blur lg:flex">
            <a href="/index.php" class="flex shrink-0 items-center gap-2">
                <img src="/assets/images/logo-nav.png" alt="Higoffe" class="h-6 w-auto dark:hidden">
                <img src="/assets/images/logo-nav-light.png" alt="Higoffe" class="hidden h-6 w-auto dark:block">
            </a>

            <form method="get" action="/cafes/discover.php" class="mx-auto w-full max-w-md">
                <div class="relative">
                    <span class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-muted">
                        <?php icon('magnifying-glass', 'w-4 h-4'); ?>
                    </span>
                    <input type="search" name="q" value="<?= htmlspecialchars((string) ($_GET['q'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                           placeholder="Search cafés, people, drinks…"
                           class="w-full rounded-full border border-line bg-surface2 py-1.5 pl-10 pr-4 text-xs text-ink placeholder:text-muted focus:border-accent focus:outline-none">
                </div>
            </form>

            <div class="flex shrink-0 items-center gap-2">
                <a href="/feed/create_post.php" title="Create post" aria-label="Create post"
                   class="flex h-9 w-9 items-center justify-center rounded-full border border-line bg-surface2 text-ink transition hover:border-accent hover:text-accent">
                    <?php icon('plus', 'w-4 h-4'); ?>
                </a>
                <a href="/notifications.php" title="Notifications" aria-label="Notifications" data-tour="notif-bell"
                   class="relative flex h-9 w-9 items-center justify-center rounded-full border border-line bg-surface2 text-ink transition hover:border-accent hover:text-accent <?= strpos($current_path, '/notifications.php') === 0 ? 'ring-2 ring-accent text-accent' : '' ?>">
                    <?php icon('bell', 'w-4 h-4'); ?>
                    <?php if ($unread_notifications > 0): ?>
                        <span class="absolute -right-1 -top-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-rose-500 px-1 text-[9px] font-bold text-white shadow-sm">
                            <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-rose-400 opacity-60"></span>
                            <span class="relative"><?= $unread_notifications > 99 ? '99+' : $unread_notifications ?></span>
                        </span>
                    <?php endif; ?>
                </a>
                <a href="/profile/view.php" title="Profile" aria-label="Profile"
                   class="flex h-9 w-9 items-center justify-center overflow-hidden rounded-full border border-line bg-surface2 text-ink transition hover:border-accent">
                    <?php if (!empty($_SESSION['avatar_url'])): ?>
                        <img src="<?= htmlspecialchars($_SESSION['avatar_url'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="h-full w-full object-cover">
                    <?php else: ?>
                        <span class="text-xs font-bold text-accent">
                            <?= htmlspecialchars(mb_strtoupper(mb_substr((string) ($_SESSION['full_name'] ?? '?'), 0, 1)), ENT_QUOTES, 'UTF-8') ?>
                        </span>
                    <?php endif; ?>
                </a>
            </div>
        </header>
    <?php endif; ?>
<?php if (!$no_shell): ?>
    <?php if ($page_title !== null): ?>
        <!-- Mobile sub-page top bar: back + title -->
        <header class="sticky top-0 z-40 flex items-center justify-between gap-2 border-b border-line bg-cream/95 px-2 py-2.5 backdrop-blur lg:hidden">
            <div class="flex min-w-0 items-center gap-2">
                <a href="<?= htmlspecialchars($back_url, ENT_QUOTES, 'UTF-8') ?>" aria-label="Back" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-ink active:bg-surface2">
                    <?php icon('arrow-left', 'w-5 h-5'); ?>
                </a>
                <h1 class="truncate text-[15px] font-bold text-ink"><?= htmlspecialchars($page_title, ENT_QUOTES, 'UTF-8') ?></h1>
            </div>
            <button type="button" data-theme-toggle class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-muted hover:bg-surface2">
                <span class="theme-icon-light hidden"><?php icon('sun', 'w-4 h-4'); ?></span>
                <span class="theme-icon-dark hidden"><?php icon('moon', 'w-4 h-4'); ?></span>
                <span class="theme-icon-system"><?php icon('computer-desktop', 'w-4 h-4'); ?></span>
            </button>
        </header>
        <!-- Desktop slim title strip -->
        <div class="hidden items-center gap-2 px-6 pt-5 lg:flex">
            <a href="<?= htmlspecialchars($back_url, ENT_QUOTES, 'UTF-8') ?>" class="flex h-8 w-8 items-center justify-center rounded-full text-muted hover:bg-surface2 hover:text-ink">
                <?php icon('arrow-left', 'w-4 h-4'); ?>
            </a>
            <h1 class="text-lg font-black text-ink"><?= htmlspecialchars($page_title, ENT_QUOTES, 'UTF-8') ?></h1>
        </div>
    <?php else: ?>
        <!-- Mobile main top bar (minimal: Logo + Theme toggle + Create + Notifications + Messages) -->
        <header class="sticky top-0 z-40 border-b border-line bg-cream/95 px-4 py-2.5 backdrop-blur lg:hidden">
            <div class="flex items-center justify-between">
                <a href="/index.php" class="flex items-center">
                    <img src="/assets/images/logo-nav.png" alt="Higoffe" class="h-6 w-auto dark:hidden">
                    <img src="/assets/images/logo-nav-light.png" alt="Higoffe" class="hidden h-6 w-auto dark:block">
                </a>
                <div class="flex items-center gap-1">
                    <?php if ($is_app_user): ?>
                        <button type="button" class="location-chip flex items-center gap-1 rounded-full border border-line bg-surface px-2.5 py-1 text-[11px] font-semibold text-muted active:opacity-80" title="Click to use current location">
                            <?php icon('map-pin-solid', 'w-3 h-3 text-accent'); ?>
                            <span class="location-chip-label max-w-[72px] truncate">Location</span>
                        </button>
                        <button type="button" data-theme-toggle class="flex h-8 w-8 items-center justify-center rounded-full text-muted hover:bg-surface2" aria-label="Switch theme">
                            <span class="theme-icon-light hidden"><?php icon('sun', 'w-4 h-4'); ?></span>
                            <span class="theme-icon-dark hidden"><?php icon('moon', 'w-4 h-4'); ?></span>
                            <span class="theme-icon-system"><?php icon('computer-desktop', 'w-4 h-4'); ?></span>
                        </button>
                        <a href="/notifications.php" aria-label="Notifications" data-tour="notif-bell" class="relative flex h-8 w-8 items-center justify-center rounded-full text-muted active:bg-surface2">
                            <?php icon('bell', 'w-5 h-5'); ?>
                            <?php if ($unread_notifications > 0): ?>
                                <span class="absolute right-0.5 top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-accent px-1 text-[9px] font-bold text-white"><?= $unread_notifications > 9 ? '9+' : $unread_notifications ?></span>
                            <?php endif; ?>
                        </a>
                        <a href="/chat/inbox.php" aria-label="Messages" class="relative flex h-8 w-8 items-center justify-center rounded-full text-muted active:bg-surface2">
                            <?php icon('chat-bubble', 'w-5 h-5'); ?>
                            <?php if ($unread_messages > 0): ?>
                                <span class="absolute right-0.5 top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-accent px-1 text-[9px] font-bold text-white"><?= $unread_messages > 9 ? '9+' : $unread_messages ?></span>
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
