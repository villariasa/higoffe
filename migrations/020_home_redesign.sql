-- Home redesign & theme preferences:
-- 1. Persist each user's theme choice ('system', 'light', 'dark') across devices.
-- 2. Add post_saves for bookmarking posts from the feed.

ALTER TABLE users
    ADD COLUMN IF NOT EXISTS theme_pref VARCHAR(6) NOT NULL DEFAULT 'system'
    CHECK (theme_pref IN ('system', 'light', 'dark'));

CREATE TABLE IF NOT EXISTS post_saves (
    user_id    INTEGER NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
    post_id    INTEGER NOT NULL REFERENCES posts(post_id) ON DELETE CASCADE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    PRIMARY KEY (user_id, post_id)
);

CREATE INDEX IF NOT EXISTS idx_post_saves_post ON post_saves(post_id);
