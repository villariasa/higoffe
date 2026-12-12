<?php
require_once __DIR__ . '/../config/IdGenerator.php';

class ProductAddon {
    private PDO $pdo;

    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
    }

    public function getByProduct(string $product_id) {
        $sql = "SELECT * FROM product_addons WHERE product_id = :product_id ORDER BY addon_id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["product_id" => $product_id]);
        return $stmt->fetchAll();
    }

    /** Batch-load addons for multiple products, keyed by product_id. */
    public function getByProducts(array $product_ids): array {
        $ids = array_values(array_unique(array_filter(array_map('strval', $product_ids))));
        if (empty($ids)) return [];
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->pdo->prepare("SELECT * FROM product_addons WHERE product_id IN ({$placeholders}) ORDER BY addon_id");
        $stmt->execute($ids);
        $grouped = [];
        foreach ($stmt->fetchAll() as $row) {
            $grouped[(string) $row['product_id']][] = $row;
        }
        return $grouped;
    }

    public function getById(string $addon_id) {
        $sql = "SELECT * FROM product_addons WHERE addon_id = :addon_id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["addon_id" => $addon_id]);
        return $stmt->fetch();
    }

    public function create(string $product_id, string $addon_label, float $addon_price): string {
        $addon_id = IdGenerator::ulid();
        $sql = "INSERT INTO product_addons (addon_id, product_id, addon_label, addon_price)
                VALUES (:addon_id, :product_id, :addon_label, :addon_price)";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["addon_id" => $addon_id, "product_id" => $product_id, "addon_label" => $addon_label, "addon_price" => $addon_price]);
        return $addon_id;
    }

    public function delete(string $addon_id) {
        $sql = "DELETE FROM product_addons WHERE addon_id = :addon_id";
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute(["addon_id" => $addon_id]);
    }
}
