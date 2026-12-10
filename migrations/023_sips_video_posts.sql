-- Moments + Sips (15s video) + Daily Brew tags
ALTER TABLE posts
    ADD COLUMN IF NOT EXISTS post_type VARCHAR(10) NOT NULL DEFAULT 'moment'
        CHECK (post_type IN ('moment', 'sip')),
    ADD COLUMN IF NOT EXISTS video_url VARCHAR(255) NULL,
    ADD COLUMN IF NOT EXISTS video_duration SMALLINT NULL,
    ADD COLUMN IF NOT EXISTS brew_tag VARCHAR(40) NULL;

CREATE INDEX IF NOT EXISTS idx_posts_type_created ON posts(post_type, created_at DESC);
