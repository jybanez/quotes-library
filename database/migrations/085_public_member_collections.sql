ALTER TABLE customer_collections
    ADD COLUMN description VARCHAR(500) NULL,
    ADD COLUMN published_at DATETIME(6) NULL,
    ADD KEY public_collection_recency (published_at DESC, id DESC),
    ADD KEY member_collection_recency (user_id, published_at DESC, id DESC);

CREATE TABLE public_member_profiles (
    user_id BIGINT UNSIGNED PRIMARY KEY,
    handle VARCHAR(30) CHARACTER SET ascii COLLATE ascii_general_ci NULL,
    profile_enabled BOOLEAN NOT NULL DEFAULT FALSE,
    bio VARCHAR(280) NULL,
    pinned_collection_id BIGINT UNSIGNED NULL,
    UNIQUE KEY public_member_handle (handle),
    CHECK (NOT profile_enabled OR handle IS NOT NULL),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (pinned_collection_id) REFERENCES customer_collections(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE public_collection_likes (
    collection_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    liked_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (collection_id, user_id),
    KEY collection_likes_recency (liked_at, collection_id),
    FOREIGN KEY (collection_id) REFERENCES customer_collections(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
