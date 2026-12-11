<?php
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/Cafe.php';
require_once __DIR__ . '/../models/Product.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_role('seller');

$product_id = trim((string) ($_POST['product_id'] ?? ''));

$pdo = (new Database())->connect();
$cafeModel = new Cafe($pdo);
$cafe = $cafeModel->getByOwner((string) $_SESSION['user_id']);

$productModel = new Product($pdo);
$product = $productModel->getById($product_id);

if ($cafe && $product && (string) $product['cafe_id'] === (string) $cafe['cafe_id']) {
    $productModel->delete($product_id);
}

header("Location: /menu/index.php");
exit;
