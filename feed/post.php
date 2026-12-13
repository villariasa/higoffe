<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/Post.php';
require_once __DIR__ . '/../models/PostImage.php';
require_once __DIR__ . '/../models/PostComment.php';
require_once __DIR__ . '/../includes/session_bootstrap.php';
higoffe_session_start();
require_once __DIR__ . '/../includes/components.php';

$post_id = trim((string) ($_GET['id'] ?? ''));
$viewer_id = (!empty($_SESSION['user_id']) && !ctype_digit((string) $_SESSION['user_id'])) ? (string) $_SESSION['user_id'] : '';
$is_guest = $viewer_id === '';

$pdo = (new Database())->connect();
$postModel = new Post($pdo);
$post = $postModel->getByIdWithMeta($viewer_id, $post_id);

if (!$post) {
    header("Location: " . ($is_guest ? '/auth/login.php' : '/feed/index.php'));
    exit;
}

$commentModel = new PostComment($pdo);
$comments = $commentModel->getForPost($post_id);
$is_cafe_post = !empty($post['cafe_id']);
$post_images = (new PostImage($pdo))->getForPost($post_id);

$author_label = $is_cafe_post ? (string) $post['cafe_name'] : (string) $post['author_name'];
$page_title = $author_label . ' on Higoffe';
$og_title = $author_label . ' on Higoffe';
$og_description = !empty($post['caption']) ? mb_substr((string) $post['caption'], 0, 160) : 'View this coffee moment on Higoffe.';
$first_img = !empty($post_images) ? (string) $post_images[0]['image_url'] : (string) ($post['image_url'] ?? '');
$og_image = $first_img !== '' ? Uploads::mediaUrl($first_img) : '';
$back_url = $is_guest ? '/cafes/discover.php' : '/feed/index.php';
$full_width = $is_guest;
require_once __DIR__ . '/../includes/header.php';
?>

