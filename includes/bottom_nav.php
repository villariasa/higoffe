<?php
// Fixed 5-tab bottom navigation — mobile only (desktop uses the left sidebar).
require_once __DIR__ . '/icons.php';

$nav_role = $_SESSION['role'] ?? null;
if ($nav_role !== 'customer' && $nav_role !== 'seller') {
    return;
}

$path = $_SERVER['SCRIPT_NAME'] ?? '';
$msg_badge = $unread_messages ?? 0;

if ($nav_role === 'customer') {
    $tabs = [
        ['label' => 'Home',     'href' => '/feed/index.php',       'match' => '/feed/index.php',       'icon' => 'home',             'tour' => 'home'],
        ['label' => 'Explore',  'href' => '/cafes/discover.php',   'match' => '/cafes/',               'icon' => 'magnifying-glass', 'tour' => 'explore'],
        ['label' => 'Post',     'href' => '/feed/create_post.php', 'match' => '/feed/create_post.php', 'icon' => 'plus',             'tour' => 'post'],
        ['label' => 'Messages', 'href' => '/chat/inbox.php',       'match' => '/chat/',                'icon' => 'chat-bubble',      'tour' => 'inbox', 'badge' => $msg_badge],
        ['label' => 'Profile',  'href' => '/profile/view.php',     'match' => '/profile/',             'icon' => 'user-circle',      'tour' => 'profile'],
    ];
} else {
    $tabs = [
        ['label' => 'Home',    'href' => '/queue/index.php',             'match' => '/queue/',               'icon' => 'home',        'tour' => 'home'],
        ['label' => 'Feed',    'href' => '/feed/index.php',              'match' => '/feed/index.php',       'icon' => 'storefront',  'tour' => 'feed'],
        ['label' => 'Post',    'href' => '/feed/create_post.php',        'match' => '/feed/create_post.php', 'icon' => 'plus',        'tour' => 'post'],
        ['label' => 'Orders',  'href' => '/orders/seller_dashboard.php', 'match' => '/orders/',              'icon' => 'receipt',     'tour' => 'orders'],
        ['label' => 'Profile', 'href' => '/profile/view.php',            'match' => '/profile/',             'icon' => 'user-circle', 'tour' => 'profile'],
    ];
}
?>
<nav class="fixed bottom-0 inset-x-0 z-50 mx-auto w-full border-t border-line bg-surface/95 backdrop-blur lg:hidden">
    <div class="mx-auto grid max-w-md grid-cols-5">
        <?php foreach ($tabs as $tab): ?>
            <?php $is_tab_active = strpos($path, $tab['match']) === 0; ?>
            <?php if ($tab['icon'] === 'plus'): ?>
                <a href="/feed/index.php?compose=1" data-open-composer="1" data-tour="nav-<?= $tab['tour'] ?>" class="flex flex-col items-center justify-center py-1.5" aria-label="Create post">
                    <span class="-mt-4 flex h-11 w-11 items-center justify-center rounded-full bg-accent text-white shadow-md">
                        <?php icon('plus', 'w-6 h-6'); ?>
                    </span>
                    <span class="mt-0.5 text-[10px] font-semibold <?= $is_tab_active ? 'text-accent' : 'text-muted' ?>"><?= $tab['label'] ?></span>
                </a>
            <?php elseif ($tab['tour'] === 'profile'): ?>
                <a href="<?= $tab['href'] ?>" data-tour="nav-<?= $tab['tour'] ?>" class="flex flex-col items-center justify-center gap-0.5 py-2">
                    <?php if (!empty($_SESSION['avatar_url'])): ?>
                        <img src="<?= htmlspecialchars($_SESSION['avatar_url'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="h-5 w-5 rounded-full object-cover <?= $is_tab_active ? 'ring-2 ring-accent' : 'opacity-80' ?>">
                    <?php else: ?>
                        <?php icon('user-circle', 'w-5 h-5 ' . ($is_tab_active ? 'text-accent' : 'text-muted')); ?>
                    <?php endif; ?>
                    <span class="text-[10px] font-semibold <?= $is_tab_active ? 'text-accent' : 'text-muted' ?>"><?= $tab['label'] ?></span>
                </a>
            <?php else: ?>
                <a href="<?= $tab['href'] ?>" data-tour="nav-<?= $tab['tour'] ?>" class="relative flex flex-col items-center justify-center gap-0.5 py-2">
                    <span class="relative">
                        <?php icon($tab['icon'], 'w-5 h-5 ' . ($is_tab_active ? 'text-accent' : 'text-muted')); ?>
                        <?php if (!empty($tab['badge']) && $tab['badge'] > 0): ?>
                            <span class="absolute -right-2 -top-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-accent px-1 text-[9px] font-bold text-white"><?= $tab['badge'] > 9 ? '9+' : $tab['badge'] ?></span>
                        <?php endif; ?>
                    </span>
                    <span class="text-[10px] font-semibold <?= $is_tab_active ? 'text-accent' : 'text-muted' ?>"><?= $tab['label'] ?></span>
                </a>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
</nav>
