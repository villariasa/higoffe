<?php
// Partial AJAX endpoint: returns a fresh, non-repeating batch of post cards
// for #feed-posts-container without reloading the whole page.
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/Post.php';
require_once __DIR__ . '/../models/PostImage.php';
require_once __DIR__ . '/../models/PostComment.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/components.php';

header('Cache-Control: no-store');

$exclude_raw = (string) ($_GET['exclude'] ?? '');
$exclude_ids = array_filter(array_map('intval', explode(',', $exclude_raw)), fn($id) => $id > 0);

$pdo = (new Database())->connect();
$posts = (new Post($pdo))->getDiscoveryFeed((int) $_SESSION['user_id'], 25, $exclude_ids);
$post_ids = array_column($posts, 'post_id');
$comments_by_post = (new PostComment($pdo))->getForPosts($post_ids);
$images_by_post   = (new PostImage($pdo))->getForPosts($post_ids);

if (empty($posts)) {
    render_empty_state('storefront', 'No posts yet', 'Follow cafés and people from Explore, or share your first café moment.');
    exit;
}

foreach ($posts as $post) {
    include __DIR__ . '/_post_card.php';
}
