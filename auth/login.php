<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../config/GoogleOAuth.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/PostImage.php';
require_once __DIR__ . '/../includes/password_field.php';
require_once __DIR__ . '/../includes/icons.php';

require_once __DIR__ . '/../includes/session_bootstrap.php';
higoffe_session_start();

if (!empty($_SESSION['user_id'])) {
    header('Location: /index.php');
    exit;
}

$error = trim((string) ($_GET['google_error'] ?? ''));
$submitted_email = '';

$pdo = (new Database())->connect();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = (string) trim($_POST['email'] ?? '');
    $password = (string) ($_POST['password'] ?? '');
    $submitted_email = $email;

    require_once __DIR__ . '/../includes/rate_limit.php';
    rate_limit_check('login', $_SERVER['REMOTE_ADDR'] ?? '', 10, 60);

    $userModel = new User($pdo);
    $user = $userModel->getByEmail($email);

    if ($user && $user['is_suspended']) {
        $error = 'This account has been suspended.';
    } elseif (!$user || !password_verify($password, $user['password_hash']) || !$user['email_verified']) {
        $error = 'Incorrect email/password, or your account is not verified yet.';
    } else {
        $_SESSION['user_id']    = $user['user_id'];
        $_SESSION['role']       = $user['role'];
        $_SESSION['full_name']  = $user['full_name'];
        $_SESSION['avatar_url'] = $user['avatar_url'] ?? '';
        header("Location: " . ($user['role'] === 'admin' ? '/admin/index.php' : '/feed/index.php'));
        exit;
    }
}

// Fetch real public posts with images for the showcase collage (NEVER expose author/seller names)
$showcase_posts = [];
$showcase_images = [];
$community_count = 0;
try {
    $showcase_posts = $pdo->query(
        "SELECT p.post_id, p.caption, p.image_url, p.created_at,
                (SELECT COUNT(*) FROM post_likes pl WHERE pl.post_id = p.post_id) AS like_count,
                (SELECT COUNT(*) FROM post_comments pc WHERE pc.post_id = p.post_id) AS comment_count
         FROM posts p
         WHERE p.is_deleted = FALSE AND p.visibility = 'public' AND p.image_url IS NOT NULL AND p.image_url != ''
         ORDER BY p.created_at DESC
         LIMIT 30"
    )->fetchAll();

    if (!empty($showcase_posts)) {
        shuffle($showcase_posts);
        $showcase_images = (new PostImage($pdo))->getForPosts(array_column($showcase_posts, 'post_id'));
    }
    $community_count = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE is_suspended = FALSE")->fetchColumn();
} catch (Throwable $e) {
    $showcase_posts = [];
}

$showcase_pool = [];
foreach ($showcase_posts as $sp) {
    $pid = (string) $sp['post_id'];
    $imgs = array_values(array_filter(array_map(fn($r) => (string) ($r['image_url'] ?? ''), $showcase_images[$pid] ?? [])));
    if (empty($imgs) && !empty($sp['image_url'])) {
        $imgs = [(string) $sp['image_url']];
    }
    $showcase_pool[] = [
        'caption'       => (string) ($sp['caption'] ?? ''),
        'image_url'     => (string) ($sp['image_url'] ?? ''),
        'second_image'  => (string) ($imgs[1] ?? $sp['image_url'] ?? ''),
        'extra_count'   => max(1, count($imgs) - 1),
        'like_count'    => max(12, (int) ($sp['like_count'] ?? 0)),
        'comment_count' => max(3, (int) ($sp['comment_count'] ?? 0)),
    ];
}

$p1 = $showcase_posts[0] ?? null;
$p2 = $showcase_posts[1] ?? ($showcase_posts[0] ?? null);
$p3 = $showcase_posts[2] ?? ($showcase_posts[0] ?? null);
$p3_imgs = $p3 ? ($showcase_images[(string) $p3['post_id']] ?? []) : [];
$p3_img_a = $p3_imgs[0]['image_url'] ?? ($p3['image_url'] ?? '');
$p3_img_b = $p3_imgs[1]['image_url'] ?? ($p2['image_url'] ?? $p3_img_a);

