<?php
require_once __DIR__ . '/../config/IdGenerator.php';
require_once __DIR__ . '/OrderEvent.php';
require_once __DIR__ . '/OrderItem.php';

class Order {
    private PDO $pdo;

    // Allowed status transitions — see plan §5. Enforced in PHP before the
    // DB is touched, then enforced again by the DB-side WHERE guard below
    // so a stale/duplicate click from two devices can't double-advance.
    private array $allowedTransitions = [
        'Pending'          => ['Confirmed', 'Cancelled'],
        'Confirmed'        => ['Preparing', 'Cancelled'],
        'Preparing'        => ['Ready for Pickup', 'Out for Delivery'],
        'Out for Delivery' => ['Completed'],
        'Ready for Pickup' => ['Completed'],
    ];

    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
    }

    public function getById(string $order_id) {
        $sql = "SELECT o.*, os.status_label
                FROM orders o
                JOIN order_statuses os ON o.status_id = os.status_id
                WHERE o.order_id = :order_id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["order_id" => $order_id]);
        return $stmt->fetch();
    }

    public function create(string $conversation_id, string $customer_user_id, string $cafe_id, string $fulfillment_type, string $delivery_address, float $subtotal, float $additional_charges): string {
        $total_amount = $subtotal + $additional_charges;
        $order_id = IdGenerator::transactional($this->pdo, 'orders', 'order_id', 'ORD');
        $sql = "INSERT INTO orders (order_id, conversation_id, customer_user_id, cafe_id, status_id, fulfillment_type, delivery_address, subtotal, additional_charges, total_amount)
                VALUES (:order_id, :conversation_id, :customer_user_id, :cafe_id,
                        (SELECT status_id FROM order_statuses WHERE status_label = 'Pending'),
                        :fulfillment_type, :delivery_address, :subtotal, :additional_charges, :total_amount)";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            "order_id"           => $order_id,
            "conversation_id"    => $conversation_id,
            "customer_user_id"   => $customer_user_id,
            "cafe_id"            => $cafe_id,
            "fulfillment_type"   => $fulfillment_type,
            "delivery_address"   => $delivery_address,
            "subtotal"           => $subtotal,
            "additional_charges" => $additional_charges,
            "total_amount"       => $total_amount,
        ]);
        (new OrderEvent($this->pdo))->log($order_id, 'created', $customer_user_id);
        return $order_id;
    }

    public function getForSellerByStatus(string $cafe_id, string $status_label) {
        $sql = "SELECT o.*, u.full_name AS customer_name, u.avatar_url AS customer_avatar_url
                FROM orders o
                JOIN order_statuses os ON o.status_id = os.status_id
                JOIN users u ON o.customer_user_id = u.user_id
                WHERE o.cafe_id = :cafe_id AND os.status_label = :status_label
                ORDER BY o.created_at ASC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["cafe_id" => $cafe_id, "status_label" => $status_label]);
        return $stmt->fetchAll();
    }

    public function getForCustomer(string $customer_user_id) {
        $sql = "SELECT o.*, os.status_label, c.cafe_name
                FROM orders o
                JOIN order_statuses os ON o.status_id = os.status_id
                JOIN cafes c ON o.cafe_id = c.cafe_id
                WHERE o.customer_user_id = :customer_user_id
                ORDER BY o.created_at DESC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["customer_user_id" => $customer_user_id]);
        return $stmt->fetchAll();
    }

    // Guarded atomic transition. Returns false if the transition is
    // illegal, or if the order's status already moved on since the
    // caller last read it (rowCount() === 0) — see plan §5 / §8 scenario 2.
    public function transition(string $order_id, string $from_label, string $to_label, ?string $actor_user_id = null): bool {
        if (!in_array($to_label, $this->allowedTransitions[$from_label] ?? [], true)) {
            return false;
        }
        $sql = "UPDATE orders o
                SET status_id = (SELECT status_id FROM order_statuses WHERE status_label = :to_label),
                    updated_at = NOW()
                WHERE o.order_id = :order_id
                  AND o.status_id = (SELECT status_id FROM order_statuses WHERE status_label = :from_label)";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["to_label" => $to_label, "from_label" => $from_label, "order_id" => $order_id]);
        if ($stmt->rowCount() === 1) {
            (new OrderEvent($this->pdo))->log($order_id, 'status:' . $to_label, $actor_user_id);
            return true;
        }
        return false;
    }

    public function getAllowedNextStatuses(string $from_label, ?string $fulfillment_type = null): array {
        $next = $this->allowedTransitions[$from_label] ?? [];
        if ($from_label === 'Preparing' && $fulfillment_type !== null) {
            $target = $fulfillment_type === 'delivery' ? 'Out for Delivery' : 'Ready for Pickup';
            return array_values(array_filter($next, fn($s) => $s === $target));
        }
        return $next;
    }

    // Manual payment-proof flow (stand-in for real online payment, which
    // was explicitly out of scope). Both steps are guarded atomic updates,
    // same pattern as transition() — a stale double-submit can't double-apply.
    public function submitPaymentProof(string $order_id, string $proof_url, ?string $actor_user_id = null): bool {
        $sql = "UPDATE orders
                SET payment_status = 'proof_submitted', payment_proof_url = :proof_url, updated_at = NOW()
                WHERE order_id = :order_id AND payment_status = 'unpaid'";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["proof_url" => $proof_url, "order_id" => $order_id]);
        if ($stmt->rowCount() === 1) {
            (new OrderEvent($this->pdo))->log($order_id, 'payment:proof_submitted', $actor_user_id);
            return true;
        }
        return false;
    }

    public function confirmPayment(string $order_id, ?string $actor_user_id = null): bool {
        $sql = "UPDATE orders
                SET payment_status = 'confirmed', updated_at = NOW()
                WHERE order_id = :order_id AND payment_status = 'proof_submitted'";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["order_id" => $order_id]);
        if ($stmt->rowCount() === 1) {
            (new OrderEvent($this->pdo))->log($order_id, 'payment:confirmed', $actor_user_id);
            return true;
        }
        return false;
    }

    public function confirmOnlinePayment(string $order_id, ?string $actor_user_id = null): bool {
        $sql = "UPDATE orders
                SET payment_status = 'confirmed', updated_at = NOW()
                WHERE order_id = :order_id AND payment_status IN ('unpaid', 'proof_submitted')";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["order_id" => $order_id]);
        if ($stmt->rowCount() === 1) {
            (new OrderEvent($this->pdo))->log($order_id, 'payment:confirmed', $actor_user_id);
            return true;
        }
        return false;
    }

    // Seller-facing mini summary (queue dashboard): completed orders +
    // revenue for ONE café over the last N days.
    public function getCafeSalesSummary(string $cafe_id, int $days = 7): array {
        $sql = "SELECT COUNT(*) AS order_count, COALESCE(SUM(total_amount), 0) AS total_revenue
                FROM orders o
                JOIN order_statuses os ON o.status_id = os.status_id
                WHERE o.cafe_id = :cafe_id
                  AND os.status_label = 'Completed'
                  AND o.created_at >= NOW() - (:days || ' days')::interval";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["cafe_id" => $cafe_id, "days" => $days]);
        return $stmt->fetch() ?: ["order_count" => 0, "total_revenue" => 0];
    }

    // --- Admin sales report (plain SQL aggregates, no new tables) ---

    public function getSalesSummary(string $start_date, string $end_date): array {
        $sql = "SELECT
                    COUNT(*) AS order_count,
                    COALESCE(SUM(total_amount), 0) AS total_revenue
                FROM orders
                WHERE created_at >= :start_date AND created_at < :end_date
                  AND status_id = (SELECT status_id FROM order_statuses WHERE status_label = 'Completed')";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["start_date" => $start_date, "end_date" => $end_date]);
        return $stmt->fetch() ?: ["order_count" => 0, "total_revenue" => 0];
    }

    public function getOrderCountsByStatus(string $start_date, string $end_date): array {
        $sql = "SELECT os.status_label, COUNT(o.order_id) AS order_count
                FROM order_statuses os
                LEFT JOIN orders o ON o.status_id = os.status_id
                    AND o.created_at >= :start_date AND o.created_at < :end_date
                GROUP BY os.status_id, os.status_label
                ORDER BY os.status_id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["start_date" => $start_date, "end_date" => $end_date]);
        return $stmt->fetchAll();
    }

    public function getTopProducts(string $start_date, string $end_date, int $limit = 5): array {
        $sql = "SELECT p.product_name, SUM(oi.quantity) AS total_quantity, SUM(oi.line_total) AS total_revenue
                FROM order_items oi
                JOIN orders o ON oi.order_id = o.order_id
                JOIN products p ON oi.product_id = p.product_id
                WHERE o.created_at >= :start_date AND o.created_at < :end_date
                  AND o.status_id = (SELECT status_id FROM order_statuses WHERE status_label = 'Completed')
                GROUP BY p.product_name
                ORDER BY total_quantity DESC
                LIMIT :limit";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(":start_date", $start_date);
        $stmt->bindValue(":end_date", $end_date);
        $stmt->bindValue(":limit", $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    // Admin counts dashboard
    public function countAll(): int {
        return (int) $this->pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn();
    }

    public function sumRevenueThisWeek(): float {
        $sql = "SELECT COALESCE(SUM(total_amount), 0) FROM orders
                WHERE created_at >= NOW() - INTERVAL '7 days'
                  AND status_id = (SELECT status_id FROM order_statuses WHERE status_label = 'Completed')";
        return (float) $this->pdo->query($sql)->fetchColumn();
    }

    // Returns the most recent non-terminal order for a conversation (for the
    // seller's chat header badge — shows order status while chatting).
    public function getActiveForConversation(string $conversation_id) {
        $sql = "SELECT o.order_id, os.status_label, o.total_amount, o.payment_status
                FROM orders o
                JOIN order_statuses os ON o.status_id = os.status_id
                WHERE o.conversation_id = :conversation_id
                  AND os.status_label NOT IN ('Completed', 'Cancelled')
                ORDER BY o.created_at DESC
                LIMIT 1";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(["conversation_id" => $conversation_id]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Batch-load full order details (items, addons, events) for multiple orders
     * in at most 4 flat queries, eliminating N+1 round-trips in chat threads.
     */
    public function getWithItemsBatch(array $order_ids): array {
        $ids = array_values(array_unique(array_filter(array_map(static fn ($id) => trim((string) $id), $order_ids), static fn ($id) => $id !== '')));
        if (empty($ids)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $ordStmt = $this->pdo->prepare(
            "SELECT o.*, os.status_label
             FROM orders o
             JOIN order_statuses os ON o.status_id = os.status_id
             WHERE o.order_id IN ($placeholders)"
        );
        $ordStmt->execute($ids);
        $orders = [];
        foreach ($ordStmt->fetchAll() as $row) {
            $oid = (string) $row['order_id'];
            $row['items'] = [];
            $row['events'] = [];
            $orders[$oid] = $row;
        }
        if (empty($orders)) {
            return [];
        }

        $itemStmt = $this->pdo->prepare(
            "SELECT oi.*, p.product_name, p.image_url AS product_image_url, ps.size_label
             FROM order_items oi
             JOIN products p ON oi.product_id = p.product_id
             LEFT JOIN product_sizes ps ON oi.size_id = ps.size_id
             WHERE oi.order_id IN ($placeholders)
             ORDER BY oi.order_item_id"
        );
        $itemStmt->execute($ids);
        $itemsById = [];
        $itemOrderMap = [];
        foreach ($itemStmt->fetchAll() as $it) {
            $itid = (string) $it['order_item_id'];
            $it['addons'] = [];
            $itemsById[$itid] = $it;
            $itemOrderMap[$itid] = (string) $it['order_id'];
        }

        if (!empty($itemsById)) {
            $itemIds = array_keys($itemsById);
            $itemPh = implode(',', array_fill(0, count($itemIds), '?'));
            $addonStmt = $this->pdo->prepare(
                "SELECT oia.*, pa.addon_label
                 FROM order_item_addons oia
                 JOIN product_addons pa ON oia.addon_id = pa.addon_id
                 WHERE oia.order_item_id IN ($itemPh)"
            );
            $addonStmt->execute($itemIds);
            foreach ($addonStmt->fetchAll() as $ad) {
                $itid = (string) $ad['order_item_id'];
                if (isset($itemsById[$itid])) {
                    $itemsById[$itid]['addons'][] = $ad;
                }
            }
            foreach ($itemsById as $itid => $it) {
                $oid = $itemOrderMap[$itid];
                if (isset($orders[$oid])) {
                    $orders[$oid]['items'][] = $it;
                }
            }
        }

        $evStmt = $this->pdo->prepare(
            "SELECT order_id, event_type, MAX(created_at) AS created_at
             FROM order_events
             WHERE order_id IN ($placeholders)
             GROUP BY order_id, event_type"
        );
        $evStmt->execute($ids);
        foreach ($evStmt->fetchAll() as $ev) {
            $oid = (string) $ev['order_id'];
            if (isset($orders[$oid])) {
                $orders[$oid]['events'][$ev['event_type']] = $ev['created_at'];
            }
        }

        return $orders;
    }

    /**
     * Full order details with items, addons, and event timeline map.
     */
    public function getWithItems(string $order_id): ?array {
        $batch = $this->getWithItemsBatch([$order_id]);
        return $batch[$order_id] ?? null;
    }

    public function getPastForConversation(string $conversation_id, string $exclude_order_id = '', int $limit = 5): array {
        $sql = "SELECT o.order_id, o.total_amount, o.payment_status, o.fulfillment_type, o.created_at, os.status_label
                FROM orders o
                JOIN order_statuses os ON o.status_id = os.status_id
                WHERE o.conversation_id = :conversation_id
                  AND o.order_id != :exclude_id
                ORDER BY o.created_at DESC
                LIMIT :limit";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':conversation_id', $conversation_id);
        $stmt->bindValue(':exclude_id', $exclude_order_id);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function getActiveForCustomerRail(string $customer_user_id): array {
        $sql = "SELECT o.order_id, o.conversation_id, o.total_amount, o.payment_status, o.created_at,
                       os.status_label, c.cafe_id, c.cafe_name, c.logo_url
                FROM orders o
                JOIN order_statuses os ON o.status_id = os.status_id
                JOIN cafes c ON o.cafe_id = c.cafe_id
                WHERE o.customer_user_id = :customer_user_id
                  AND os.status_label NOT IN ('Completed', 'Cancelled')
                ORDER BY o.updated_at DESC, o.created_at DESC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['customer_user_id' => $customer_user_id]);
        return $stmt->fetchAll();
    }

    public function getRecentPaidForCafe(string $cafe_id, int $limit = 5): array {
        $sql = "SELECT o.order_id, o.total_amount, o.updated_at, u.full_name AS customer_name,
                       (SELECT COUNT(*) FROM order_items oi WHERE oi.order_id = o.order_id) AS item_count
                FROM orders o
                JOIN users u ON o.customer_user_id = u.user_id
                WHERE o.cafe_id = :cafe_id
                  AND o.payment_status = 'confirmed'
                ORDER BY o.updated_at DESC
                LIMIT :limit";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':cafe_id', $cafe_id);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function countCustomerOrdersAtCafe(string $customer_user_id, string $cafe_id): int {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM orders WHERE customer_user_id = :c AND cafe_id = :cafe"
        );
        $stmt->execute(['c' => $customer_user_id, 'cafe' => $cafe_id]);
        return (int) $stmt->fetchColumn();
    }
}
