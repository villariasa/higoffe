<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../config/IdGenerator.php';
require_once __DIR__ . '/../models/Conversation.php';
require_once __DIR__ . '/../models/Cafe.php';
require_once __DIR__ . '/../models/Product.php';
require_once __DIR__ . '/../models/ProductSize.php';
require_once __DIR__ . '/../models/ProductAddon.php';
require_once __DIR__ . '/../models/Order.php';
require_once __DIR__ . '/../models/OrderItem.php';
require_once __DIR__ . '/../models/Message.php';
require_once __DIR__ . '/../models/Notification.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/icons.php';
require_role('customer');

// ── CSRF ──────────────────────────────────────────────────────────────────
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf_token'];

// ── Conversation auth ─────────────────────────────────────────────────────
$conversation_id = trim((string) ($_GET['conversation_id'] ?? $_POST['conversation_id'] ?? ''));

$pdo = (new Database())->connect();
$conversationModel = new Conversation($pdo);
$conversation = $conversationModel->getById($conversation_id);

$cafeModel = new Cafe($pdo);
$cafe = $conversation ? $cafeModel->getById((string) $conversation['cafe_id']) : null;

if (!$conversation || !$cafe
    || (string) $conversation['customer_user_id'] !== (string) $_SESSION['user_id']) {
    header('Location: /chat/inbox.php');
    exit;
}

$user_id = (string) $_SESSION['user_id'];
$cafe_id = (string) $cafe['cafe_id'];

// ── DB draft helpers ──────────────────────────────────────────────────────
function getDraft(PDO $pdo, string $conv_id, string $uid): array {
    $st = $pdo->prepare('SELECT items FROM order_drafts WHERE conversation_id = :c AND customer_user_id = :u');
    $st->execute([':c' => $conv_id, ':u' => $uid]);
    $row = $st->fetch();
    return $row ? (json_decode($row['items'], true) ?: []) : [];
}

function saveDraft(PDO $pdo, string $conv_id, string $uid, array $items): void {
    $draft_id = IdGenerator::transactional($pdo, 'order_drafts', 'draft_id', 'DRF');
    $st = $pdo->prepare(
        'INSERT INTO order_drafts (draft_id, conversation_id, customer_user_id, items, updated_at)
         VALUES (:d, :c, :u, :i, NOW())
         ON CONFLICT (conversation_id, customer_user_id)
         DO UPDATE SET items = EXCLUDED.items, updated_at = NOW()'
    );
    $st->execute([':d' => $draft_id, ':c' => $conv_id, ':u' => $uid, ':i' => json_encode(array_values($items))]);
}

function clearDraft(PDO $pdo, string $conv_id, string $uid): void {
    $st = $pdo->prepare('DELETE FROM order_drafts WHERE conversation_id = :c AND customer_user_id = :u');
    $st->execute([':c' => $conv_id, ':u' => $uid]);
}

function categorizeProduct(string $name, string $desc): string {
    $text = strtolower($name . ' ' . $desc);
    if (preg_match('/\b(croissant|brioche|cheesecake|brownie|tiramisu|cookie|muffin|loaf|cake|tart|macaron|danish|waffle|eclair|ensaymada|pandesal|churros|pancake|crepe|donut|pain au chocolat|pudding)\b/', $text)) {
        return 'Pastries & Sweets';
    }
    if (preg_match('/\b(panini|sandwich|sando|bagel|toast|quiche|takoyaki|musubi|pasta|nachos|fries|bun)\b/', $text)) {
        return 'Savory';
    }
    if (preg_match('/\b(matcha|chai|tea|boba|macha|hibiscus|wintermelon|taro|hokkaido)\b/', $text)) {
        return 'Matcha & Tea';
    }
    if (preg_match('/\b(shake|smoothie|frappe|cooler|lemonade|spritz|chocolate)\b/', $text) && !preg_match('/\b(espresso|mocha|coffee)\b/', $text)) {
        return 'Shakes & Coolers';
    }
    return 'Coffee';
}

function buildValidatedCartLine(
    Product $productModel,
    ProductSize $sizeModel,
    ProductAddon $addonModel,
    string $cafe_id,
    string $product_id,
    ?string $size_id,
    array $addon_ids,
    int $quantity
): array {
    if ($quantity < 1 || $quantity > 99) {
        return ['ok' => false, 'error' => 'Quantity must be between 1 and 99.'];
    }

    $product = $productModel->getById($product_id);
    if (!$product || (string) $product['cafe_id'] !== $cafe_id || !$product['is_available']) {
        return ['ok' => false, 'error' => 'This product is currently unavailable.'];
    }

    $unit_price = (float) $product['base_price'];
    $available_sizes = $sizeModel->getByProduct($product_id);
    $size_label = null;

    if (!empty($available_sizes)) {
        if ($size_id === null || $size_id === '') {
            $size_id = (string) $available_sizes[0]['size_id'];
        }
        $matched_size = null;
        foreach ($available_sizes as $s) {
            if ((string) $s['size_id'] === $size_id) {
                $matched_size = $s;
                break;
            }
        }
        if (!$matched_size) {
            return ['ok' => false, 'error' => 'Please select a valid size for ' . $product['product_name'] . '.'];
        }
        $unit_price += (float) $matched_size['price_addon'];
        $size_label = (string) $matched_size['size_label'];
    } else {
        $size_id = null;
    }

    $clean_addon_ids = array_values(array_unique(array_filter(array_map('trim', array_map('strval', $addon_ids)), fn($id) => $id !== '')));
    sort($clean_addon_ids);

    $addon_lines = [];
    foreach ($clean_addon_ids as $aid) {
        $addon = $addonModel->getById($aid);
        if (!$addon || (string) $addon['product_id'] !== $product_id) {
            return ['ok' => false, 'error' => 'Invalid add-on selected for ' . $product['product_name'] . '.'];
        }
        $unit_price += (float) $addon['addon_price'];
        $addon_lines[] = [
            'addon_id'    => $aid,
            'addon_label' => (string) $addon['addon_label'],
            'addon_price' => (float) $addon['addon_price'],
        ];
    }

    $line_key = $product_id . ':' . ($size_id ?? '') . ':' . implode(',', $clean_addon_ids);

    return [
        'ok'   => true,
        'item' => [
            'line_key'     => $line_key,
            'product_id'   => $product_id,
            'product_name' => (string) $product['product_name'],
            'image_url'    => (string) ($product['image_url'] ?? ''),
            'size_id'      => $size_id,
            'size_label'   => $size_label,
            'addons'       => $addon_lines,
            'quantity'     => $quantity,
            'unit_price'   => round($unit_price, 2),
            'line_total'   => round($unit_price * $quantity, 2),
        ],
    ];
}

function lineKeyForItem(array $item): string {
    if (!empty($item['line_key'])) {
        return (string) $item['line_key'];
    }
    $aids = array_map(fn($a) => (string) ($a['addon_id'] ?? ''), $item['addons'] ?? []);
    sort($aids);
    return (string) $item['product_id'] . ':' . (string) ($item['size_id'] ?? '') . ':' . implode(',', $aids);
}

function mergeCartLine(array $cart, array $new_item, ?int $edit_index = null): array {
    $new_key = lineKeyForItem($new_item);
    if ($edit_index !== null && isset($cart[$edit_index])) {
        $cart[$edit_index] = $new_item;
        // Merge if another line now has the exact same configuration
        foreach ($cart as $i => $existing) {
            if ($i !== $edit_index && lineKeyForItem($existing) === $new_key) {
                $qty = min(99, (int) $existing['quantity'] + (int) $new_item['quantity']);
                $cart[$i]['quantity'] = $qty;
                $cart[$i]['line_total'] = round((float) $cart[$i]['unit_price'] * $qty, 2);
                unset($cart[$edit_index]);
                return array_values($cart);
            }
        }
        return array_values($cart);
    }

    foreach ($cart as $i => $existing) {
        if (lineKeyForItem($existing) === $new_key) {
            $qty = min(99, (int) $existing['quantity'] + (int) $new_item['quantity']);
            $cart[$i]['quantity'] = $qty;
            $cart[$i]['unit_price'] = $new_item['unit_price'];
            $cart[$i]['line_total'] = round((float) $new_item['unit_price'] * $qty, 2);
            return array_values($cart);
        }
    }

    $cart[] = $new_item;
    return array_values($cart);
}

