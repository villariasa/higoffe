<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../config/Uploads.php';
require_once __DIR__ . '/../models/Cafe.php';
require_once __DIR__ . '/../models/Post.php';
require_once __DIR__ . '/../models/Product.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/image_upload_multi_field.php';
require_once __DIR__ . '/../includes/components.php';

$pdo = (new Database())->connect();
$cafeModel = new Cafe($pdo);
$own_cafe = null;
if ($_SESSION['role'] === 'seller') {
    $own_cafe = $cafeModel->getByOwner((string) $_SESSION['user_id']);
}
$all_cafes = $cafeModel->getAll();

$productModel = new Product($pdo);
$tag_product = null;
$tag_product_id = (int) ($_GET['product_id'] ?? $_POST['product_id'] ?? 0);
if ($tag_product_id > 0) {
    $tag_product = $productModel->getById($tag_product_id);
    if (!$tag_product) {
        $tag_product_id = 0;
    }
}

$is_ajax = (strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest')
    || str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');

$error = '';
$post_as_cafe = $own_cafe !== null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $caption = (string) trim($_POST['caption'] ?? '');
    $post_type = ($_POST['post_type'] ?? 'moment') === 'sip' ? 'sip' : 'moment';
    $brew_tag = trim((string) ($_POST['brew_tag'] ?? ''));
    if (mb_strlen($brew_tag) > 40) {
        $brew_tag = mb_substr($brew_tag, 0, 40);
    }

    $image_urls_raw = json_decode((string) ($_POST['image_urls'] ?? '[]'), true);
    $image_urls = [];
    if (is_array($image_urls_raw)) {
        foreach (array_slice($image_urls_raw, 0, 10) as $url) {
            $url = (string) $url;
            if ($url !== '' && Uploads::isAllowedMediaUrl($url)) {
                $image_urls[] = $url;
            }
        }
    }

    $video_url = trim((string) ($_POST['video_url'] ?? ''));
    $video_duration = (int) ($_POST['video_duration'] ?? 0);
    if ($video_url !== '' && !Uploads::isAllowedMediaUrl($video_url)) {
        $video_url = '';
    }
    if ($post_type === 'sip') {
        $image_urls = [];
        $video_duration = max(1, min(15, $video_duration > 0 ? $video_duration : 15));
    } else {
        $video_url = '';
        $video_duration = 0;
    }

    $post_as_cafe = $own_cafe !== null && isset($_POST['post_as_cafe']);
    $visibility = ($_POST['visibility'] ?? 'public') === 'cafe_only' ? 'cafe_only' : 'public';

    $tagged_cafe_id = (int) ($_POST['tagged_cafe_id'] ?? 0);
    if ($tagged_cafe_id > 0 && !$cafeModel->getById($tagged_cafe_id)) {
        $tagged_cafe_id = 0;
    }
    if ($tagged_cafe_id === 0 && $tag_product) {
        $tagged_cafe_id = (string) $tag_product['cafe_id'];
    }

    if ($post_type === 'sip' && $video_url === '') {
        $error = 'Please upload a 15-second video for your Sip.';
    } elseif ($post_type === 'moment' && $caption === '' && empty($image_urls)) {
        $error = 'Write something or add a photo.';
    } elseif ($visibility === 'cafe_only' && $tagged_cafe_id === 0 && !$post_as_cafe) {
        $error = 'A café-only post needs a café — tag one, or post as your café.';
    } else {
        $postModel = new Post($pdo);
        $new_post_id = $postModel->create(
            (string) $_SESSION['user_id'],
            $post_as_cafe ? (string) $own_cafe['cafe_id'] : null,
            $caption,
            $image_urls,
            $tag_product_id > 0 ? $tag_product_id : null,
            $tagged_cafe_id > 0 ? $tagged_cafe_id : null,
            $visibility,
            $post_type,
            $video_url !== '' ? $video_url : null,
            $video_duration > 0 ? $video_duration : null,
            $brew_tag !== '' ? $brew_tag : null
        );
        if ($is_ajax) {
            header('Content-Type: application/json');
            echo json_encode(['ok' => true, 'post_id' => $new_post_id, 'post_type' => $post_type]);
            exit;
        }
        header("Location: /feed/index.php" . ($post_type === 'sip' ? '?tab=sips' : ''));
        exit;
    }

    if ($is_ajax && $error !== '') {
        http_response_code(400);
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'error' => $error]);
        exit;
    }
}

$upload_auth     = Uploads::issueToken((string) $_SESSION['user_id'], 'post');
$sip_upload_auth = Uploads::issueToken((string) $_SESSION['user_id'], 'sip');

$page_title = 'Share a Moment';
$back_url = '/feed/index.php';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="px-4 py-4 lg:mx-auto lg:max-w-xl lg:px-0">
    <?php if ($error !== ''): ?>
        <script>document.addEventListener('DOMContentLoaded', function () { window.higoffeToast(<?= json_encode($error, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>, 'error'); });</script>
    <?php endif; ?>

    <?php $composer_is_modal = false; include __DIR__ . '/_composer_form.php'; ?>
</div>

<script src="/includes/image_upload_multi.js" defer></script>
<script src="/includes/video_upload.js" defer></script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
