-- Per-step order event timeline for the in-chat Order Panel checklist.
CREATE TABLE IF NOT EXISTS order_events (
    event_id      SERIAL PRIMARY KEY,
    order_id      INTEGER NOT NULL REFERENCES orders(order_id) ON DELETE CASCADE,
    event_type    VARCHAR(40) NOT NULL,
    actor_user_id INTEGER NULL REFERENCES users(user_id) ON DELETE SET NULL,
    created_at    TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_order_events_order ON order_events(order_id);

-- Back-fill initial 'created' event for existing orders that don't have one yet
INSERT INTO order_events (order_id, event_type, actor_user_id, created_at)
SELECT o.order_id, 'created', o.customer_user_id, o.created_at
FROM orders o
WHERE NOT EXISTS (
    SELECT 1 FROM order_events oe
    WHERE oe.order_id = o.order_id AND oe.event_type = 'created'
);