function cartSummary(array $cart): array {
    $subtotal = 0.0;
    $total_qty = 0;
    foreach ($cart as $item) {
        $subtotal += (float) ($item['line_total'] ?? 0);
        $total_qty += (int) ($item['quantity'] ?? 0);
    }
    return [
        'cart'      => array_values($cart),
        'subtotal'  => round($subtotal, 2),
        'total_qty' => $total_qty,
    ];
}

function jsonResponse(array $payload, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($payload);
    exit;
}

$productModel = new Product($pdo);
$sizeModel    = new ProductSize($pdo);
$addonModel   = new ProductAddon($pdo);

$error = '';
$is_ajax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string) ($_POST['csrf_token'] ?? ''))) {
        if ($is_ajax) {
            jsonResponse(['ok' => false, 'error' => 'Invalid request. Please refresh the page.'], 403);
        }
        $error = 'Invalid request. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'add_item' || $action === 'update_item') {
            $product_id = trim((string) ($_POST['product_id'] ?? ''));
            $size_id    = isset($_POST['size_id']) && $_POST['size_id'] !== '' ? (string) $_POST['size_id'] : null;
            $addon_ids  = is_array($_POST['addon_ids'] ?? null) ? $_POST['addon_ids'] : [];
            $quantity   = (int) ($_POST['quantity'] ?? 1);
            $edit_index = $action === 'update_item' ? (int) ($_POST['index'] ?? -1) : null;

            $result = buildValidatedCartLine($productModel, $sizeModel, $addonModel, $cafe_id, $product_id, $size_id, $addon_ids, $quantity);
            if (!$result['ok']) {
                if ($is_ajax) {
                    jsonResponse(['ok' => false, 'error' => $result['error']], 400);
                }
                $error = $result['error'];
            } else {
                $cart = getDraft($pdo, $conversation_id, $user_id);
                if ($action === 'update_item' && !isset($cart[$edit_index])) {
                    jsonResponse(['ok' => false, 'error' => 'Cart item no longer exists.'], 404);
                }
                $cart = mergeCartLine($cart, $result['item'], $edit_index);
                saveDraft($pdo, $conversation_id, $user_id, $cart);
                if ($is_ajax) {
                    jsonResponse(array_merge(['ok' => true, 'item' => $result['item']], cartSummary($cart)));
                }
            }

        } elseif ($action === 'update_qty') {
            $index    = (int) ($_POST['index'] ?? -1);
            $quantity = (int) ($_POST['quantity'] ?? 0);
            $cart     = getDraft($pdo, $conversation_id, $user_id);

            if (!isset($cart[$index])) {
                jsonResponse(['ok' => false, 'error' => 'Item not found in cart.'], 404);
            }
            if ($quantity <= 0) {
                unset($cart[$index]);
                $cart = array_values($cart);
            } else {
                $quantity = min(99, $quantity);
                $cart[$index]['quantity']   = $quantity;
                $cart[$index]['line_total'] = round((float) $cart[$index]['unit_price'] * $quantity, 2);
            }
            saveDraft($pdo, $conversation_id, $user_id, $cart);
            if ($is_ajax) {
                jsonResponse(array_merge(['ok' => true], cartSummary($cart)));
            }

        } elseif ($action === 'remove_item') {
            $index = (int) ($_POST['index'] ?? -1);
            $cart  = getDraft($pdo, $conversation_id, $user_id);
            if (isset($cart[$index])) {
                unset($cart[$index]);
                $cart = array_values($cart);
                saveDraft($pdo, $conversation_id, $user_id, $cart);
            }
            if ($is_ajax) {
                jsonResponse(array_merge(['ok' => true], cartSummary($cart)));
            }

        } elseif ($action === 'finalize') {
            $fulfillment_type   = ($_POST['fulfillment_type'] ?? '') === 'delivery' ? 'delivery' : 'pickup';
            $delivery_address   = (string) trim($_POST['delivery_address'] ?? '');
            $additional_charges = 0.0; // No invented fees; server-controlled
            $cart               = getDraft($pdo, $conversation_id, $user_id);

            if (empty($cart)) {
                $error = 'Add at least one item before placing your order.';
            } elseif ($fulfillment_type === 'delivery' && $delivery_address === '') {
                $error = 'Please enter your delivery address.';
            } else {
                // Re-validate every item and recalculate prices strictly server-side
                $validated_items = [];
                $subtotal = 0.0;
                foreach ($cart as $item) {
                    $aids = array_map(fn($a) => (string) ($a['addon_id'] ?? ''), $item['addons'] ?? []);
                    $check = buildValidatedCartLine(
                        $productModel,
                        $sizeModel,
                        $addonModel,
                        $cafe_id,
                        (string) ($item['product_id'] ?? ''),
                        isset($item['size_id']) && $item['size_id'] !== null && $item['size_id'] !== '' ? (string) $item['size_id'] : null,
                        $aids,
                        (int) ($item['quantity'] ?? 1)
                    );
                    if (!$check['ok']) {
                        $error = $check['error'];
                        break;
                    }
                    $validated_items[] = $check['item'];
                    $subtotal += (float) $check['item']['line_total'];
                }

                if ($error === '') {
                    $subtotal = round($subtotal, 2);
                    $pdo->beginTransaction();
                    try {
                        $orderModel = new Order($pdo);
                        $order_id   = $orderModel->create(
                            $conversation_id,
                            (string) $conversation['customer_user_id'],
                            $cafe_id,
                            $fulfillment_type,
                            $fulfillment_type === 'delivery' ? $delivery_address : '',
                            $subtotal,
                            $additional_charges
                        );

                        $orderItemModel = new OrderItem($pdo);
                        foreach ($validated_items as $item) {
                            $order_item_id = $orderItemModel->create(
                                $order_id,
                                $item['product_id'],
                                $item['size_id'],
                                $item['quantity'],
                                $item['unit_price'],
                                $item['line_total']
                            );
                            foreach ($item['addons'] as $addon) {
                                $orderItemModel->addAddon($order_item_id, $addon['addon_id'], $addon['addon_price']);
                            }
                        }

                        $conversationModel->requeueIfResolved($conversation_id, $user_id, 'customer');
                        $messageModel = new Message($pdo);
                        $order_msg_id = $messageModel->create($conversation_id, $user_id, 'order_card', 'Order card', $order_id);
                        $conversationModel->touchLastMessageAt($conversation_id, $order_msg_id);

                        $total_fmt = '₱' . number_format($subtotal + $additional_charges, 2);
                        (new Notification($pdo))->create(
                            (string) $cafe['owner_user_id'],
                            "New order from {$_SESSION['full_name']} — {$total_fmt}",
                            '/orders/view.php?id=' . $order_id
                        );

                        clearDraft($pdo, $conversation_id, $user_id);
                        $pdo->commit();

                        $redirect_url = '/orders/view.php?id=' . $order_id;
                        if ($is_ajax) {
                            jsonResponse(['ok' => true, 'order_id' => $order_id, 'redirect' => $redirect_url]);
                        }
                        header('Location: ' . $redirect_url);
                        exit;
                    } catch (Throwable $e) {
                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                        $error = 'Could not place your order. Please try again.';
                    }
                }
            }

            if ($is_ajax && $error !== '') {
                jsonResponse(['ok' => false, 'error' => $error], 400);
            }
        }
    }
}