$no_shell = true;
$full_width = true;
require_once __DIR__ . '/../includes/header.php';
?>

<div class="relative flex min-h-screen flex-col justify-between overflow-hidden bg-cream">
    <!-- Subtle warm background blobs matching Higoffe's cream/coffee/orange palette -->
    <div class="pointer-events-none absolute -left-32 -top-32 h-96 w-96 rounded-full bg-amber-200/35 blur-3xl"></div>
    <div class="pointer-events-none absolute -bottom-32 -right-32 h-96 w-96 rounded-full bg-orange-200/35 blur-3xl"></div>

    <?php if ($error !== ''): ?>
        <script>document.addEventListener('DOMContentLoaded', function () { window.higoffeToast(<?= json_encode($error, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>, 'error'); });</script>
    <?php endif; ?>

    <!-- Top Bar -->
    <header class="relative z-10 mx-auto flex w-full max-w-7xl items-center justify-between px-4 py-4 sm:px-8">
        <a href="/auth/login.php" class="flex items-center gap-2.5">
            <img src="/assets/images/logo-nav.png" alt="Higoffe" class="h-9 w-auto">
        </a>

        <button type="button" data-auth-flip="signup" data-auth-role="seller"
                class="rounded-full border border-stone-200 bg-white px-3.5 py-1.5 text-xs font-bold text-coffee shadow-sm hover:border-accent hover:text-accent">
            For Cafés
        </button>
    </header>

    <!-- Main Hero + Showcase Collage + Login Card -->
    <main class="relative z-10 mx-auto grid w-full max-w-7xl flex-1 grid-cols-1 items-center gap-8 px-4 py-4 sm:px-8 lg:grid-cols-12 lg:gap-6">

        <!-- Left Hero Column -->
        <div class="order-2 space-y-5 lg:order-1 lg:col-span-4">
            <h1 id="hero-headline" class="text-4xl font-black leading-[1.08] tracking-tight text-stone-900 sm:text-5xl">
                Discover.<br>
                Order. <span class="text-accent">Connect.</span>
            </h1>
            <p id="hero-subtext" class="max-w-sm text-sm leading-relaxed text-stone-600 sm:text-base">
                A modern café community where you can explore local brews, share coffee moments, and order directly.
            </p>
            <div class="flex flex-wrap items-center gap-3">
                <button type="button" id="hero-join-btn" data-auth-flip="signup" data-auth-role="customer"
                        class="inline-flex items-center gap-2 rounded-full bg-accent px-6 py-3 text-sm font-bold text-white shadow-md hover:opacity-95 active:scale-[0.99] transition">
                    Join Higoffe <span>&rarr;</span>
                </button>
                <button type="button" id="hero-cafe-btn" data-auth-flip="signup" data-auth-role="seller"
                        class="inline-flex items-center rounded-full border border-stone-300 bg-white px-5 py-3 text-xs font-bold text-stone-700 hover:border-coffee hover:text-coffee transition">
                    Register your café
                </button>
                <a href="/cafes/discover.php"
                   class="inline-flex items-center rounded-full px-3 py-3 text-xs font-bold text-accent hover:underline">
                    Explore cafés &rarr;
                </a>
            </div>
            <div class="flex items-center gap-3 pt-1">
                <div class="flex -space-x-2">
                    <span class="flex h-7 w-7 items-center justify-center rounded-full border-2 border-white bg-coffee text-[10px] font-bold text-white">☕</span>
                    <span class="flex h-7 w-7 items-center justify-center rounded-full border-2 border-white bg-accent text-[10px] font-bold text-white">🧋</span>
                    <span class="flex h-7 w-7 items-center justify-center rounded-full border-2 border-white bg-coffee-light text-[10px] font-bold text-white">🥐</span>
                </div>
                <p class="text-xs font-semibold text-stone-500">
                    <?= max(1, $community_count) ?>+ coffee lovers &amp; local cafés <span class="inline-block h-1.5 w-1.5 rounded-full bg-green-500 align-middle"></span>
                </p>
            </div>
        </div>

        <!-- Center Floating Showcase Collage (Real DB Posts, Anonymous Authors) -->
        <div class="order-3 hidden md:flex items-center justify-center lg:order-2 lg:col-span-4">
            <div class="relative h-[430px] w-full max-w-[390px]">
                <!-- Top-Left Post Card -->
                <?php if ($p1): ?>
                    <div id="sc-card-1" class="absolute left-0 top-2 z-20 w-[235px] -rotate-2 rounded-2xl border border-stone-100 bg-white p-3 shadow-xl transition-opacity duration-500">
                        <div class="mb-2 flex items-center gap-2">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-coffee text-xs text-white">☕</span>
                            <div class="min-w-0">
                                <p class="truncate text-[11px] font-bold text-stone-900">Café Moment</p>
                                <p class="text-[9px] text-stone-400">Community feed &middot; Public</p>
                            </div>
                        </div>
                        <p id="sc-1-cap" class="mb-2 line-clamp-2 text-[11px] text-stone-700 <?= empty($p1['caption']) ? 'hidden' : '' ?>"><?= htmlspecialchars($p1['caption'] ?? '', ENT_QUOTES, 'UTF-8') ?></p>
                        <div class="h-28 w-full overflow-hidden rounded-xl bg-stone-100">
                            <img id="sc-1-img" src="<?= htmlspecialchars($p1['image_url'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="h-full w-full object-cover">
                        </div>
                        <div class="mt-2 flex items-center gap-3 text-[10px] font-semibold text-stone-400">
                            <span class="text-accent">&#9829; <span id="sc-1-likes"><?= max(12, (int) $p1['like_count']) ?></span></span>
                            <span>&#128172; <span id="sc-1-comments"><?= max(3, (int) $p1['comment_count']) ?></span></span>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Right Vertical Feature Card -->
                <?php if ($p2): ?>
                    <div id="sc-card-2" class="absolute right-0 top-14 z-10 w-[165px] rotate-2 rounded-2xl border border-stone-100 bg-white p-1.5 shadow-xl transition-opacity duration-500">
                        <div class="relative h-56 w-full overflow-hidden rounded-xl bg-stone-100">
                            <img id="sc-2-img" src="<?= htmlspecialchars($p2['image_url'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="h-full w-full object-cover">
                            <span class="absolute right-2 top-2 rounded-full bg-black/55 px-2 py-0.5 text-[9px] font-bold text-white">Fresh</span>
                        </div>
                        <span class="absolute -bottom-3 -right-2 flex h-10 w-10 items-center justify-center rounded-full bg-accent text-white shadow-lg">
                            <?php icon('heart-solid', 'w-5 h-5'); ?>
                        </span>
                    </div>
                <?php endif; ?>

                <!-- Bottom Multi-Image Post Card -->
                <?php if ($p3): ?>
                    <div id="sc-card-3" class="absolute bottom-2 left-4 z-30 w-[245px] -rotate-1 rounded-2xl border border-stone-100 bg-white p-3 shadow-xl transition-opacity duration-500">
                        <div class="mb-2 flex items-center gap-2">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-accent/15 text-xs text-accent">✨</span>
                            <div class="min-w-0">
                                <p class="truncate text-[11px] font-bold text-stone-900">Featured Brew</p>
                                <p class="text-[9px] text-stone-400">Recently shared</p>
                            </div>
                        </div>
                        <p id="sc-3-cap" class="mb-2 line-clamp-1 text-[11px] text-stone-700 <?= empty($p3['caption']) ? 'hidden' : '' ?>"><?= htmlspecialchars($p3['caption'] ?? '', ENT_QUOTES, 'UTF-8') ?></p>
                        <div class="grid grid-cols-2 gap-1.5">
                            <div class="h-20 overflow-hidden rounded-lg bg-stone-100">
                                <img id="sc-3-img-a" src="<?= htmlspecialchars($p3_img_a, ENT_QUOTES, 'UTF-8') ?>" alt="" class="h-full w-full object-cover">
                            </div>
                            <div class="relative h-20 overflow-hidden rounded-lg bg-stone-100">
                                <img id="sc-3-img-b" src="<?= htmlspecialchars($p3_img_b, ENT_QUOTES, 'UTF-8') ?>" alt="" class="h-full w-full object-cover">
                                <span id="sc-3-extra" class="absolute inset-0 flex items-center justify-center bg-black/40 text-xs font-extrabold text-white">+2</span>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Floating Trending Pill -->
                <div class="absolute bottom-4 right-4 z-30 inline-flex items-center gap-1 rounded-full border border-stone-100 bg-white px-3 py-1.5 text-[11px] font-extrabold text-stone-800 shadow-md">
                    <span>🔥</span> Trending <span>&rsaquo;</span>
                </div>
            </div>
        </div>

        <!-- Right Auth Flip Card (Log in <-> Sign up) -->
        <div id="login-card" class="order-1 lg:order-3 lg:col-span-4" style="perspective:1200px;">
            <div id="auth-flip-shell" class="mx-auto w-full max-w-md rounded-3xl border border-stone-200/80 bg-white p-6 shadow-xl sm:p-8" style="transition:transform 260ms ease,opacity 200ms ease;">
                <div class="mb-5 text-center">
                    <img src="/assets/images/logo-nav.png" alt="Higoffe" class="mx-auto h-10 w-auto">
                    <p id="login-greeting" class="mt-2.5 text-xs font-medium text-stone-500">Welcome back! Please log in to continue.</p>
                </div>

                <!-- Face 1: Log in -->
                <div id="auth-face-login">
                    <form method="post" class="space-y-3.5">
                        <div>
                            <label for="login-email" class="sr-only">Email</label>
                            <div class="relative">
                                <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-stone-400">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75"/></svg>
                                </span>
                                <input type="email" id="login-email" name="email" required
                                       placeholder="Email address"
                                       value="<?= htmlspecialchars($submitted_email, ENT_QUOTES, 'UTF-8') ?>"
                                       class="w-full rounded-full border border-stone-200 bg-cream/60 py-2.5 pl-10 pr-4 text-sm text-stone-900 placeholder:text-stone-400 focus:border-coffee focus:bg-white focus:outline-none">
                            </div>
                        </div>

                        <?php render_password_field('password', 'Password'); ?>

                        <button type="submit"
                                class="flex w-full items-center justify-center gap-2 rounded-full bg-accent py-3 text-sm font-bold text-white shadow-md hover:opacity-95 active:scale-[0.99] transition">
                            Log in <span>&rarr;</span>
                        </button>
                    </form>

                    <div class="mt-3 text-center">
                        <a href="/auth/resend_verification.php" class="text-xs font-semibold text-coffee hover:underline">Resend verification email</a>
                    </div>

                    <!-- Divider -->
                    <div class="my-4 flex items-center gap-3">
                        <div class="h-px flex-1 bg-stone-200"></div>
                        <span class="text-[11px] font-semibold text-stone-400">or</span>
                        <div class="h-px flex-1 bg-stone-200"></div>
                    </div>

                    <!-- Continue with Google -->
                    <a href="/auth/google_login.php"
                       data-google-oauth-popup
                       class="flex w-full items-center justify-center gap-2.5 rounded-full border border-stone-300 bg-white py-2.5 text-sm font-bold text-stone-700 shadow-sm hover:bg-cream active:scale-[0.99] transition">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" aria-hidden="true">
                            <path fill="#EA4335" d="M12 10.2v3.9h5.4c-.2 1.3-1.5 3.9-5.4 3.9-3.2 0-5.9-2.7-5.9-6s2.7-6 5.9-6c1.8 0 3.1.8 3.8 1.5l2.6-2.5C16.8 3.5 14.6 2.6 12 2.6 6.8 2.6 2.6 6.8 2.6 12s4.2 9.4 9.4 9.4c5.4 0 9-3.8 9-9.2 0-.6-.1-1.1-.2-1.6H12z"/>
                            <path fill="#34A853" d="M3.7 7.6l3.2 2.3C7.7 7.8 9.7 6.3 12 6.3c1.8 0 3.1.8 3.8 1.5l2.6-2.5C16.8 3.5 14.6 2.6 12 2.6 8.3 2.6 5.1 4.7 3.7 7.6z"/>
                            <path fill="#FBBC05" d="M12 21.4c2.5 0 4.7-.8 6.3-2.3l-2.9-2.4c-.8.6-1.9 1-3.4 1-2.6 0-4.9-1.7-5.7-4.1l-3.2 2.5c1.4 3.1 4.6 5.3 8.9 5.3z"/>
                            <path fill="#4285F4" d="M21 12.2c0-.6-.1-1.1-.2-1.6H12v3.9h5.4c-.3 1.2-1 2.2-2 2.9l2.9 2.4c1.7-1.6 2.7-4 2.7-7.6z"/>
                        </svg>
                        <span>Continue with Google</span>
                    </a>

                    <p class="mt-5 text-center text-xs text-stone-500">
                        Don't have an account?
                        <button type="button" data-auth-flip="signup" data-auth-role="customer" class="font-bold text-accent hover:underline">Create one</button>
                    </p>
                </div>

                <!-- Face 2: Sign up (Customer / Café Owner toggle) -->
                <div id="auth-face-signup" class="hidden">
                    <div class="mb-4 flex rounded-full border border-stone-200 bg-cream/70 p-1">
                        <button type="button" data-auth-role="customer" class="auth-role-btn flex-1 rounded-full bg-accent py-1.5 text-xs font-bold text-white transition">Coffee Lover</button>
                        <button type="button" data-auth-role="seller" class="auth-role-btn flex-1 rounded-full py-1.5 text-xs font-bold text-stone-600 transition hover:text-stone-900">Café Owner</button>
                    </div>

                    <form id="auth-signup-form" method="post" action="/auth/register_customer.php" class="space-y-3">
                        <div>
                            <label class="sr-only">Full name</label>
                            <input type="text" name="full_name" required placeholder="Your full name"
                                   class="w-full rounded-full border border-stone-200 bg-cream/60 px-4 py-2.5 text-sm text-stone-900 placeholder:text-stone-400 focus:border-coffee focus:bg-white focus:outline-none">
                        </div>
                        <div>
                            <label class="sr-only">Email</label>
                            <input type="email" name="email" required placeholder="Email address"
                                   class="w-full rounded-full border border-stone-200 bg-cream/60 px-4 py-2.5 text-sm text-stone-900 placeholder:text-stone-400 focus:border-coffee focus:bg-white focus:outline-none">
                        </div>
                        <div>
                            <label class="sr-only">Phone (optional)</label>
                            <input type="text" name="phone" placeholder="Phone (optional)"
                                   class="w-full rounded-full border border-stone-200 bg-cream/60 px-4 py-2.5 text-sm text-stone-900 placeholder:text-stone-400 focus:border-coffee focus:bg-white focus:outline-none">
                        </div>

                        <?php render_password_field('password', 'Password'); ?>

                        <button type="submit" id="auth-signup-submit"
                                class="flex w-full items-center justify-center gap-2 rounded-full bg-accent py-3 text-sm font-bold text-white shadow-md hover:opacity-95 active:scale-[0.99] transition">
                            Create account <span>&rarr;</span>
                        </button>
                    </form>

                    <p class="mt-4 text-center text-xs text-stone-500">
                        Already have an account?
                        <button type="button" data-auth-flip="login" class="font-bold text-accent hover:underline">Log in</button>
                    </p>
                </div>
            </div>
        </div>
    </main>

    <!-- Footer -->
    <footer class="relative z-10 mx-auto flex w-full max-w-7xl flex-wrap items-center justify-between gap-2 px-4 py-4 text-[11px] text-stone-500 sm:px-8">
        <div class="flex flex-wrap items-center gap-4">
            <select id="lang-select" aria-label="Language"
                    class="rounded-full border border-stone-200 bg-white/80 px-2.5 py-1 text-[11px] font-semibold text-stone-600 focus:border-coffee focus:outline-none cursor-pointer">
                <option value="en">English (US)</option>
                <option value="ceb">Cebuano (Bisaya)</option>
            </select>
            <button type="button" data-info-modal="privacy" class="hover:text-coffee hover:underline">Privacy</button>
            <button type="button" data-info-modal="terms" class="hover:text-coffee hover:underline">Terms</button>
            <button type="button" data-info-modal="help" class="hover:text-coffee hover:underline">Help</button>
        </div>
        <span class="text-stone-400">&bull; Higoffe &copy; <?= date('Y') ?></span>
    </footer>
</div>

<!-- Footer Info Modal (Privacy / Terms / Help) -->
<div id="footer-info-modal" class="fixed inset-0 z-[70] hidden items-center justify-center bg-black/50 p-4 backdrop-blur-[1px]" role="dialog" aria-modal="true">
    <div class="w-full max-w-md rounded-3xl border border-stone-200 bg-white p-6 shadow-2xl">
        <div class="flex items-center justify-between border-b border-stone-100 pb-3">
            <h2 id="footer-modal-title" class="text-base font-extrabold text-stone-900"></h2>
            <button type="button" id="footer-modal-close" class="flex h-8 w-8 items-center justify-center rounded-full text-lg font-bold text-stone-400 hover:bg-stone-100 hover:text-stone-700">&times;</button>
        </div>
        <div id="footer-modal-body" class="mt-3 space-y-2.5 text-xs leading-relaxed text-stone-600"></div>
        <div class="mt-5 text-right">
            <button type="button" id="footer-modal-ok" class="rounded-full bg-coffee px-5 py-2 text-xs font-bold text-white hover:opacity-95">Got it</button>
        </div>
    </div>
</div>

<script src="/includes/password_toggle.js"></script>
<script>
// Rotate anonymous showcase posts smoothly every 6 seconds without page reload
(function () {
    const pool = <?= json_encode($showcase_pool, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    if (!Array.isArray(pool) || pool.length < 4) return;
    let offset = 0;

    function swapCard(cardId, fn) {
        const card = document.getElementById(cardId);
        if (!card) return;
        card.style.opacity = '0.25';
        setTimeout(function () {
            fn();
            card.style.opacity = '1';
        }, 260);
    }

    const timer = setInterval(function () {
        if (!document.getElementById('sc-card-1')) { clearInterval(timer); return; }
        if (document.hidden) return;
        offset = (offset + 3) % pool.length;
        const a = pool[offset % pool.length];
        const b = pool[(offset + 1) % pool.length];
        const c = pool[(offset + 2) % pool.length];

        swapCard('sc-card-1', function () {
            const cap = document.getElementById('sc-1-cap');
            if (cap) {
                cap.textContent = a.caption || '';
                cap.classList.toggle('hidden', !a.caption);
            }
            const img = document.getElementById('sc-1-img');
            if (img) img.src = a.image_url;
            const likes = document.getElementById('sc-1-likes');
            if (likes) likes.textContent = a.like_count;
            const comments = document.getElementById('sc-1-comments');
            if (comments) comments.textContent = a.comment_count;
        });

        swapCard('sc-card-2', function () {
            const img = document.getElementById('sc-2-img');
            if (img) img.src = b.image_url;
        });

        swapCard('sc-card-3', function () {
            const cap = document.getElementById('sc-3-cap');
            if (cap) {
                cap.textContent = c.caption || '';
                cap.classList.toggle('hidden', !c.caption);
            }
            const imgA = document.getElementById('sc-3-img-a');
            const imgB = document.getElementById('sc-3-img-b');
            const ext  = document.getElementById('sc-3-extra');
            if (imgA) imgA.src = c.image_url;
            if (imgB) imgB.src = c.second_image || c.image_url;
            if (ext) ext.textContent = '+' + (c.extra_count || 1);
        });
    }, 6000);
    document.querySelector('[data-google-oauth-popup]')?.addEventListener('click', (e) => {
        const w = 500;
        const h = 620;
        const left = Math.round((window.screen.width - w) / 2);
        const top = Math.round((window.screen.height - h) / 2);
        const popup = window.open(
            '/auth/google_login.php?popup=1',
            'higoffe_google_oauth',
            `width=${w},height=${h},left=${left},top=${top},menubar=no,toolbar=no,location=yes,status=no,resizable=yes,scrollbars=yes`
        );
        if (popup) {
            e.preventDefault();
            popup.focus();
        }
    });
})();

// Footer Language Switcher + Privacy / Terms / Help Modals
(function () {
    const COPY = {
        en: {
            headline: 'Discover.<br>Order. <span class="text-accent">Connect.</span>',
            subtext: 'A modern café community where you can explore local brews, share coffee moments, and order directly.',
            join: 'Join Higoffe <span>&rarr;</span>',
            cafe: 'Register your café',
            greeting: 'Welcome back! Please log in to continue.'
        },
        ceb: {
            headline: 'Diskobre.<br>Order. <span class="text-accent">Storya.</span>',
            subtext: 'Usa ka modernong café community diin makapangita kag lami nga kape, maka-share og moments, ug maka-order dayon.',
            join: 'Apil sa Higoffe <span>&rarr;</span>',
            cafe: 'Irehistro imong café',
            greeting: 'Maayong pagbalik! Palihug pag-log in aron makapadayon.'
        }
    };

    const langSelect = document.getElementById('lang-select');
    function applyLang(code) {
        const t = COPY[code] || COPY.en;
        const h = document.getElementById('hero-headline');
        const s = document.getElementById('hero-subtext');
        const j = document.getElementById('hero-join-btn');
        const c = document.getElementById('hero-cafe-btn');
        const g = document.getElementById('login-greeting');
        if (h) h.innerHTML = t.headline;
        if (s) s.textContent = t.subtext;
        if (j) j.innerHTML = t.join;
        if (c) c.textContent = t.cafe;
        if (g) g.textContent = t.greeting;
    }

    if (langSelect) {
        const saved = localStorage.getItem('higoffe_lang') || 'en';
        langSelect.value = COPY[saved] ? saved : 'en';
        applyLang(langSelect.value);
        langSelect.addEventListener('change', function () {
            localStorage.setItem('higoffe_lang', langSelect.value);
            applyLang(langSelect.value);
        });
    }

    // Flip-card toggle between Log in and Sign up (Customer / Café Owner)
    const shell      = document.getElementById('auth-flip-shell');
    const faceLogin  = document.getElementById('auth-face-login');
    const faceSignup = document.getElementById('auth-face-signup');
    const signupForm = document.getElementById('auth-signup-form');
    const signupSub  = document.getElementById('auth-signup-submit');
    const greeting   = document.getElementById('login-greeting');

    function setRole(role) {
        const isSeller = role === 'seller';
        if (signupForm) signupForm.action = isSeller ? '/auth/register_seller.php' : '/auth/register_customer.php';
        if (signupSub) signupSub.innerHTML = isSeller ? 'Register café <span>&rarr;</span>' : 'Create account <span>&rarr;</span>';
        if (greeting && !faceSignup.classList.contains('hidden')) {
            greeting.textContent = isSeller ? 'Register your café on Higoffe.' : 'Join Higoffe in seconds.';
        }
        document.querySelectorAll('.auth-role-btn').forEach(function (btn) {
            const on = btn.dataset.authRole === (isSeller ? 'seller' : 'customer');
            btn.className = 'auth-role-btn flex-1 rounded-full py-1.5 text-xs font-bold transition ' +
                (on ? 'bg-accent text-white' : 'text-stone-600 hover:text-stone-900');
        });
    }

    function flipTo(face, role) {
        if (!shell || !faceLogin || !faceSignup) return;
        const toSignup = face === 'signup';
        shell.style.transform = 'rotateY(90deg) scale(0.97)';
        shell.style.opacity = '0.35';
        setTimeout(function () {
            faceLogin.classList.toggle('hidden', toSignup);
            faceSignup.classList.toggle('hidden', !toSignup);
            if (toSignup) {
                setRole(role || 'customer');
            } else {
                applyLang(langSelect ? langSelect.value : 'en');
            }
            shell.style.transform = 'rotateY(0deg) scale(1)';
            shell.style.opacity = '1';
            document.getElementById('login-card')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }, 160);
    }

    document.addEventListener('click', function (e) {
        const flipBtn = e.target.closest('[data-auth-flip]');
        if (flipBtn) {
            e.preventDefault();
            flipTo(flipBtn.dataset.authFlip, flipBtn.dataset.authRole);
            return;
        }
        const roleBtn = e.target.closest('.auth-role-btn');
        if (roleBtn) {
            setRole(roleBtn.dataset.authRole);
        }
    });

    if (new URLSearchParams(window.location.search).get('mode') === 'signup') {
        flipTo('signup', 'customer');
    }

    const INFO = {
        privacy: {
            title: 'Privacy Policy',
            body: '<p><strong>Account &amp; Google Sign-In:</strong> Higoffe only collects your name, email address, and profile photo to create and secure your account.</p>'
                + '<p><strong>Location &amp; Orders:</strong> Your location is only used when you choose to discover nearby cafés or set a delivery address. Order details are shared only with the café fulfilling your order.</p>'
                + '<p><strong>Media:</strong> Uploaded photos are stored securely on Cloudflare R2 and never sold to third parties.</p>'
        },
        terms: {
            title: 'Terms of Service',
            body: '<p><strong>Community Guidelines:</strong> Keep posts, reviews, and messages respectful. Spam, harassment, or fake orders may result in account suspension.</p>'
                + '<p><strong>Orders &amp; Payments:</strong> Cafés set their own menu prices and availability. Confirmed orders are fulfilled directly by the partner café.</p>'
                + '<p><strong>Accounts:</strong> You are responsible for keeping your login credentials secure.</p>'
        },
        help: {
            title: 'Help & Support',
            body: '<p><strong>Did not receive your verification email?</strong> Check your Spam/Promotions folder or use <a href="/auth/resend_verification.php" class="font-bold text-accent underline">Resend verification email</a>.</p>'
                + '<p><strong>Continue with Google:</strong> Existing accounts sign in automatically; new Google users can pick Customer or Seller on the next step.</p>'
                + '<p><strong>Order issues:</strong> Open your conversation with the café in Inbox to message them directly or view your order status.</p>'
        }
    };

    const modal = document.getElementById('footer-info-modal');
    const mTitle = document.getElementById('footer-modal-title');
    const mBody = document.getElementById('footer-modal-body');
    function closeInfo() {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }
    document.querySelectorAll('[data-info-modal]').forEach(btn => {
        btn.addEventListener('click', () => {
            const item = INFO[btn.dataset.infoModal];
            if (!item) return;
            mTitle.textContent = item.title;
            mBody.innerHTML = item.body;
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        });
    });
    document.getElementById('footer-modal-close')?.addEventListener('click', closeInfo);
    document.getElementById('footer-modal-ok')?.addEventListener('click', closeInfo);
    modal?.addEventListener('click', e => { if (e.target === modal) closeInfo(); });
    document.querySelector('[data-google-oauth-popup]')?.addEventListener('click', (e) => {
        const w = 500;
        const h = 620;
        const left = Math.round((window.screen.width - w) / 2);
        const top = Math.round((window.screen.height - h) / 2);
        const popup = window.open(
            '/auth/google_login.php?popup=1',
            'higoffe_google_oauth',
            `width=${w},height=${h},left=${left},top=${top},menubar=no,toolbar=no,location=yes,status=no,resizable=yes,scrollbars=yes`
        );
        if (popup) {
            e.preventDefault();
            popup.focus();
        }
    });
})();
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
