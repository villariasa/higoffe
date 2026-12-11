<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/Product.php';
require_once __DIR__ . '/../models/ProductReview.php';
require_once __DIR__ . '/../models/Cafe.php';
require_once __DIR__ . '/../models/Notification.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/components.php';

$product_id = trim((string) ($_GET['id'] ?? ''));
$user_id = (string) $_SESSION['user_id'];
$is_customer = $_SESSION['role'] === 'customer';

$pdo = (new Database())->connect();
$productModel = new Product($pdo);
$product = $productModel->getByIdWithMeta($product_id, $user_id);

if (!$product || !$product['is_available']) {
    header("Location: /cafes/discover.php");
    exit;
}

$reviewModel = new ProductReview($pdo);
$can_review = $is_customer && $reviewModel->canReview($user_id, $product_id);
$review_error = '';

if ($is_customer && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit_review') {
    $rating = (int) ($_POST['rating'] ?? 0);
    $review_text = (string) trim($_POST['review_text'] ?? '');
    if (!$can_review) {
        // Server-side verified-buyer gate — a crafted POST must fail too.
        $review_error = 'You can only review items from your completed orders.';
    } elseif ($rating < 1 || $rating > 5) {
        $review_error = 'Pick a rating from 1 to 5.';
    } else {
        $reviewModel->upsert($product_id, $user_id, $rating, $review_text);
        $cafe = (new Cafe($pdo))->getById((string) $product['cafe_id']);
        if ($cafe && (string) $cafe['owner_user_id'] !== $user_id) {
            (new Notification($pdo))->create((string) $cafe['owner_user_id'], $_SESSION['full_name'] . ' left a ' . $rating . '-star review on "' . $product['product_name'] . '".', '/menu/view.php?id=' . $product_id);
        }
        header("Location: /menu/view.php?id={$product_id}");
        exit;
    }
}

$reviews = $reviewModel->getForProduct($product_id);
$own_review = $is_customer ? $reviewModel->getOwn($product_id, $user_id) : null;

$page_title = $product['product_name'];
$back_url = '/cafes/view.php?id=' . (string) $product['cafe_id'];
require_once __DIR__ . '/../includes/header.php';
?>

