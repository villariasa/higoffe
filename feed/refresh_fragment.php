<?php
// Partial AJAX endpoint: returns post cards for #feed-posts-container
// supporting tab=foryou|following|nearby, lat/lng, and exclude=...
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/Post.php';
require_once __DIR__ . '/../models/PostImage.php';
require_once __DIR__ . '/../models/PostComment.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/components.php';

header('Cache-Control: no-store');

$tab = (string) ($_GET['tab'] ?? 'foryou');
if (!in_array($tab, ['foryou', 'following', 'nearby', 'sips'], true)) {
    $tab = 'foryou';
}

$lat = isset($_GET['lat']) && is_numeric($_GET['lat']) ? (float) $_GET['lat'] : null;
$lng = isset($_GET['lng']) && is_numeric($_GET['lng']) ? (float) $_GET['lng'] : null;

$exclude_raw = (string) ($_GET['exclude'] ?? '');
$exclude_ids = array_filter(array_map('intval', explode(',', $exclude_raw)), fn($id) => $id > 0);

$pdo = (new Database())->connect();
$postModel = new Post($pdo);
$viewer_id = (string) $_SESSION['user_id'];

if ($tab === 'following') {
    $posts = $postModel->getFollowingFeed($viewer_id, 20, $exclude_ids);
} elseif ($tab === 'nearby' && $lat !== null && $lng !== null) {
    $posts = $postModel->getNearbyFeed($viewer_id, $lat, $lng, 20, $exclude_ids);
} elseif ($tab === 'sips') {
    $posts = $postModel->getSipsFeed($viewer_id, 20, $exclude_ids);
} else {
    $posts = $postModel->getDiscoveryFeed($viewer_id, 20, $exclude_ids);
}

$post_ids = array_column($posts, 'post_id');
$comments_by_post = (new PostComment($pdo))->getForPosts($post_ids);
$images_by_post   = (new PostImage($pdo))->getForPosts($post_ids);

if (empty($posts)) {
    if ($tab === 'following') {
        render_empty_state('user-circle', 'No posts from people you follow yet', 'Follow cafés or friends from Suggested or Explore to see their updates here.');
    } elseif ($tab === 'nearby' && ($lat === null || $lng === null)) {
        render_empty_state('map-pin', 'Location needed for Nearby', 'Tap "Location" at the top to see posts from cafés near you.');
    } elseif ($tab === 'nearby') {
        render_empty_state('map-pin', 'No nearby café posts yet', 'No cafés with pinned locations have posted yet.');
    } elseif ($tab === 'sips') {
        render_empty_state('photo', 'No Sips yet', 'Share a 15-second coffee-break clip from the composer!');
    } else {
        render_empty_state('storefront', 'No posts yet', 'Follow cafés and people from Explore, or share your first café moment.');
    }
    exit;
}

foreach ($posts as $post) {
    include __DIR__ . '/_post_card.php';
}
