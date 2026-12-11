<?php
require_once __DIR__ . '/../config/IdGenerator.php';

class OrderEvent {
    private PDO $pdo;

    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
    }

    public function log(string $order_id, string $event_type, ?string $actor_user_id = null): void {
        $event_id = IdGenerator::transactional($this->pdo, 'order_events', 'event_id', 'EVT');
        $stmt = $this->pdo->prepare(
            "INSERT INTO order_events (event_id, order_id, event_type, actor_user_id)
             VALUES (:event_id, :order_id, :event_type, :actor_user_id)"
        );
        $stmt->execute([
            'event_id'      => $event_id,
            'order_id'      => $order_id,
            'event_type'    => $event_type,
            'actor_user_id' => $actor_user_id,
        ]);
    }

    /**
     * Returns an associative map [event_type => latest created_at] for one order.
     */
    public function getMapForOrder(string $order_id): array {
        $stmt = $this->pdo->prepare(
            "SELECT event_type, MAX(created_at) AS created_at
             FROM order_events
             WHERE order_id = :order_id
             GROUP BY event_type"
        );
        $stmt->execute(['order_id' => $order_id]);
        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[$row['event_type']] = $row['created_at'];
        }
        return $map;
    }
}
