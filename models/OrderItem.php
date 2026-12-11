<?php
require_once __DIR__ . '/../config/IdGenerator.php';

class OrderItem {
    private PDO $pdo;

    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
    }

    public function create(string $order_id, string $product_id, ?string $size_id, int $quantity, float $unit_price, float $line_total): string {
        $order_item_id = IdGenerator::ulid();
        $sql = "INSERT INTO order_items (order_item_id, order_id, product_id, size_id, quantity, unit_price, line_total)
                VALUES (:order_item_id, :order_id, :product_id, :size_id, :quantity, :unit_price, :line_total)";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            "order_item_id" => $order_item_id,
            "order_id"      => $order_id,
            "product_id"    => $product_id,
            "size_id"       => $size_id ?: null,
            "quantity"      => $quantity,
            "unit_price"    => $unit_price,
            "line_total"    => $line_total,
        ]);
        return $order_item_id;
    }

    public function getForOrder(string $order_id) {
        $sql = "SELECT oi.*, p.product_name, p.image_url AS product_image_url, ps.size_label
                FROM order_items oi
                JOIN products p ON oi.product_id = p.product_id
                LEFT JOIN product_sizes ps ON oi.size_id = ps.size_id
                WHERE oi.order_id = :order_id
                ORDER BY oi.order_item_id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["order_id" => $order_id]);
        return $stmt->fetchAll();
    }

    // order_item_addons doesn't get its own Model file (plan §3 doesn't
    // list one) — it's small enough to live here alongside the item it
    // belongs to, avoiding an extra class for a two-column join table.
    public function addAddon(string $order_item_id, string $addon_id, float $addon_price): void {
        $order_item_addon_id = IdGenerator::ulid();
        $sql = "INSERT INTO order_item_addons (order_item_addon_id, order_item_id, addon_id, addon_price)
                VALUES (:order_item_addon_id, :order_item_id, :addon_id, :addon_price)";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["order_item_addon_id" => $order_item_addon_id, "order_item_id" => $order_item_id, "addon_id" => $addon_id, "addon_price" => $addon_price]);
    }

    public function getAddonsForItem(string $order_item_id) {
        $sql = "SELECT oia.*, pa.addon_label
                FROM order_item_addons oia
                JOIN product_addons pa ON oia.addon_id = pa.addon_id
                WHERE oia.order_item_id = :order_item_id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["order_item_id" => $order_item_id]);
        return $stmt->fetchAll();
    }
}
