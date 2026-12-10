<?php
class OrderEvent {
    private PDO $pdo;

    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
    }

    public function log(int $order_id, string $event_type, ?int $actor_user_id = null): void {
        $stmt = $this->pdo->prepare(
            "INSERT INTO order_events (order_id, event_type, actor_user_id)
             VALUES (:order_id, :event_type, :actor_user_id)"
        );
        $stmt->execute([
            'order_id'      => $order_id,
            'event_type'    => $event_type,
            'actor_user_id' => $actor_user_id,
        ]);
    }

    /**
     * Returns an associative map [event_type => latest created_at] for one order.
     */
    public function getMapForOrder(int $order_id): array {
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
