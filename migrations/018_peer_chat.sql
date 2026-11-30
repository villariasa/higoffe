-- Customer-to-customer ("peer" / friends) direct messaging support
ALTER TABLE conversations
    ALTER COLUMN cafe_id DROP NOT NULL;

ALTER TABLE conversations
    ADD COLUMN IF NOT EXISTS peer_user_id INTEGER NULL REFERENCES users(user_id) ON DELETE CASCADE,
    ADD COLUMN IF NOT EXISTS conversation_type VARCHAR(20) NOT NULL DEFAULT 'cafe' CHECK (conversation_type IN ('cafe', 'peer'));

CREATE INDEX IF NOT EXISTS idx_conversations_peer ON conversations(peer_user_id);
