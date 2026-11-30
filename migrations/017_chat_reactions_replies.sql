-- Chat reactions, replies, and soft-delete support
ALTER TABLE messages
    ADD COLUMN IF NOT EXISTS reply_to_message_id INTEGER NULL REFERENCES messages(message_id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS is_deleted BOOLEAN NOT NULL DEFAULT FALSE;

CREATE TABLE IF NOT EXISTS message_reactions (
    reaction_id   INTEGER PRIMARY KEY,
    message_id    INTEGER NOT NULL REFERENCES messages(message_id) ON DELETE CASCADE,
    user_id       INTEGER NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
    reaction_type VARCHAR(16) NOT NULL CHECK (reaction_type IN ('like','love','laugh','wow','sad','thanks')),
    created_at    TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE (message_id, user_id)
);

CREATE INDEX IF NOT EXISTS idx_message_reactions_msg ON message_reactions(message_id);
CREATE SEQUENCE IF NOT EXISTS message_reactions_reaction_id_seq;
ALTER TABLE message_reactions ALTER COLUMN reaction_id SET DEFAULT nextval('message_reactions_reaction_id_seq');