<div class="px-4 py-4 lg:mx-auto lg:max-w-2xl lg:px-0">
    <!-- Product card -->
    <div class="overflow-hidden rounded-3xl border border-line bg-surface shadow-sm">
        <?php if (!empty($product['image_url'])): ?>
            <img src="<?= htmlspecialchars(Uploads::mediaUrl($product['image_url']), ENT_QUOTES, 'UTF-8') ?>" alt="" decoding="async" class="lightbox-img max-h-80 w-full cursor-pointer bg-surface2/40 object-cover lg:max-h-96">
        <?php endif; ?>
        <div class="p-4 sm:p-5">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <h1 class="text-xl font-black tracking-tight text-ink"><?= htmlspecialchars($product['product_name'], ENT_QUOTES, 'UTF-8') ?></h1>
                    <a href="/cafes/view.php?id=<?= (string) $product['cafe_id'] ?>" class="mt-1 inline-flex items-center gap-1.5 text-xs font-semibold text-muted hover:text-accent">
                        <?php render_avatar($product['cafe_logo_url'] ?? null, $product['cafe_name'], 'w-5 h-5'); ?>
                        <span><?= htmlspecialchars($product['cafe_name'], ENT_QUOTES, 'UTF-8') ?></span>
                    </a>
                    <div class="mt-1.5"><?php render_stars(isset($product['rating_avg']) ? (float) $product['rating_avg'] : null, (int) ($product['rating_count'] ?? 0)); ?></div>
                </div>
                <div class="shrink-0 text-right">
                    <p class="text-xl font-black text-accent">&#8369;<?= number_format((float) $product['base_price'], 2) ?></p>
                    <button type="button" id="product-like-btn"
                            class="mt-1 inline-flex items-center gap-1 text-xs font-semibold <?= $product['liked_by_viewer'] ? 'text-accent' : 'text-muted' ?>"
                            data-product-id="<?= $product_id ?>" aria-label="Like this item">
                        <span class="heart-outline <?= $product['liked_by_viewer'] ? 'hidden' : '' ?>"><?php icon('heart', 'w-[18px] h-[18px]'); ?></span>
                        <span class="heart-solid <?= $product['liked_by_viewer'] ? '' : 'hidden' ?>"><?php icon('heart-solid', 'w-[18px] h-[18px]'); ?></span>
                        <span class="like-count"><?= (int) $product['like_count'] ?></span>
                    </button>
                </div>
            </div>

            <?php if (!empty($product['description'])): ?>
                <p class="mt-3 text-sm leading-relaxed text-muted"><?= nl2br(htmlspecialchars($product['description'], ENT_QUOTES, 'UTF-8')) ?></p>
            <?php endif; ?>

            <div class="mt-4 space-y-2">
                <?php if ($is_customer): ?>
                    <a href="/orders/quick_order.php?cafe_id=<?= (string) $product['cafe_id'] ?>&product_id=<?= $product_id ?>"
                       class="flex w-full items-center justify-center gap-2 rounded-2xl bg-accent py-3 text-sm font-extrabold text-white shadow-sm transition hover:opacity-95 active:scale-[0.99]">
                        <?php icon('shopping-bag', 'w-4 h-4'); ?>
                        <span>Order Now</span>
                    </a>
                    <div class="grid grid-cols-2 gap-2">
                        <form method="post" action="/chat/start.php">
                            <input type="hidden" name="cafe_id" value="<?= (string) $product['cafe_id'] ?>">
                            <input type="hidden" name="product_id" value="<?= $product_id ?>">
                            <button type="submit" class="flex w-full items-center justify-center gap-1.5 whitespace-nowrap rounded-xl border border-line bg-surface2 px-3 py-2.5 text-xs font-bold text-ink transition hover:border-accent hover:text-accent">
                                <?php icon('chat-bubble', 'w-4 h-4 shrink-0'); ?>
                                <span>Ask in chat</span>
                            </button>
                        </form>
                        <a href="/feed/create_post.php?product_id=<?= $product_id ?>"
                           class="flex items-center justify-center gap-1.5 whitespace-nowrap rounded-xl border border-line bg-surface2 px-3 py-2.5 text-xs font-bold text-ink transition hover:border-accent hover:text-accent">
                            <?php icon('photo', 'w-4 h-4 shrink-0'); ?>
                            <span>Share a post</span>
                        </a>
                    </div>
                <?php else: ?>
                    <a href="/feed/create_post.php?product_id=<?= $product_id ?>"
                       class="flex w-full items-center justify-center gap-1.5 whitespace-nowrap rounded-2xl border border-line bg-surface2 px-4 py-2.5 text-sm font-bold text-ink transition hover:border-accent hover:text-accent">
                        <?php icon('photo', 'w-4 h-4 shrink-0'); ?>
                        <span>Share a post</span>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Reviews -->
    <section class="mt-5">
        <h2 class="mb-2.5 text-sm font-extrabold text-ink">Reviews</h2>
        <div class="space-y-2.5">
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
                            <span class="text-[11px] text-muted">Verified — you've ordered this</span>
                        </div>
                        <textarea name="review_text" rows="2" maxlength="1000" placeholder="How was it?" class="mt-2 w-full rounded-xl border border-line bg-surface2 p-2.5 text-sm text-ink placeholder:text-muted focus:border-accent focus:outline-none"><?= htmlspecialchars($own_review['review_text'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                        <button type="submit" class="mt-2 rounded-full bg-accent px-4 py-2 text-xs font-bold text-white hover:opacity-90"><?= $own_review ? 'Update review' : 'Post review' ?></button>
                    </form>
                <?php else: ?>
                    <p class="rounded-2xl border border-line bg-surface p-3.5 text-xs text-muted">Reviews are from verified buyers — order this item to leave one.</p>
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
                                <p class="truncate text-xs font-bold text-ink"><?= htmlspecialchars($review['reviewer_name'], ENT_QUOTES, 'UTF-8') ?></p>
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

<script>
document.getElementById('product-like-btn').addEventListener('click', async function () {
    const btn = this;
    const res = await fetch('/menu/like.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'product_id=' + encodeURIComponent(btn.dataset.productId)
    });
    const data = await res.json();
    btn.querySelector('.like-count').textContent = data.like_count;
    btn.classList.toggle('text-accent', data.liked);
    btn.classList.toggle('text-muted', !data.liked);
    btn.querySelector('.heart-outline').classList.toggle('hidden', data.liked);
    btn.querySelector('.heart-solid').classList.toggle('hidden', !data.liked);
});
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
