<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/UserFollow.php';
require_once __DIR__ . '/../models/Post.php';
require_once __DIR__ . '/../models/PostImage.php';
require_once __DIR__ . '/../models/CafePassport.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/components.php';

$profile_user_id = trim((string) ($_GET['id'] ?? $_SESSION['user_id']));
$viewer_id = (string) $_SESSION['user_id'];

$pdo = (new Database())->connect();
$userModel = new User($pdo);
$profile_user = $userModel->getById($profile_user_id);

if (!$profile_user) {
    header("Location: /index.php");
    exit;
}

$userFollowModel = new UserFollow($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_follow' && $profile_user_id !== $viewer_id) {
    $userFollowModel->toggle($viewer_id, $profile_user_id);
    header("Location: /profile/view.php?id={$profile_user_id}");
    exit;
}

$is_own = $profile_user_id === $viewer_id;
$is_following = !$is_own && $userFollowModel->isFollowing($viewer_id, $profile_user_id);
$is_friends   = !$is_own && $userFollowModel->isMutual($viewer_id, $profile_user_id);
$follower_count = $userFollowModel->countFollowers($profile_user_id);
$following_count = $userFollowModel->countFollowing($profile_user_id);

$postModel = new Post($pdo);
$posts = $postModel->getFeed($viewer_id, null, $profile_user_id);
$images_by_post = (new PostImage($pdo))->getForPosts(array_column($posts, 'post_id'));

$passportModel = new CafePassport($pdo);
$passport_stamps = $passportModel->getPassportForUser($profile_user_id);
$bucket_list     = $is_own ? $passportModel->getBookmarks($profile_user_id) : [];