<div class="px-4 py-4 lg:mx-auto lg:max-w-2xl lg:px-0">
    <article class="bg-white px-4 py-3 lg:rounded-2xl lg:border lg:border-stone-100 lg:p-5">
        <div class="flex items-center gap-2.5">
            <?php if ($is_cafe_post): ?>
                <a href="/cafes/view.php?id=<?= (string) $post['cafe_id'] ?>" class="flex min-w-0 items-center gap-2.5">
                    <?php render_avatar($post['logo_url'] ?? null, $post['cafe_name']); ?>
                    <div class="min-w-0">
                        <p class="flex items-center gap-1 truncate text-[13px] font-bold text-stone-900">
                            <?= htmlspecialchars($post['cafe_name'], ENT_QUOTES, 'UTF-8') ?>
                            <?php icon('check-badge-solid', 'w-3.5 h-3.5 text-accent'); ?>
                        </p>
                        <p class="text-[11px] text-stone-400">Café · <?= htmlspecialchars(time_ago($post['created_at']), ENT_QUOTES, 'UTF-8') ?></p>
                    </div>
                </a>
            <?php else: ?>
                <a href="/profile/view.php?id=<?= (string) $post['author_user_id'] ?>" class="flex min-w-0 items-center gap-2.5">
                    <?php render_avatar($post['author_avatar_url'] ?? null, $post['author_name']); ?>
                    <div class="min-w-0">
                        <p class="truncate text-[13px] font-bold text-stone-900"><?= htmlspecialchars($post['author_name'], ENT_QUOTES, 'UTF-8') ?></p>
                        <p class="flex flex-wrap items-center gap-x-1 text-[11px] text-stone-400">
                            <?php if (!empty($post['tagged_cafe_name'])): ?>
                                <?php icon('map-pin-solid', 'w-3 h-3 text-accent'); ?>
                                is at <span class="font-bold text-stone-600"><?= htmlspecialchars($post['tagged_cafe_name'], ENT_QUOTES, 'UTF-8') ?></span> ·
                            <?php endif; ?>
                            <?= htmlspecialchars(time_ago($post['created_at']), ENT_QUOTES, 'UTF-8') ?>
                        </p>
                    </div>
                </a>
            <?php endif; ?>
        </div>

        <?php if (!empty($post['caption'])): ?>
            <p class="mt-2 whitespace-pre-wrap text-sm text-stone-800"><?= htmlspecialchars($post['caption'], ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>
        <?php render_post_media($post, $post_images); ?>
        <?php render_product_chip($post); ?>

        <div class="mt-2.5 flex items-center gap-5 border-t border-stone-100 pt-2">
            <span class="flex items-center gap-1.5 text-[13px] font-semibold <?= $post['liked_by_viewer'] ? 'text-accent' : 'text-stone-500' ?>">
                <?php icon($post['liked_by_viewer'] ? 'heart-solid' : 'heart', 'w-[18px] h-[18px]'); ?>
                <?= (int) $post['like_count'] ?>
            </span>
            <span class="flex items-center gap-1.5 text-[13px] font-semibold text-stone-500">
                <?php icon('chat-bubble', 'w-[18px] h-[18px]'); ?>
                <?= (int) $post['comment_count'] ?>
            </span>
            <button type="button" id="copy-link-btn" class="ml-auto flex items-center gap-1.5 text-[13px] font-semibold text-stone-500 hover:text-accent">
                <?php icon('link', 'w-4 h-4'); ?> Copy link
            </button>
        </div>

        <!-- Comments -->
        <div class="mt-3 space-y-1.5 border-t border-stone-100 pt-3">
            <?php foreach ($comments as $comment): ?>
                <div class="flex items-start gap-2">
                    <?php render_avatar($comment['commenter_avatar_url'] ?? null, $comment['commenter_name'], 'w-6 h-6'); ?>
                    <p class="text-[13px] text-stone-700">
                        <span class="font-bold"><?= htmlspecialchars($comment['commenter_name'], ENT_QUOTES, 'UTF-8') ?></span>
                        <?= htmlspecialchars($comment['comment_text'], ENT_QUOTES, 'UTF-8') ?>
                        <span class="text-[10px] text-stone-400"> · <?= htmlspecialchars(time_ago($comment['created_at']), ENT_QUOTES, 'UTF-8') ?></span>
                    </p>
                </div>
            <?php endforeach; ?>
            <?php if (empty($comments)): ?>
                <p class="text-[13px] text-stone-400">No comments yet — be the first.</p>
            <?php endif; ?>
        </div>
        <?php if ($is_guest): ?>
            <div class="mt-3 flex items-center justify-between rounded-xl border border-line bg-surface2 px-3.5 py-2.5 text-xs">
                <span class="text-muted">Sign in to like or leave a comment.</span>
                <a href="/auth/login.php" class="rounded-full bg-accent px-3.5 py-1.5 font-bold text-white hover:opacity-95">Log in</a>
            </div>
        <?php else: ?>
        <form class="comment-form mt-2 flex gap-2" data-post-id="<?= (string) $post['post_id'] ?>">
            <input type="text" placeholder="Add a comment... (tip: @name to mention)" maxlength="500" class="comment-input flex-1 rounded-full border border-stone-200 bg-cream px-3 py-1.5 text-[13px] focus:border-coffee focus:outline-none">
            <button type="submit" aria-label="Send comment" class="text-accent"><?php icon('paper-airplane', 'w-5 h-5'); ?></button>
        </form>
        <?php endif; ?>
    </article>
</div>

<script>
document.getElementById('copy-link-btn').addEventListener('click', function () {
    navigator.clipboard.writeText(window.location.origin + '/feed/post.php?id=<?= (string) $post['post_id'] ?>').then(function () {
        window.higoffeToast('Link copied!');
    }, function () {
        window.higoffeToast('Could not copy the link.', 'error');
    });
});

document.querySelector('.comment-form').addEventListener('submit', async function (e) {
    e.preventDefault();
    const form = e.target;
    const input = form.querySelector('.comment-input');
    const text = input.value.trim();
    if (!text) return;
    const res = await fetch('/feed/comment.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'post_id=' + encodeURIComponent(form.dataset.postId) + '&comment_text=' + encodeURIComponent(text)
    });
    const data = await res.json();
    if (data.success) {
        window.location.reload();
    }
});
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
