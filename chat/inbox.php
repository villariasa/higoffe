<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/components.php';

$pdo = (new Database())->connect();
$user_id = (string) $_SESSION['user_id'];
$role = $_SESSION['role'];

if ($role !== 'customer' && $role !== 'seller') {
    header("Location: /index.php");
    exit;
}

$page_title = 'Messages';
$back_url = '/feed/index.php';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="lg:grid lg:h-[calc(100vh-5rem)] lg:grid-cols-[360px_minmax(0,1fr)] lg:gap-0 lg:px-6 lg:pt-4">
    <div class="h-[calc(100dvh-8rem)] overflow-hidden lg:h-full lg:rounded-l-2xl lg:border lg:border-line lg:bg-surface">
        <?php include __DIR__ . '/_conversation_list.php'; ?>
    </div>
    <div class="hidden lg:flex lg:flex-col lg:items-center lg:justify-center lg:rounded-r-2xl lg:border lg:border-l-0 lg:border-line lg:bg-surface2/40">
        <span class="flex h-16 w-16 items-center justify-center rounded-full border border-line bg-surface text-muted">
            <?php icon('chat-bubble', 'w-7 h-7'); ?>
        </span>
        <p class="mt-3 text-base font-bold text-ink">Your messages</p>
        <p class="mt-1 text-xs text-muted">Pick a café or friend on the left to view your chat and orders.</p>
        <?php if ($role === 'customer'): ?>
            <a href="/cafes/discover.php" class="mt-4 rounded-full bg-accent px-4 py-2 text-xs font-bold text-white hover:opacity-95">Explore cafés</a>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
