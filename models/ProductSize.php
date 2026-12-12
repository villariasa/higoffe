<?php
require_once __DIR__ . '/../config/IdGenerator.php';

class ProductSize {
    private PDO $pdo;

    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
    }

    public function getByProduct(string $product_id) {
        $sql = "SELECT * FROM product_sizes WHERE product_id = :product_id ORDER BY size_id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["product_id" => $product_id]);
        return $stmt->fetchAll();
    }

    /** Batch-load sizes for multiple products, keyed by product_id. */
    public function getByProducts(array $product_ids): array {
        $ids = array_values(array_unique(array_filter(array_map('strval', $product_ids))));
        if (empty($ids)) return [];
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->pdo->prepare("SELECT * FROM product_sizes WHERE product_id IN ({$placeholders}) ORDER BY size_id");
        $stmt->execute($ids);
        $grouped = [];
        foreach ($stmt->fetchAll() as $row) {
            $grouped[(string) $row['product_id']][] = $row;
        }
        return $grouped;
    }

    public function getById(string $size_id) {
        $sql = "SELECT * FROM product_sizes WHERE size_id = :size_id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["size_id" => $size_id]);
        return $stmt->fetch();
    }

    public function create(string $product_id, string $size_label, float $price_addon): string {
        $size_id = IdGenerator::ulid();
        $sql = "INSERT INTO product_sizes (size_id, product_id, size_label, price_addon)
                VALUES (:size_id, :product_id, :size_label, :price_addon)";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["size_id" => $size_id, "product_id" => $product_id, "size_label" => $size_label, "price_addon" => $price_addon]);
        return $size_id;
    }

    public function delete(string $size_id) {
        $sql = "DELETE FROM product_sizes WHERE size_id = :size_id";
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute(["size_id" => $size_id]);
    }
}
