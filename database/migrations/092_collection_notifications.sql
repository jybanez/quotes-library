ALTER TABLE customer_notifications
    MODIFY quote_id BIGINT UNSIGNED NULL,
    MODIFY kind ENUM('quote_reaction','reflection_reply','reflection_like',
        'collection_like','collection_comment','collection_quote_added') NOT NULL,
    ADD COLUMN collection_id BIGINT UNSIGNED NULL,
    ADD COLUMN collection_comment_id BIGINT UNSIGNED NULL,
    ADD UNIQUE KEY unique_collection_notice (recipient_id, actor_id, collection_id, kind, source_id),
    ADD FOREIGN KEY (collection_id) REFERENCES customer_collections(id) ON DELETE CASCADE,
    ADD FOREIGN KEY (collection_comment_id) REFERENCES public_collection_comments(id) ON DELETE CASCADE;
