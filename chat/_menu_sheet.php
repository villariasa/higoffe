<?php
// Partial — In-chat Menu Sheet (customer only, café conversations).
// Expects $pdo, $conversation_id, $conversation, $other (café row).
require_once __DIR__ . '/../models/Product.php';
require_once __DIR__ . '/../models/ProductSize.php';
require_once __DIR__ . '/../models/ProductAddon.php';

$menu_cafe_id = (string) $conversation['cafe_id'];
$menu_products = (new Product($pdo))->getAvailableByCafe($menu_cafe_id, (string) $_SESSION['user_id']);
$menu_product_ids = array_map(static fn($mp) => (string) $mp['product_id'], $menu_products);
$menu_sizes_by_pid  = (new ProductSize($pdo))->getByProducts($menu_product_ids);
$menu_addons_by_pid = (new ProductAddon($pdo))->getByProducts($menu_product_ids);

$menu_catalog = [];
foreach ($menu_products as $mp) {
    $pid = (string) $mp['product_id'];
    $menu_catalog[] = [
        'product_id'   => $pid,
        'product_name' => $mp['product_name'],
        'description'  => $mp['description'] ?? '',
        'base_price'   => (float) $mp['base_price'],
        'image_url'    => $mp['image_url'] ?? '',
        'sizes'        => $menu_sizes_by_pid[$pid] ?? [],
        'addons'       => $menu_addons_by_pid[$pid] ?? [],
    ];
}
?>
<!-- In-chat Menu Sheet Backdrop + Drawer -->
<div id="menu-sheet-overlay" class="fixed inset-0 z-[80] hidden bg-black/50 backdrop-blur-sm">
    <div id="menu-sheet-drawer"
         class="absolute inset-x-0 bottom-0 flex max-h-[88dvh] flex-col rounded-t-3xl border-t border-line bg-surface text-ink shadow-2xl lg:inset-y-0 lg:left-auto lg:right-0 lg:max-h-none lg:w-[420px] lg:rounded-l-3xl lg:rounded-tr-none lg:border-l lg:border-t-0">
        <!-- Header -->
        <div class="flex items-center justify-between border-b border-line px-4 py-3.5">
            <div>
                <h2 class="text-sm font-extrabold text-ink"><?= htmlspecialchars($other['cafe_name'] ?? 'Menu', ENT_QUOTES, 'UTF-8') ?> Menu</h2>
                <p class="text-[11px] text-muted">Pick items to send an order card right in this chat</p>
            </div>
            <button type="button" id="close-menu-sheet-btn" class="flex h-8 w-8 items-center justify-center rounded-full text-muted hover:bg-surface2 hover:text-ink">&times;</button>
        </div>

        <!-- Search -->
        <div class="border-b border-line px-4 py-2.5">
            <input type="search" id="menu-sheet-search" placeholder="Search drinks or food…"
                   class="w-full rounded-full border border-line bg-surface2 px-3.5 py-2 text-xs text-ink placeholder:text-muted focus:border-accent focus:outline-none">
        </div>

        <!-- Product List -->
        <div id="menu-sheet-list" class="flex-1 space-y-2.5 overflow-y-auto p-4"></div>

        <!-- Cart Footer -->
        <div class="border-t border-line bg-surface2/60 p-4">
            <div class="mb-2.5 flex items-center gap-2">
                <button type="button" class="ms-fulfill-btn flex-1 rounded-xl bg-accent py-1.5 text-xs font-bold text-white" data-type="pickup">Pickup</button>
                <button type="button" class="ms-fulfill-btn flex-1 rounded-xl border border-line bg-surface py-1.5 text-xs font-bold text-muted" data-type="delivery">Delivery</button>
            </div>
            <input type="text" id="menu-sheet-address" placeholder="Delivery address…"
                   class="mb-2.5 hidden w-full rounded-xl border border-line bg-surface px-3 py-2 text-xs text-ink placeholder:text-muted focus:border-accent focus:outline-none">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="text-[11px] text-muted"><span id="ms-cart-count">0</span> item(s)</p>
                    <p class="text-base font-black text-ink">&#8369;<span id="ms-cart-total">0.00</span></p>
                </div>
                <button type="button" id="ms-place-order-btn" disabled
                        class="rounded-xl bg-accent px-5 py-2.5 text-xs font-extrabold text-white shadow-sm transition hover:opacity-95 disabled:opacity-40">
                    Send Order Card
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Product Customization Sub-modal -->
<div id="ms-custom-overlay" class="fixed inset-0 z-[90] hidden items-center justify-center bg-black/60 p-4">
    <div class="w-full max-w-sm rounded-2xl border border-line bg-surface p-4 text-ink shadow-2xl">
        <div class="flex items-start justify-between gap-2">
            <div>
                <h3 id="ms-cust-name" class="text-sm font-extrabold"></h3>
                <p id="ms-cust-price" class="text-xs font-bold text-accent"></p>
            </div>
            <button type="button" id="ms-cust-close" class="flex h-7 w-7 items-center justify-center rounded-full text-muted hover:bg-surface2">&times;</button>
        </div>
        <div id="ms-cust-sizes" class="mt-3 space-y-1.5"></div>
        <div id="ms-cust-addons" class="mt-3 space-y-1.5"></div>
        <div class="mt-4 flex items-center justify-between">
            <div class="flex items-center gap-2">
                <button type="button" id="ms-cust-minus" class="flex h-8 w-8 items-center justify-center rounded-full border border-line bg-surface2 font-bold">-</button>
                <span id="ms-cust-qty" class="w-6 text-center text-sm font-bold">1</span>
                <button type="button" id="ms-cust-plus" class="flex h-8 w-8 items-center justify-center rounded-full border border-line bg-surface2 font-bold">+</button>
            </div>
            <button type="button" id="ms-cust-add" class="rounded-xl bg-accent px-4 py-2 text-xs font-extrabold text-white">Add to order</button>
        </div>
    </div>
</div>

<script>
window.HIGOFFE_MENU_CATALOG = <?= json_encode($menu_catalog) ?>;
</script>
<script src="/includes/menu_sheet.js" defer></script>