$saved_posts = [];
if ($is_own) {
    $spStmt = $pdo->prepare("
        SELECT p.*, c.cafe_name, u.full_name AS author_name
        FROM post_saves ps
        JOIN posts p ON p.post_id = ps.post_id AND NOT p.is_deleted
        LEFT JOIN cafes c ON c.cafe_id = p.cafe_id
        JOIN users u ON u.user_id = p.author_user_id
        WHERE ps.user_id = :u
        ORDER BY ps.created_at DESC
        LIMIT 30
    ");
    $spStmt->execute(['u' => $profile_user_id]);
    $saved_posts = $spStmt->fetchAll();
}

$ptab = (string) ($_GET['tab'] ?? 'posts');
if (!in_array($ptab, ['posts', 'passport', 'bucket', 'saved'], true)) {
    $ptab = 'posts';
}

if (!$is_own) {
    $page_title = $profile_user['full_name'];
    $back_url = '/feed/index.php';
}
require_once __DIR__ . '/../includes/header.php';
?>

<!-- Profile header -->
<div class="bg-white px-4 pb-4 pt-5 lg:mx-auto lg:mt-4 lg:max-w-xl lg:rounded-2xl lg:border lg:border-stone-100">
    <div class="flex items-center gap-4">
        <?php render_avatar($profile_user['avatar_url'] ?? null, $profile_user['full_name'], 'w-16 h-16'); ?>
        <div class="min-w-0 flex-1">
            <h1 class="flex items-center gap-2 truncate text-base font-black text-stone-900">
                <span class="truncate"><?= htmlspecialchars($profile_user['full_name'], ENT_QUOTES, 'UTF-8') ?></span>
                <?php if ($is_friends): ?>
                    <span class="shrink-0 rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-bold text-accent">Friends</span>
                <?php endif; ?>
            </h1>
            <div class="mt-1 flex gap-4 text-[13px]">
                <span><b><?= count($posts) ?></b> <span class="text-stone-500">posts</span></span>
                <span><b><?= $follower_count ?></b> <span class="text-stone-500">followers</span></span>
                <span><b><?= $following_count ?></b> <span class="text-stone-500">following</span></span>
            </div>
        </div>
    </div>

    <?php if (!empty($profile_user['bio'])): ?>
        <p class="mt-2.5 text-[13px] leading-snug text-stone-600"><?= nl2br(htmlspecialchars($profile_user['bio'], ENT_QUOTES, 'UTF-8')) ?></p>
    <?php endif; ?>

    <div class="mt-3 <?= $is_own ? 'flex gap-2' : '' ?>">
        <?php if ($is_own): ?>
            <a href="/profile/edit.php" class="flex-1 rounded-xl border border-stone-300 py-2 text-center text-sm font-bold text-stone-700 active:bg-stone-50">Edit profile</a>
            <a href="/auth/logout.php" data-confirm="Log out of Higoffe?" class="flex shrink-0 items-center justify-center gap-1.5 rounded-xl border border-stone-300 px-4 py-2 text-sm font-bold text-stone-500 active:bg-stone-50">
                <?php icon('logout', 'w-4 h-4'); ?> Log out
            </a>
        <?php else: ?>
            <div class="flex gap-2">
                <form method="post" class="flex-1">
                    <input type="hidden" name="action" value="toggle_follow">
                    <button type="submit" class="w-full rounded-xl py-2 text-sm font-bold <?= $is_following ? 'border border-stone-300 text-stone-600' : 'bg-coffee text-white' ?>">
                        <?= $is_friends ? 'Friends ✓' : ($is_following ? 'Following' : 'Follow') ?>
                    </button>
                </form>
                <form method="post" action="/chat/start_peer.php" class="flex-1">
                    <input type="hidden" name="target_user_id" value="<?= (string) $profile_user_id ?>">
                    <button type="submit" class="w-full rounded-xl bg-accent py-2 text-sm font-bold text-white hover:opacity-95">
                        Message
                    </button>
                </form>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Profile Tabs -->
<div class="mt-3 flex gap-1.5 overflow-x-auto px-4 lg:mx-auto lg:max-w-xl lg:px-0">
    <a href="/profile/view.php?id=<?= urlencode($profile_user_id) ?>&tab=posts"
       class="shrink-0 rounded-full px-3.5 py-1.5 text-xs font-bold <?= $ptab === 'posts' ? 'bg-accent text-white' : 'border border-line bg-surface text-muted' ?>">
        Posts (<?= count($posts) ?>)
    </a>
    <a href="/profile/view.php?id=<?= urlencode($profile_user_id) ?>&tab=passport"
       class="shrink-0 rounded-full px-3.5 py-1.5 text-xs font-bold <?= $ptab === 'passport' ? 'bg-accent text-white' : 'border border-line bg-surface text-muted' ?>">
        Coffee Passport (<?= count($passport_stamps) ?>)
    </a>
    <?php if ($is_own): ?>
        <a href="/profile/view.php?id=<?= urlencode($profile_user_id) ?>&tab=bucket"
           class="shrink-0 rounded-full px-3.5 py-1.5 text-xs font-bold <?= $ptab === 'bucket' ? 'bg-accent text-white' : 'border border-line bg-surface text-muted' ?>">
            Want to Try (<?= count($bucket_list) ?>)
        </a>
        <a href="/profile/view.php?id=<?= urlencode($profile_user_id) ?>&tab=saved"
           class="shrink-0 rounded-full px-3.5 py-1.5 text-xs font-bold <?= $ptab === 'saved' ? 'bg-accent text-white' : 'border border-line bg-surface text-muted' ?>">
            Saved Posts (<?= count($saved_posts) ?>)
        </a>
    <?php endif; ?>
</div>

<?php if ($ptab === 'passport'): ?>
    <section class="mt-3 px-4 lg:mx-auto lg:max-w-xl lg:px-0">
        <?php if (empty($passport_stamps)): ?>
            <?php render_empty_state('storefront', 'No café stamps yet', 'Complete an order at any café to earn your first Coffee Passport badge.'); ?>
        <?php else: ?>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <?php foreach ($passport_stamps as $st): ?>
                    <?php
                    $g = max(2, (int) ($st['stamp_goal'] ?? 5));
                    $cur = (int) ($st['stamps_count'] ?? 0);
                    ?>
                    <a href="/cafes/view.php?id=<?= (string) $st['cafe_id'] ?>" class="block rounded-2xl border border-line bg-surface p-4 transition hover:border-accent">
                        <div class="flex items-center gap-3">
                            <?php render_avatar($st['logo_url'] ?? null, $st['cafe_name'], 'w-11 h-11'); ?>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-bold text-ink"><?= htmlspecialchars($st['cafe_name'], ENT_QUOTES, 'UTF-8') ?></p>
                                <p class="text-[11px] font-semibold text-accent"><?= (int) $st['visits_count'] ?> visit<?= (int) $st['visits_count'] === 1 ? '' : 's' ?> &middot; <?= $cur ?>/<?= $g ?> stamps</p>
                            </div>
                        </div>
                        <?php if ((int) $st['rewards_earned'] > 0): ?>
                            <span class="mt-2 inline-block rounded-full bg-accent/15 px-2.5 py-0.5 text-[10px] font-bold text-accent">
                                <?= (int) $st['rewards_earned'] ?> reward<?= (int) $st['rewards_earned'] === 1 ? '' : 's' ?> unlocked: <?= htmlspecialchars($st['stamp_reward'] ?? 'Free Drink', ENT_QUOTES, 'UTF-8') ?>
                            </span>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
<?php elseif ($ptab === 'bucket' && $is_own): ?>
    <section class="mt-3 px-4 lg:mx-auto lg:max-w-xl lg:px-0">
        <?php if (empty($bucket_list)): ?>
            <?php render_empty_state('bookmark', 'Bucket list is empty', 'Tap "Want to Try" on any café storefront to save spots for later.'); ?>
        <?php else: ?>
            <div class="space-y-2.5">
                <?php foreach ($bucket_list as $bc): ?>
                    <a href="/cafes/view.php?id=<?= (string) $bc['cafe_id'] ?>" class="flex items-center gap-3 rounded-2xl border border-line bg-surface p-3 transition hover:border-accent">
                        <?php render_avatar($bc['logo_url'] ?? null, $bc['cafe_name'], 'w-11 h-11'); ?>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-bold text-ink"><?= htmlspecialchars($bc['cafe_name'], ENT_QUOTES, 'UTF-8') ?></p>
                            <p class="truncate text-xs text-muted"><?= htmlspecialchars($bc['address'] ?? '', ENT_QUOTES, 'UTF-8') ?></p>
                        </div>
                        <span class="shrink-0 text-xs font-bold text-accent">Visit &rarr;</span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
<?php elseif ($ptab === 'saved' && $is_own): ?>
    <section class="mt-3 px-4 lg:mx-auto lg:max-w-xl lg:px-0">
        <?php if (empty($saved_posts)): ?>
            <?php render_empty_state('bookmark', 'No saved posts yet', 'Bookmark posts on the feed to revisit them here.'); ?>
        <?php else: ?>
            <div class="space-y-2.5">
                <?php foreach ($saved_posts as $sp): ?>
                    <a href="/feed/post.php?id=<?= (string) $sp['post_id'] ?>" class="block rounded-2xl border border-line bg-surface p-4 transition hover:border-accent">
                        <p class="text-xs font-bold text-ink"><?= htmlspecialchars(!empty($sp['cafe_name']) ? $sp['cafe_name'] : $sp['author_name'], ENT_QUOTES, 'UTF-8') ?></p>
                        <p class="mt-1 line-clamp-2 text-sm text-muted"><?= htmlspecialchars($sp['caption'] ?? '', ENT_QUOTES, 'UTF-8') ?></p>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
<?php else: ?>
<!-- Posts -->
<section class="mt-3 lg:mx-auto lg:max-w-xl">
    <?php if (empty($posts)): ?>
        <?php render_empty_state('photo', 'No posts yet', $is_own ? 'Share your first café moment from the Post tab.' : ''); ?>
    <?php else: ?>
        <div class="space-y-2.5">
            <?php foreach ($posts as $post): ?>
                <article class="bg-white px-4 py-3 lg:rounded-2xl lg:border lg:border-stone-100">
                    <?php if (!empty($post['caption'])): ?>
                        <p class="whitespace-pre-wrap text-sm text-stone-800"><?= htmlspecialchars($post['caption'], ENT_QUOTES, 'UTF-8') ?></p>
                    <?php endif; ?>
                    <?php render_post_media($post, $images_by_post[$post['post_id']] ?? []); ?>
                    <p class="mt-2 flex items-center gap-3 text-[11px] text-stone-400">
                        <span class="flex items-center gap-1"><?php icon('heart', 'w-3.5 h-3.5'); ?><?= (int) $post['like_count'] ?></span>
                        <span class="flex items-center gap-1"><?php icon('chat-bubble', 'w-3.5 h-3.5'); ?><?= (int) $post['comment_count'] ?></span>
                        <?php if ($is_own): ?>
                            <form method="post" action="/feed/delete_post.php" data-confirm="Delete this post?" class="ml-auto">
                                <input type="hidden" name="post_id" value="<?= (string) $post['post_id'] ?>">
                                <input type="hidden" name="return_to" value="/profile/view.php">
                                <button type="submit" aria-label="Delete post" class="flex items-center gap-1 text-stone-300 hover:text-red-500">
                                    <?php icon('trash', 'w-3.5 h-3.5'); ?> Delete
                                </button>
                            </form>
                        <?php endif; ?>
                    </p>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