// ── Preload products + sizes + addons for instant client-side UX ──────────
$products = $productModel->getAvailableByCafe($cafe_id, $user_id);
$product_ids = array_map(fn($p) => (string) $p['product_id'], $products);

$sizes_by_product = [];
$addons_by_product = [];

if (!empty($product_ids)) {
    $placeholders = implode(',', array_fill(0, count($product_ids), '?'));

    $stSizes = $pdo->prepare("SELECT size_id, product_id, size_label, price_addon FROM product_sizes WHERE product_id IN ({$placeholders}) ORDER BY size_id");
    $stSizes->execute($product_ids);
    foreach ($stSizes->fetchAll() as $s) {
        $sizes_by_product[(string) $s['product_id']][] = [
            'size_id'     => (string) $s['size_id'],
            'size_label'  => (string) $s['size_label'],
            'price_addon' => (float) $s['price_addon'],
        ];
    }

    $stAddons = $pdo->prepare("SELECT addon_id, product_id, addon_label, addon_price FROM product_addons WHERE product_id IN ({$placeholders}) ORDER BY addon_id");
    $stAddons->execute($product_ids);
    foreach ($stAddons->fetchAll() as $a) {
        $addons_by_product[(string) $a['product_id']][] = [
            'addon_id'    => (string) $a['addon_id'],
            'addon_label' => (string) $a['addon_label'],
            'addon_price' => (float) $a['addon_price'],
        ];
    }
}

$catalog = [];
$category_counts = [];
foreach ($products as $p) {
    $pid  = (string) $p['product_id'];
    $cat  = categorizeProduct((string) $p['product_name'], (string) ($p['description'] ?? ''));
    $category_counts[$cat] = ($category_counts[$cat] ?? 0) + 1;
    $sizes  = $sizes_by_product[$pid] ?? [];
    $addons = $addons_by_product[$pid] ?? [];

    $catalog[$pid] = [
        'product_id'   => $pid,
        'product_name' => (string) $p['product_name'],
        'description'  => (string) ($p['description'] ?? ''),
        'base_price'   => (float) $p['base_price'],
        'image_url'    => (string) ($p['image_url'] ?? ''),
        'category'     => $cat,
        'rating_avg'   => $p['rating_avg'] !== null ? (float) $p['rating_avg'] : null,
        'rating_count' => (int) ($p['rating_count'] ?? 0),
        'sizes'        => $sizes,
        'addons'       => $addons,
    ];
}

$ordered_categories = ['Coffee', 'Matcha & Tea', 'Shakes & Coolers', 'Pastries & Sweets', 'Savory'];
$categories = ['All'];
foreach ($ordered_categories as $cat) {
    if (!empty($category_counts[$cat])) {
        $categories[] = $cat;
    }
}

$prefill_product_id = trim((string) ($_GET['prefill_product_id'] ?? ''));
$cart = getDraft($pdo, $conversation_id, $user_id);
$summary = cartSummary($cart);

$page_title = 'Order from ' . $cafe['cafe_name'];
$back_url   = '/chat/conversation.php?id=' . $conversation_id;
require_once __DIR__ . '/../includes/header.php';
?>

