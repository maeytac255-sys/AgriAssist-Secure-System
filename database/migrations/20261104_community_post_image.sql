ALTER TABLE community_posts
    ADD COLUMN IF NOT EXISTS image_path VARCHAR(255);
