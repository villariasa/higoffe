<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../config/GoogleOAuth.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../includes/icons.php';
require_once __DIR__ . '/../includes/session_bootstrap.php';
higoffe_session_start();

$pending = $_SESSION['pending_google_user'] ?? null;
if (!is_array($pending) || empty($pending['google_id']) || empty($pending['email'])) {
    header('Location: /auth/login.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $role = ($_POST['role'] ?? '') === 'seller' ? 'seller' : (($_POST['role'] ?? '') === 'customer' ? 'customer' : '');
    if ($role === '') {
        $error = 'Please choose Customer or Seller to continue.';
    } else {
        $pdo = (new Database())->connect();
        $userModel = new User($pdo);

        // Guard against race / double-submit
        $existing = $userModel->getByGoogleId($pending['google_id']) ?: $userModel->getByEmail($pending['email']);
        if ($existing) {
            $user_id = (string) $existing['user_id'];
            $final_role = $existing['role'];
        } else {
            $user_id = $userModel->createFromGoogle(
                $role,
                (string) $pending['full_name'],
                (string) $pending['email'],
                (string) $pending['google_id'],
                (string) ($pending['avatar_url'] ?? '')
            );
            $final_role = $role;
        }

        unset($_SESSION['pending_google_user']);
        $_SESSION['user_id']    = $user_id;
        $_SESSION['role']       = $final_role;
        $_SESSION['full_name']  = $pending['full_name'];
        $_SESSION['avatar_url'] = $pending['avatar_url'] ?? '';

        GoogleOAuth::finishRedirect($final_role === 'seller' ? '/cafes/profile.php' : '/feed/index.php');
    }
}

$no_shell = true;
require_once __DIR__ . '/../includes/header.php';
?>

<div class="flex min-h-screen items-center justify-center px-4 py-10">
    <div class="w-full max-w-md rounded-3xl border border-stone-200 bg-white p-6 shadow-sm sm:p-8">
        <div class="text-center">
            <img src="/assets/images/logo-nav.png" alt="Higoffe" class="mx-auto h-10 w-auto">
            <h1 class="mt-4 text-xl font-black text-stone-900">Choose your account type</h1>
            <p class="mt-1 text-xs text-stone-500">
                Signed in with Google as <span class="font-bold text-stone-700"><?= htmlspecialchars($pending['email'], ENT_QUOTES, 'UTF-8') ?></span>
            </p>
        </div>

        <?php if ($error !== ''): ?>
            <p class="mt-4 rounded-xl bg-red-50 px-3 py-2 text-xs font-semibold text-red-600"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>

        <form method="post" class="mt-6 space-y-3">
            <button type="submit" name="role" value="customer"
                    class="flex w-full items-center gap-3.5 rounded-2xl border-2 border-stone-200 bg-cream p-4 text-left transition hover:border-accent hover:bg-white">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-accent/15 text-accent">
                    <?php icon('user-circle', 'w-6 h-6'); ?>
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block text-sm font-extrabold text-stone-900">Customer</span>
                    <span class="block text-xs text-stone-500">Discover local cafés, share coffee moments, and order.</span>
                </span>
                <span class="text-xs font-bold text-accent">&rarr;</span>
            </button>

            <button type="submit" name="role" value="seller"
                    class="flex w-full items-center gap-3.5 rounded-2xl border-2 border-stone-200 bg-cream p-4 text-left transition hover:border-coffee hover:bg-white">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-coffee/15 text-coffee">
                    <?php icon('storefront', 'w-6 h-6'); ?>
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block text-sm font-extrabold text-stone-900">Seller / Café Owner</span>
                    <span class="block text-xs text-stone-500">Set up your café storefront, manage your menu, and take orders.</span>
                </span>
                <span class="text-xs font-bold text-coffee">&rarr;</span>
            </button>
        </form>

        <p class="mt-5 text-center text-xs text-stone-400">
            <a href="/auth/login.php" class="hover:text-stone-600">Cancel and return to login</a>
        </p>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