<div class="mx-auto max-w-6xl px-4 pb-36 pt-4 lg:pb-24">
    <?php if ($error !== ''): ?>
        <script>document.addEventListener('DOMContentLoaded',function(){window.higoffeToast&&window.higoffeToast(<?= json_encode($error, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>,'error');});</script>
    <?php endif; ?>

    <!-- Store Header Card -->
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-white p-4 shadow-sm border border-stone-100">
        <div class="flex items-center gap-3 min-w-0">
            <a href="<?= htmlspecialchars($back_url, ENT_QUOTES, 'UTF-8') ?>"
               class="hidden lg:inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-stone-200 text-stone-600 hover:border-coffee hover:text-coffee"
               title="Back to chat">
                <?php icon('arrow-left', 'w-4 h-4'); ?>
            </a>
            <?php if (!empty($cafe['logo_url'])): ?>
                <img src="<?= htmlspecialchars($cafe['logo_url'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="h-12 w-12 shrink-0 rounded-2xl object-cover border border-stone-100">
            <?php else: ?>
                <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-coffee text-white font-bold text-lg">
                    <?= htmlspecialchars(mb_substr($cafe['cafe_name'], 0, 1), ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>
            <div class="min-w-0">
                <div class="flex items-center gap-2 flex-wrap">
                    <h1 class="truncate text-base sm:text-lg font-extrabold text-stone-900">
                        <?= htmlspecialchars($cafe['cafe_name'], ENT_QUOTES, 'UTF-8') ?>
                    </h1>
                    <span class="inline-flex items-center gap-1 rounded-full bg-green-50 px-2 py-0.5 text-[11px] font-bold text-green-700">
                        <span class="h-1.5 w-1.5 rounded-full bg-green-500"></span> Open
                    </span>
                </div>
                <?php if (!empty($cafe['address'])): ?>
                    <p class="truncate text-xs text-stone-500 mt-0.5"><?= htmlspecialchars($cafe['address'], ENT_QUOTES, 'UTF-8') ?></p>
                <?php elseif (!empty($cafe['description'])): ?>
                    <p class="truncate text-xs text-stone-500 mt-0.5"><?= htmlspecialchars($cafe['description'], ENT_QUOTES, 'UTF-8') ?></p>
                <?php endif; ?>
            </div>
        </div>

        <div class="flex items-center gap-2">
            <button type="button" id="header-cart-btn"
                    class="inline-flex items-center gap-2 rounded-full border border-stone-200 bg-cream px-3.5 py-2 text-xs font-bold text-coffee-dark hover:border-accent hover:text-accent">
                <?php icon('shopping-bag', 'w-4 h-4'); ?>
                <span>Cart (<span id="header-cart-count"><?= $summary['total_qty'] ?></span>)</span>
            </button>
        </div>
    </div>

    <!-- Sticky Search + Category Bar -->
    <div class="sticky top-0 z-20 -mx-4 mb-4 bg-cream/95 px-4 py-2.5 backdrop-blur-sm border-b border-stone-200/60 lg:mx-0 lg:rounded-2xl lg:border lg:bg-white/95 lg:px-4 lg:shadow-sm">
        <div class="flex flex-col gap-2.5 sm:flex-row sm:items-center sm:justify-between">
            <div class="relative flex-1 max-w-md">
                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-stone-400">
                    <?php icon('magnifying-glass', 'w-4 h-4'); ?>
                </span>
                <input type="search" id="menu-search" placeholder="Search coffee, matcha, pastries…"
                       class="w-full rounded-xl border border-stone-200 bg-white lg:bg-cream py-2 pl-9 pr-8 text-sm text-stone-800 placeholder:text-stone-400 focus:border-coffee focus:outline-none">
                <button type="button" id="menu-search-clear" class="hidden absolute inset-y-0 right-2.5 flex items-center text-xs font-bold text-stone-400 hover:text-stone-700">&times;</button>
            </div>
            <div class="flex items-center gap-1.5 overflow-x-auto pb-0.5 no-scrollbar" id="category-tabs">
                <?php foreach ($categories as $idx => $cat): ?>
                    <button type="button"
                            data-category="<?= htmlspecialchars($cat, ENT_QUOTES, 'UTF-8') ?>"
                            class="category-tab shrink-0 rounded-full px-3.5 py-1.5 text-xs font-bold transition <?= $idx === 0 ? 'bg-coffee text-white shadow-sm' : 'bg-white lg:bg-cream text-stone-600 border border-stone-200 hover:border-coffee/40' ?>">
                        <?= htmlspecialchars($cat, ENT_QUOTES, 'UTF-8') ?>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Empty Menu / Filter State -->
    <?php if (empty($catalog)): ?>
        <div class="rounded-2xl bg-white p-10 text-center shadow-sm border border-stone-100">
            <p class="text-sm font-semibold text-stone-600">This café doesn't have any available products yet.</p>
            <a href="<?= htmlspecialchars($back_url, ENT_QUOTES, 'UTF-8') ?>" class="mt-3 inline-block rounded-full bg-coffee px-5 py-2 text-xs font-bold text-white">Return to chat</a>
        </div>
    <?php else: ?>
        <div id="menu-empty-filter" class="hidden rounded-2xl bg-white p-10 text-center shadow-sm border border-stone-100">
            <p class="text-sm font-semibold text-stone-600">No items match your search.</p>
            <button type="button" id="reset-filters-btn" class="mt-3 rounded-full bg-coffee px-4 py-2 text-xs font-bold text-white">Show all items</button>
        </div>

        <!-- Product Grid -->
        <div id="product-grid" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <?php foreach ($catalog as $item):
                $pid = $item['product_id'];
                $has_options = !empty($item['sizes']) || !empty($item['addons']);
                $search_blob = strtolower($item['product_name'] . ' ' . $item['description'] . ' ' . $item['category']);
            ?>
                <div class="product-card group flex sm:flex-col justify-between gap-3 rounded-2xl bg-white p-3 shadow-sm border border-stone-100 hover:border-coffee/30 hover:shadow-md transition cursor-pointer"
                     data-product-id="<?= $pid ?>"
                     data-category="<?= htmlspecialchars($item['category'], ENT_QUOTES, 'UTF-8') ?>"
                     data-search="<?= htmlspecialchars($search_blob, ENT_QUOTES, 'UTF-8') ?>">
                    <!-- Image -->
                    <div class="relative h-24 w-24 shrink-0 overflow-hidden rounded-xl bg-stone-100 sm:h-44 sm:w-full">
                        <?php if ($item['image_url'] !== ''): ?>
                            <img src="<?= htmlspecialchars($item['image_url'], ENT_QUOTES, 'UTF-8') ?>"
                                 alt="<?= htmlspecialchars($item['product_name'], ENT_QUOTES, 'UTF-8') ?>"
                                 loading="lazy"
                                 class="h-full w-full object-cover group-hover:scale-[1.02] transition duration-200">
                        <?php else: ?>
                            <div class="flex h-full w-full items-center justify-center text-stone-300">
                                <?php icon('photo', 'w-8 h-8'); ?>
                            </div>
                        <?php endif; ?>
                        <span class="hidden sm:inline-block absolute top-2.5 left-2.5 rounded-full bg-white/90 px-2.5 py-0.5 text-[10px] font-bold text-coffee-dark backdrop-blur-sm">
                            <?= htmlspecialchars($item['category'], ENT_QUOTES, 'UTF-8') ?>
                        </span>
                    </div>

                    <!-- Content + Action -->
                    <div class="flex min-w-0 flex-1 flex-col justify-between">
                        <div>
                            <div class="flex items-start justify-between gap-2">
                                <h2 class="text-sm font-bold text-stone-900 line-clamp-1">
                                    <?= htmlspecialchars($item['product_name'], ENT_QUOTES, 'UTF-8') ?>
                                </h2>
                                <?php if ($item['rating_avg'] !== null): ?>
                                    <span class="shrink-0 text-[11px] font-semibold text-amber-600">&#9733; <?= number_format($item['rating_avg'], 1) ?></span>
                                <?php endif; ?>
                            </div>
                            <?php if ($item['description'] !== ''): ?>
                                <p class="mt-1 text-xs text-stone-500 line-clamp-2"><?= htmlspecialchars($item['description'], ENT_QUOTES, 'UTF-8') ?></p>
                            <?php endif; ?>
                        </div>

                        <div class="mt-2.5 flex items-center justify-between gap-2">
                            <div>
                                <span class="text-sm font-extrabold text-coffee-dark">
                                    <?= !empty($item['sizes']) ? 'From ' : '' ?>&#8369;<?= number_format($item['base_price'], 2) ?>
                                </span>
                                <?php if ($has_options): ?>
                                    <span class="block text-[10px] text-stone-400">
                                        <?= count($item['sizes']) ? count($item['sizes']) . ' sizes' : '' ?>
                                        <?= (count($item['sizes']) && count($item['addons'])) ? ' · ' : '' ?>
                                        <?= count($item['addons']) ? count($item['addons']) . ' add-ons' : '' ?>
                                    </span>
                                <?php endif; ?>
                            </div>

                            <?php if ($has_options): ?>
                                <button type="button"
                                        class="customize-btn inline-flex items-center gap-1 rounded-full bg-accent px-3.5 py-1.5 text-xs font-bold text-white shadow-sm hover:opacity-90 active:scale-95 transition"
                                        data-product-id="<?= $pid ?>">
                                    <span>+ Add</span>
                                </button>
                            <?php else: ?>
                                <button type="button"
                                        class="quick-add-btn inline-flex items-center gap-1 rounded-full bg-accent px-3.5 py-1.5 text-xs font-bold text-white shadow-sm hover:opacity-90 active:scale-95 transition"
                                        data-product-id="<?= $pid ?>">
                                    <span>+ Quick add</span>
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Sticky Floating Cart Bar (sits above mobile bottom nav) -->
<div id="sticky-cart-bar"
     class="<?= $summary['total_qty'] > 0 ? '' : 'hidden' ?> fixed inset-x-0 bottom-[64px] z-40 mx-auto max-w-2xl px-4 lg:bottom-5">
    <button type="button" id="open-cart-bar-btn"
            class="flex w-full items-center justify-between rounded-2xl bg-coffee-dark px-4 py-3 text-white shadow-xl ring-1 ring-black/10 hover:bg-coffee transition active:scale-[0.99]">
        <div class="flex items-center gap-2.5">
            <span id="bar-item-badge" class="flex h-7 min-w-[1.75rem] items-center justify-center rounded-full bg-accent px-2 text-xs font-extrabold text-white">
                <?= $summary['total_qty'] ?>
            </span>
            <div class="text-left">
                <p id="bar-label" class="text-xs font-bold text-white/90">
                    <?= $summary['total_qty'] === 1 ? '1 item' : $summary['total_qty'] . ' items' ?> &middot; <span id="bar-subtotal">&#8369;<?= number_format($summary['subtotal'], 2) ?></span>
                </p>
            </div>
        </div>
        <span class="inline-flex items-center gap-1 rounded-full bg-white/15 px-3 py-1.5 text-xs font-bold text-white">
            View Cart &rarr;
        </span>
    </button>
</div>

<!-- Product Customization Modal (Bottom Sheet on Mobile, Centered Modal on Desktop) -->
<div id="custom-modal" class="fixed inset-0 z-[60] hidden items-end justify-center bg-black/50 backdrop-blur-[1px] sm:items-center sm:p-4" role="dialog" aria-modal="true">
    <div id="custom-modal-panel" class="flex max-h-[90vh] w-full max-w-lg flex-col overflow-hidden rounded-t-3xl bg-white shadow-2xl sm:rounded-3xl">
        <!-- Hero Image + Close -->
        <div class="relative h-48 w-full shrink-0 bg-stone-100 sm:h-56">
            <img id="modal-img" src="" alt="" class="h-full w-full object-cover hidden">
            <div id="modal-img-fallback" class="flex h-full w-full items-center justify-center text-stone-300">
                <?php icon('photo', 'w-12 h-12'); ?>
            </div>
            <button type="button" id="modal-close-btn"
                    class="absolute right-3 top-3 flex h-9 w-9 items-center justify-center rounded-full bg-white/90 text-lg font-bold text-stone-700 shadow hover:bg-white"
                    aria-label="Close">&times;</button>
        </div>

        <!-- Scrollable Options -->
        <div class="flex-1 overflow-y-auto p-4 sm:p-5 space-y-4">
            <div>
                <div class="flex items-start justify-between gap-2">
                    <h2 id="modal-title" class="text-lg font-extrabold text-stone-900"></h2>
                    <span id="modal-base-price" class="shrink-0 text-sm font-bold text-coffee"></span>
                </div>
                <p id="modal-desc" class="mt-1 text-xs text-stone-500"></p>
            </div>

            <!-- Sizes -->
            <div id="modal-sizes-section" class="hidden space-y-2">
                <div class="flex items-center justify-between">
                    <p class="text-xs font-bold uppercase tracking-wide text-stone-500">Size</p>
                    <span class="rounded-full bg-stone-100 px-2 py-0.5 text-[10px] font-semibold text-stone-600">Required</span>
                </div>
                <div id="modal-sizes-list" class="grid grid-cols-1 gap-2 sm:grid-cols-2"></div>
            </div>

            <!-- Add-ons -->
            <div id="modal-addons-section" class="hidden space-y-2">
                <div class="flex items-center justify-between">
                    <p class="text-xs font-bold uppercase tracking-wide text-stone-500">Add-ons</p>
                    <span class="text-[10px] font-semibold text-stone-400">Optional</span>
                </div>
                <div id="modal-addons-list" class="space-y-1.5"></div>
            </div>
        </div>

        <!-- Sticky Footer: Stepper + Add/Update CTA -->
        <div class="border-t border-stone-100 bg-white p-4">
            <div class="flex items-center gap-3">
                <div class="flex items-center rounded-full border border-stone-200 bg-cream px-1.5 py-1">
                    <button type="button" id="modal-qty-minus" class="flex h-8 w-8 items-center justify-center rounded-full text-base font-bold text-stone-700 hover:bg-white">&minus;</button>
                    <span id="modal-qty-val" class="w-8 text-center text-sm font-extrabold text-stone-900">1</span>
                    <button type="button" id="modal-qty-plus" class="flex h-8 w-8 items-center justify-center rounded-full text-base font-bold text-stone-700 hover:bg-white">+</button>
                </div>
                <button type="button" id="modal-submit-btn"
                        class="flex-1 rounded-full bg-accent py-3 px-4 text-sm font-bold text-white shadow-md hover:opacity-95 active:scale-[0.99] transition">
                    Add to order &middot; &#8369;0.00
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Cart & Checkout Drawer (Right Panel on Desktop, Full Height Sheet on Mobile) -->
<div id="cart-drawer" class="fixed inset-0 z-[60] hidden justify-end bg-black/50 backdrop-blur-[1px]" role="dialog" aria-modal="true">
    <div class="flex h-full w-full max-w-md flex-col bg-cream shadow-2xl">
        <!-- Drawer Header -->
        <div class="flex items-center justify-between border-b border-stone-200 bg-white px-4 py-3.5">
            <div class="flex items-center gap-2">
                <button type="button" id="checkout-back-btn" class="hidden rounded-full p-1 text-stone-600 hover:bg-stone-100" aria-label="Back to cart">
                    <?php icon('arrow-left', 'w-5 h-5'); ?>
                </button>
                <h2 id="drawer-title" class="text-base font-extrabold text-stone-900">Your Cart</h2>
            </div>
            <button type="button" id="drawer-close-btn" class="flex h-8 w-8 items-center justify-center rounded-full text-lg font-bold text-stone-500 hover:bg-stone-100">&times;</button>
        </div>

        <!-- Step 1: Cart Review -->
        <div id="cart-step" class="flex flex-1 flex-col overflow-hidden">
            <div id="drawer-cart-items" class="flex-1 overflow-y-auto p-4 space-y-2.5"></div>

            <div id="drawer-empty-state" class="hidden flex-1 flex-col items-center justify-center p-8 text-center">
                <div class="mb-3 flex h-14 w-14 items-center justify-center rounded-full bg-white text-stone-300 shadow-sm">
                    <?php icon('shopping-bag', 'w-7 h-7'); ?>
                </div>
                <p class="text-sm font-bold text-stone-700">Your cart is empty</p>
                <p class="mt-1 text-xs text-stone-400">Browse the menu and tap any item to start your order.</p>
                <button type="button" id="empty-return-btn" class="mt-4 rounded-full bg-coffee px-5 py-2.5 text-xs font-bold text-white">Return to menu</button>
            </div>

            <div id="drawer-cart-footer" class="border-t border-stone-200 bg-white p-4 space-y-3">
                <div class="flex items-center justify-between text-sm">
                    <span class="text-stone-500 font-medium">Items Subtotal</span>
                    <span id="drawer-subtotal" class="text-base font-extrabold text-stone-900">&#8369;0.00</span>
                </div>
                <button type="button" id="proceed-checkout-btn"
                        class="w-full rounded-full bg-accent py-3 text-sm font-bold text-white shadow-md hover:opacity-95 active:scale-[0.99] transition">
                    Continue to Checkout &rarr;
                </button>
            </div>
        </div>

        <!-- Step 2: Checkout -->
        <form id="checkout-step" method="post" class="hidden flex-1 flex-col overflow-hidden">
            <input type="hidden" name="action" value="finalize">
            <input type="hidden" name="conversation_id" value="<?= $conversation_id ?>">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">

            <div class="flex-1 overflow-y-auto p-4 space-y-4">
                <!-- Fulfillment Toggle -->
                <div class="rounded-2xl bg-white p-4 shadow-sm border border-stone-100 space-y-3">
                    <p class="text-xs font-bold uppercase tracking-wide text-stone-400">Fulfillment</p>
                    <input type="hidden" name="fulfillment_type" id="fulfillment-input" value="pickup">
                    <div class="grid grid-cols-2 gap-2 rounded-xl bg-cream p-1">
                        <button type="button" data-fulfillment="pickup"
                                class="fulfillment-btn rounded-lg py-2 text-xs font-bold bg-white text-coffee-dark shadow-sm">
                            Pickup
                        </button>
                        <button type="button" data-fulfillment="delivery"
                                class="fulfillment-btn rounded-lg py-2 text-xs font-bold text-stone-500">
                            Delivery
                        </button>
                    </div>

                    <div id="pickup-info" class="rounded-xl bg-cream p-3 text-xs text-stone-600">
                        <p class="font-bold text-stone-800">Pickup at <?= htmlspecialchars($cafe['cafe_name'], ENT_QUOTES, 'UTF-8') ?></p>
                        <?php if (!empty($cafe['address'])): ?>
                            <p class="mt-0.5 text-stone-500"><?= htmlspecialchars($cafe['address'], ENT_QUOTES, 'UTF-8') ?></p>
                        <?php endif; ?>
                    </div>

                    <div id="delivery-address-wrap" class="hidden space-y-1.5">
                        <label for="delivery-address-input" class="block text-xs font-semibold text-stone-600">Delivery address <span class="text-red-500">*</span></label>
                        <input type="text" name="delivery_address" id="delivery-address-input"
                               placeholder="House/unit, street, barangay, landmarks…"
                               class="w-full rounded-xl border border-stone-200 bg-cream p-2.5 text-sm focus:border-coffee focus:outline-none">
                    </div>
                </div>

                <!-- Payment Info (preserves existing Higoffe workflow) -->
                <div class="rounded-2xl bg-white p-4 shadow-sm border border-stone-100 space-y-1.5">
                    <p class="text-xs font-bold uppercase tracking-wide text-stone-400">Payment</p>
                    <p class="text-xs text-stone-600">
                        Your order card will be sent to <span class="font-semibold text-stone-800"><?= htmlspecialchars($cafe['cafe_name'], ENT_QUOTES, 'UTF-8') ?></span> in chat. You can submit payment proof or pay via PayMongo on the order confirmation page.
                    </p>
                </div>

                <!-- Order Summary -->
                <div class="rounded-2xl bg-white p-4 shadow-sm border border-stone-100 space-y-2">
                    <p class="text-xs font-bold uppercase tracking-wide text-stone-400">Order Summary</p>
                    <div id="checkout-items-preview" class="space-y-1.5 text-xs text-stone-600 border-b border-stone-100 pb-2.5"></div>
                    <div class="flex justify-between text-xs text-stone-500">
                        <span>Subtotal</span>
                        <span id="checkout-subtotal">&#8369;0.00</span>
                    </div>
                    <div class="flex justify-between text-sm font-extrabold text-stone-900 pt-1">
                        <span>Total</span>
                        <span id="checkout-total">&#8369;0.00</span>
                    </div>
                </div>
            </div>

            <div class="border-t border-stone-200 bg-white p-4">
                <button type="submit" id="place-order-btn"
                        class="w-full rounded-full bg-accent py-3.5 text-sm font-bold text-white shadow-md hover:opacity-95 active:scale-[0.99] transition disabled:opacity-60">
                    Place Order &middot; &#8369;0.00
                </button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    const convId   = <?= json_encode((string) $conversation_id) ?>;
    const csrf     = <?= json_encode($csrf) ?>;
    const endpoint = '/orders/create_order_card.php';
    const catalog  = <?= json_encode($catalog, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

    let cartState = {
        cart: <?= json_encode($summary['cart'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>,
        subtotal: <?= json_encode($summary['subtotal']) ?>,
        total_qty: <?= json_encode($summary['total_qty']) ?>
    };

    let activeCategory = 'All';
    let modalState = {
        productId: null,
        editIndex: null,
        sizeId: null,
        addonIds: new Set(),
        qty: 1
    };
    let isSubmittingOrder = false;

    function peso(n) {
        return '₱' + parseFloat(n || 0).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    }

    function esc(str) {
        const d = document.createElement('div');
        d.textContent = str == null ? '' : String(str);
        return d.innerHTML;
    }

    function toast(msg, type) {
        if (window.higoffeToast) {
            window.higoffeToast(msg, type || 'success');
        }
    }

    async function postAction(params) {
        const fd = new FormData();
        fd.append('conversation_id', convId);
        fd.append('csrf_token', csrf);
        Object.entries(params).forEach(([k, v]) => {
            if (Array.isArray(v)) {
                v.forEach(val => fd.append(k + '[]', val));
            } else if (v !== null && v !== undefined) {
                fd.append(k, v);
            }
        });
        const res = await fetch(endpoint, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: fd
        });
        return res.json();
    }

    // ── Filtering & Search ────────────────────────────────────────────────
    const searchInput = document.getElementById('menu-search');
    const searchClear = document.getElementById('menu-search-clear');
    const emptyFilter = document.getElementById('menu-empty-filter');
    const productGrid = document.getElementById('product-grid');

    function applyFilters() {
        if (!productGrid) return;
        const q = (searchInput.value || '').trim().toLowerCase();
        searchClear.classList.toggle('hidden', q === '');
        let visible = 0;

        productGrid.querySelectorAll('.product-card').forEach(card => {
            const catMatch = activeCategory === 'All' || card.dataset.category === activeCategory;
            const qMatch   = q === '' || (card.dataset.search || '').includes(q);
            const show     = catMatch && qMatch;
            card.classList.toggle('hidden', !show);
            if (show) visible++;
        });
        emptyFilter.classList.toggle('hidden', visible > 0);
    }

    document.querySelectorAll('.category-tab').forEach(btn => {
        btn.addEventListener('click', () => {
            activeCategory = btn.dataset.category;
            document.querySelectorAll('.category-tab').forEach(b => {
                const active = b === btn;
                b.className = 'category-tab shrink-0 rounded-full px-3.5 py-1.5 text-xs font-bold transition ' +
                    (active
                        ? 'bg-coffee text-white shadow-sm'
                        : 'bg-white lg:bg-cream text-stone-600 border border-stone-200 hover:border-coffee/40');
            });
            applyFilters();
        });
    });

    if (searchInput) {
        searchInput.addEventListener('input', applyFilters);
        searchClear.addEventListener('click', () => { searchInput.value = ''; applyFilters(); });
    }
    const resetBtn = document.getElementById('reset-filters-btn');
    if (resetBtn) {
        resetBtn.addEventListener('click', () => {
            if (searchInput) searchInput.value = '';
            const allBtn = document.querySelector('.category-tab[data-category="All"]');
            if (allBtn) allBtn.click();
        });
    }

    // ── Customization Modal ───────────────────────────────────────────────
    const modal         = document.getElementById('custom-modal');
    const modalImg      = document.getElementById('modal-img');
    const modalFallback = document.getElementById('modal-img-fallback');
    const modalTitle    = document.getElementById('modal-title');
    const modalBase     = document.getElementById('modal-base-price');
    const modalDesc     = document.getElementById('modal-desc');
    const sizesSec      = document.getElementById('modal-sizes-section');
    const sizesList     = document.getElementById('modal-sizes-list');
    const addonsSec     = document.getElementById('modal-addons-section');
    const addonsList    = document.getElementById('modal-addons-list');
    const modalQtyVal   = document.getElementById('modal-qty-val');
    const modalSubmit   = document.getElementById('modal-submit-btn');

    function computeModalUnitPrice() {
        const p = catalog[modalState.productId];
        if (!p) return 0;
        let unit = p.base_price;
        if (modalState.sizeId) {
            const sz = p.sizes.find(s => s.size_id === modalState.sizeId);
            if (sz) unit += sz.price_addon;
        }
        p.addons.forEach(a => {
            if (modalState.addonIds.has(a.addon_id)) unit += a.addon_price;
        });
        return unit;
    }

    function updateModalButton() {
        const total = computeModalUnitPrice() * modalState.qty;
        const verb = modalState.editIndex !== null ? 'Update item' : 'Add to order';
        modalSubmit.textContent = `${verb} · ${peso(total)}`;
        modalQtyVal.textContent = modalState.qty;
    }

    function openProductModal(productId, editIndex = null, existingItem = null) {
        const p = catalog[productId];
        if (!p) return;

        modalState.productId = productId;
        modalState.editIndex = editIndex;
        modalState.qty       = existingItem ? existingItem.quantity : 1;
        modalState.addonIds  = new Set(
            existingItem ? (existingItem.addons || []).map(a => String(a.addon_id)) : []
        );
        if (p.sizes.length) {
            modalState.sizeId = existingItem && existingItem.size_id
                ? String(existingItem.size_id)
                : String(p.sizes[0].size_id);
        } else {
            modalState.sizeId = null;
        }

        if (p.image_url) {
            modalImg.src = p.image_url;
            modalImg.classList.remove('hidden');
            modalFallback.classList.add('hidden');
        } else {
            modalImg.classList.add('hidden');
            modalFallback.classList.remove('hidden');
        }
        modalTitle.textContent = p.product_name;
        modalBase.textContent  = peso(p.base_price);
        modalDesc.textContent  = p.description || '';

        // Render Sizes
        if (p.sizes.length) {
            sizesSec.classList.remove('hidden');
            sizesList.innerHTML = p.sizes.map(s => {
                const selected = s.size_id === modalState.sizeId;
                const price = p.base_price + s.price_addon;
                return `<button type="button" data-size-id="${s.size_id}"
                    class="size-option flex items-center justify-between rounded-xl border px-3 py-2.5 text-left text-xs font-bold transition ${selected ? 'border-accent bg-accent/10 text-coffee-dark ring-1 ring-accent' : 'border-stone-200 bg-cream text-stone-700 hover:border-coffee/40'}">
                    <span>${esc(s.size_label)}</span>
                    <span class="text-coffee">${peso(price)}</span>
                </button>`;
            }).join('');
            sizesList.querySelectorAll('.size-option').forEach(btn => {
                btn.addEventListener('click', () => {
                    modalState.sizeId = String(btn.dataset.sizeId || '');
                    sizesList.querySelectorAll('.size-option').forEach(b => {
                        const sel = b === btn;
                        b.className = 'size-option flex items-center justify-between rounded-xl border px-3 py-2.5 text-left text-xs font-bold transition ' +
                            (sel ? 'border-accent bg-accent/10 text-coffee-dark ring-1 ring-accent' : 'border-stone-200 bg-cream text-stone-700 hover:border-coffee/40');
                    });
                    updateModalButton();
                });
            });
        } else {
            sizesSec.classList.add('hidden');
            sizesList.innerHTML = '';
        }

        // Render Add-ons
        if (p.addons.length) {
            addonsSec.classList.remove('hidden');
            addonsList.innerHTML = p.addons.map(a => {
                const checked = modalState.addonIds.has(a.addon_id);
                return `<label class="flex items-center justify-between rounded-xl border border-stone-200 bg-cream px-3 py-2.5 text-xs font-semibold text-stone-700 cursor-pointer hover:border-coffee/40">
                    <span class="flex items-center gap-2.5">
                        <input type="checkbox" class="modal-addon-check h-4 w-4 accent-accent rounded" value="${a.addon_id}" ${checked ? 'checked' : ''}>
                        <span>${esc(a.addon_label)}</span>
                    </span>
                    <span class="font-bold text-coffee">+${peso(a.addon_price)}</span>
                </label>`;
            }).join('');
            addonsList.querySelectorAll('.modal-addon-check').forEach(cb => {
                cb.addEventListener('change', () => {
                    const aid = String(cb.value);
                    if (cb.checked) modalState.addonIds.add(aid);
                    else modalState.addonIds.delete(aid);
                    updateModalButton();
                });
            });
        } else {
            addonsSec.classList.add('hidden');
            addonsList.innerHTML = '';
        }

        updateModalButton();
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        document.body.classList.add('overflow-hidden');
    }

    function closeProductModal() {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        if (cartDrawer.classList.contains('hidden')) {
            document.body.classList.remove('overflow-hidden');
        }
    }

    document.getElementById('modal-close-btn').addEventListener('click', closeProductModal);
    modal.addEventListener('click', e => { if (e.target === modal) closeProductModal(); });

    document.getElementById('modal-qty-minus').addEventListener('click', () => {
        if (modalState.qty > 1) { modalState.qty--; updateModalButton(); }
    });
    document.getElementById('modal-qty-plus').addEventListener('click', () => {
        if (modalState.qty < 99) { modalState.qty++; updateModalButton(); }
    });

    modalSubmit.addEventListener('click', async () => {
        const p = catalog[modalState.productId];
        if (!p) return;
        modalSubmit.disabled = true;
        const prevText = modalSubmit.textContent;
        modalSubmit.textContent = modalState.editIndex !== null ? 'Updating…' : 'Adding…';

        try {
            const payload = {
                action: modalState.editIndex !== null ? 'update_item' : 'add_item',
                product_id: modalState.productId,
                size_id: modalState.sizeId ?? '',
                addon_ids: [...modalState.addonIds],
                quantity: modalState.qty
            };
            if (modalState.editIndex !== null) {
                payload.index = modalState.editIndex;
            }
            const data = await postAction(payload);
            if (data.ok) {
                syncCartUI(data);
                closeProductModal();
                toast(modalState.editIndex !== null ? `${p.product_name} updated.` : `${p.product_name} added to your order.`, 'success');
            } else {
                toast(data.error || 'Could not save item.', 'error');
            }
        } catch (err) {
            toast('Network error. Please try again.', 'error');
        } finally {
            modalSubmit.disabled = false;
            updateModalButton();
        }
    });

    // Card clicks & Quick Add
    document.querySelectorAll('.product-card').forEach(card => {
        card.addEventListener('click', async e => {
            const quickBtn = e.target.closest('.quick-add-btn');
            const pid = String(card.dataset.productId || '');
            if (quickBtn) {
                e.stopPropagation();
                quickBtn.disabled = true;
                try {
                    const data = await postAction({ action: 'add_item', product_id: pid, quantity: 1 });
                    if (data.ok) {
                        syncCartUI(data);
                        toast(`${catalog[pid].product_name} added to your order.`, 'success');
                    } else {
                        toast(data.error || 'Failed to add item.', 'error');
                    }
                } catch {
                    toast('Network error. Please try again.', 'error');
                } finally {
                    quickBtn.disabled = false;
                }
                return;
            }
            openProductModal(pid);
        });
    });

    // ── Cart Drawer & Checkout ────────────────────────────────────────────
    const cartDrawer         = document.getElementById('cart-drawer');
    const drawerTitle        = document.getElementById('drawer-title');
    const checkoutBackBtn    = document.getElementById('checkout-back-btn');
    const cartStep           = document.getElementById('cart-step');
    const checkoutStep       = document.getElementById('checkout-step');
    const drawerCartItems    = document.getElementById('drawer-cart-items');
    const drawerEmptyState   = document.getElementById('drawer-empty-state');
    const drawerCartFooter   = document.getElementById('drawer-cart-footer');
    const drawerSubtotal     = document.getElementById('drawer-subtotal');
    const stickyCartBar      = document.getElementById('sticky-cart-bar');
    const barItemBadge       = document.getElementById('bar-item-badge');
    const barLabel           = document.getElementById('bar-label');
    const headerCartCount    = document.getElementById('header-cart-count');

    function showCartStep() {
        drawerTitle.textContent = 'Your Cart';
        checkoutBackBtn.classList.add('hidden');
        cartStep.classList.remove('hidden');
        cartStep.classList.add('flex');
        checkoutStep.classList.add('hidden');
        checkoutStep.classList.remove('flex');
    }

    function showCheckoutStep() {
        if (!cartState.cart.length) {
            toast('Add at least one item first.', 'error');
            return;
        }
        drawerTitle.textContent = 'Checkout';
        checkoutBackBtn.classList.remove('hidden');
        cartStep.classList.add('hidden');
        cartStep.classList.remove('flex');
        checkoutStep.classList.remove('hidden');
        checkoutStep.classList.add('flex');
        renderCheckoutSummary();
    }

    function openCartDrawer() {
        showCartStep();
        renderDrawerItems();
        cartDrawer.classList.remove('hidden');
        cartDrawer.classList.add('flex');
        document.body.classList.add('overflow-hidden');
    }

    function closeCartDrawer() {
        cartDrawer.classList.add('hidden');
        cartDrawer.classList.remove('flex');
        if (modal.classList.contains('hidden')) {
            document.body.classList.remove('overflow-hidden');
        }
    }

    document.getElementById('open-cart-bar-btn').addEventListener('click', openCartDrawer);
    document.getElementById('header-cart-btn').addEventListener('click', openCartDrawer);
    document.getElementById('drawer-close-btn').addEventListener('click', closeCartDrawer);
    document.getElementById('empty-return-btn').addEventListener('click', closeCartDrawer);
    cartDrawer.addEventListener('click', e => { if (e.target === cartDrawer) closeCartDrawer(); });
    document.getElementById('proceed-checkout-btn').addEventListener('click', showCheckoutStep);
    checkoutBackBtn.addEventListener('click', showCartStep);

    function syncCartUI(data) {
        cartState = {
            cart: data.cart || [],
            subtotal: parseFloat(data.subtotal || 0),
            total_qty: parseInt(data.total_qty ?? (data.cart || []).reduce((s, i) => s + parseInt(i.quantity || 0, 10), 0), 10)
        };
        headerCartCount.textContent = cartState.total_qty;
        barItemBadge.textContent    = cartState.total_qty;
        barLabel.innerHTML          = `${cartState.total_qty === 1 ? '1 item' : cartState.total_qty + ' items'} &middot; <span id="bar-subtotal">${peso(cartState.subtotal)}</span>`;
        stickyCartBar.classList.toggle('hidden', cartState.total_qty === 0);
        renderDrawerItems();
        renderCheckoutSummary();
    }

    function renderDrawerItems() {
        const items = cartState.cart;
        const empty = items.length === 0;
        drawerCartItems.classList.toggle('hidden', empty);
        drawerCartFooter.classList.toggle('hidden', empty);
        drawerEmptyState.classList.toggle('hidden', !empty);
        drawerEmptyState.classList.toggle('flex', empty);
        drawerSubtotal.textContent = peso(cartState.subtotal);

        if (empty) {
            drawerCartItems.innerHTML = '';
            return;
        }

        drawerCartItems.innerHTML = items.map((item, idx) => {
            const imgUrl = item.image_url || (catalog[item.product_id] ? catalog[item.product_id].image_url : '');
            const addons = (item.addons || []).map(a => a.addon_label).join(', ');
            const meta = [item.size_label, addons].filter(Boolean).join(' · ');
            return `<div class="rounded-2xl bg-white p-3 shadow-sm border border-stone-100 flex gap-3">
                ${imgUrl
                    ? `<img src="${esc(imgUrl)}" alt="" class="h-16 w-16 shrink-0 rounded-xl object-cover bg-stone-100">`
                    : `<div class="h-16 w-16 shrink-0 rounded-xl bg-stone-100"></div>`}
                <div class="min-w-0 flex-1">
                    <div class="flex items-start justify-between gap-2">
                        <p class="text-sm font-bold text-stone-900 truncate">${esc(item.product_name)}</p>
                        <span class="shrink-0 text-sm font-extrabold text-coffee-dark">${peso(item.line_total)}</span>
                    </div>
                    ${meta ? `<p class="text-xs text-stone-500 mt-0.5 line-clamp-2">${esc(meta)}</p>` : ''}
                    <p class="text-[11px] text-stone-400 mt-0.5">${peso(item.unit_price)} each</p>

                    <div class="mt-2 flex items-center justify-between gap-2">
                        <div class="inline-flex items-center rounded-full border border-stone-200 bg-cream px-1 py-0.5">
                            <button type="button" data-qty-delta="-1" data-idx="${idx}" class="cart-qty-btn h-6 w-6 rounded-full text-xs font-bold text-stone-700 hover:bg-white">&minus;</button>
                            <span class="w-6 text-center text-xs font-extrabold text-stone-900">${item.quantity}</span>
                            <button type="button" data-qty-delta="1" data-idx="${idx}" class="cart-qty-btn h-6 w-6 rounded-full text-xs font-bold text-stone-700 hover:bg-white">+</button>
                        </div>
                        <div class="flex items-center gap-3 text-xs font-bold">
                            ${catalog[item.product_id] ? `<button type="button" data-idx="${idx}" class="cart-edit-btn text-coffee hover:underline">Edit</button>` : ''}
                            <button type="button" data-idx="${idx}" class="cart-remove-btn text-red-500 hover:underline">Remove</button>
                        </div>
                    </div>
                </div>
            </div>`;
        }).join('');

        drawerCartItems.querySelectorAll('.cart-qty-btn').forEach(btn => {
            btn.addEventListener('click', async () => {
                const idx = parseInt(btn.dataset.idx, 10);
                const delta = parseInt(btn.dataset.qtyDelta, 10);
                const newQty = (cartState.cart[idx]?.quantity || 1) + delta;
                const data = await postAction({ action: 'update_qty', index: idx, quantity: newQty });
                if (data.ok) syncCartUI(data);
            });
        });

        drawerCartItems.querySelectorAll('.cart-remove-btn').forEach(btn => {
            btn.addEventListener('click', async () => {
                const idx = parseInt(btn.dataset.idx, 10);
                const data = await postAction({ action: 'remove_item', index: idx });
                if (data.ok) syncCartUI(data);
            });
        });

        drawerCartItems.querySelectorAll('.cart-edit-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const idx = parseInt(btn.dataset.idx, 10);
                const item = cartState.cart[idx];
                if (item && catalog[item.product_id]) {
                    openProductModal(item.product_id, idx, item);
                }
            });
        });
    }

    function renderCheckoutSummary() {
        const preview = document.getElementById('checkout-items-preview');
        preview.innerHTML = cartState.cart.map(item => {
            const sz = item.size_label ? ` (${esc(item.size_label)})` : '';
            return `<div class="flex justify-between gap-2">
                <span class="truncate">${item.quantity}&times; ${esc(item.product_name)}${sz}</span>
                <span class="shrink-0 font-semibold text-stone-800">${peso(item.line_total)}</span>
            </div>`;
        }).join('');
        document.getElementById('checkout-subtotal').textContent = peso(cartState.subtotal);
        document.getElementById('checkout-total').textContent    = peso(cartState.subtotal);
        document.getElementById('place-order-btn').textContent   = `Place Order · ${peso(cartState.subtotal)}`;
    }

    // Fulfillment toggle
    const fulfillmentInput = document.getElementById('fulfillment-input');
    const pickupInfo       = document.getElementById('pickup-info');
    const deliveryWrap     = document.getElementById('delivery-address-wrap');
    const deliveryInput    = document.getElementById('delivery-address-input');

    document.querySelectorAll('.fulfillment-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            const val = btn.dataset.fulfillment;
            fulfillmentInput.value = val;
            document.querySelectorAll('.fulfillment-btn').forEach(b => {
                const active = b === btn;
                b.className = 'fulfillment-btn rounded-lg py-2 text-xs font-bold ' +
                    (active ? 'bg-white text-coffee-dark shadow-sm' : 'text-stone-500');
            });
            pickupInfo.classList.toggle('hidden', val === 'delivery');
            deliveryWrap.classList.toggle('hidden', val !== 'delivery');
            if (val === 'delivery') deliveryInput.focus();
        });
    });

    // Place Order submission (AJAX with double-submit guard)
    const placeOrderBtn = document.getElementById('place-order-btn');
    checkoutStep.addEventListener('submit', async e => {
        e.preventDefault();
        if (isSubmittingOrder) return;
        if (fulfillmentInput.value === 'delivery' && !deliveryInput.value.trim()) {
            toast('Please enter your delivery address.', 'error');
            deliveryInput.focus();
            return;
        }

        isSubmittingOrder = true;
        placeOrderBtn.disabled = true;
        placeOrderBtn.textContent = 'Placing order…';

        try {
            const data = await postAction({
                action: 'finalize',
                fulfillment_type: fulfillmentInput.value,
                delivery_address: deliveryInput.value.trim()
            });
            if (data.ok && data.redirect) {
                window.location.href = data.redirect;
                return;
            }
            toast(data.error || 'Could not place your order.', 'error');
        } catch {
            toast('Network error. Your cart is safe — please try again.', 'error');
        } finally {
            isSubmittingOrder = false;
            placeOrderBtn.disabled = false;
            placeOrderBtn.textContent = `Place Order · ${peso(cartState.subtotal)}`;
        }
    });

    // ── Prefill product modal on load ─────────────────────────────────────
    <?php if ($prefill_product_id && isset($catalog[$prefill_product_id])): ?>
    openProductModal(<?= json_encode((string) $prefill_product_id) ?>);
    <?php elseif ($prefill_product_id): ?>
    toast('The requested product is currently unavailable.', 'error');
    <?php endif; ?>
})();
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
