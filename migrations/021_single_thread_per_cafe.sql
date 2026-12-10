-- Single persistent conversation per (customer, cafe) and per peer pair,
-- plus denormalized last_message_id for fast inbox previews and unread counts.

BEGIN;

-- 1. Merge duplicate cafe conversations into the oldest conversation_id per pair.
CREATE TEMP TABLE _conv_merge_map AS
SELECT c.conversation_id AS old_id,
       keep.keep_id      AS new_id
FROM conversations c
JOIN (
    SELECT customer_user_id, cafe_id, MIN(conversation_id) AS keep_id
    FROM conversations
    WHERE conversation_type = 'cafe' AND cafe_id IS NOT NULL
    GROUP BY customer_user_id, cafe_id
    HAVING COUNT(*) > 1
) keep
  ON c.customer_user_id = keep.customer_user_id
 AND c.cafe_id = keep.cafe_id
WHERE c.conversation_type = 'cafe'
  AND c.conversation_id <> keep.keep_id;

UPDATE messages m
SET conversation_id = map.new_id
FROM _conv_merge_map map
WHERE m.conversation_id = map.old_id;

UPDATE orders o
SET conversation_id = map.new_id
FROM _conv_merge_map map
WHERE o.conversation_id = map.old_id;

-- Avoid UNIQUE(conversation_id, customer_user_id) conflict on order_drafts
DELETE FROM order_drafts od
USING _conv_merge_map map
WHERE od.conversation_id = map.old_id
  AND EXISTS (
      SELECT 1 FROM order_drafts keep_od
      WHERE keep_od.conversation_id = map.new_id
        AND keep_od.customer_user_id = od.customer_user_id
  );

UPDATE order_drafts od
SET conversation_id = map.new_id
FROM _conv_merge_map map
WHERE od.conversation_id = map.old_id;

-- Carry over latest timestamps, read receipts, and status to the canonical row
UPDATE conversations c
SET last_message_at = GREATEST(c.last_message_at, agg.max_last_msg),
    customer_last_read_id = GREATEST(c.customer_last_read_id, agg.max_cust_read),
    seller_last_read_id   = GREATEST(c.seller_last_read_id, agg.max_sell_read),
    status = agg.latest_status,
    assigned_seller_user_id = COALESCE(agg.latest_seller, c.assigned_seller_user_id)
FROM (
    SELECT map.new_id,
           MAX(dup.last_message_at) AS max_last_msg,
           MAX(dup.customer_last_read_id) AS max_cust_read,
           MAX(dup.seller_last_read_id) AS max_sell_read,
           (ARRAY_AGG(dup.status ORDER BY dup.last_message_at DESC, dup.conversation_id DESC))[1] AS latest_status,
           (ARRAY_AGG(dup.assigned_seller_user_id ORDER BY dup.last_message_at DESC, dup.conversation_id DESC))[1] AS latest_seller
    FROM _conv_merge_map map
    JOIN conversations dup ON dup.conversation_id = map.old_id
    GROUP BY map.new_id
) agg
WHERE c.conversation_id = agg.new_id;

DELETE FROM conversations c
USING _conv_merge_map map
WHERE c.conversation_id = map.old_id;

DROP TABLE _conv_merge_map;

-- 2. Enforce uniqueness going forward
CREATE UNIQUE INDEX IF NOT EXISTS uq_conv_customer_cafe
    ON conversations(customer_user_id, cafe_id)
    WHERE conversation_type = 'cafe' AND cafe_id IS NOT NULL;

CREATE UNIQUE INDEX IF NOT EXISTS uq_conv_peer_pair
    ON conversations(LEAST(customer_user_id, peer_user_id), GREATEST(customer_user_id, peer_user_id))
    WHERE conversation_type = 'peer' AND peer_user_id IS NOT NULL;

-- 3. Denormalized last_message_id for instant inbox previews & unread checks
ALTER TABLE conversations
    ADD COLUMN IF NOT EXISTS last_message_id INTEGER NULL;

UPDATE conversations c
SET last_message_id = sub.max_mid
FROM (
    SELECT conversation_id, MAX(message_id) AS max_mid
    FROM messages
    WHERE is_deleted = FALSE
    GROUP BY conversation_id
) sub
WHERE c.conversation_id = sub.conversation_id
  AND (c.last_message_id IS NULL OR c.last_message_id < sub.max_mid);

COMMIT;
