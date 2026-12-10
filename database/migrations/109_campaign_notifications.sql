ALTER TABLE customer_notifications
    MODIFY actor_id BIGINT UNSIGNED NULL,
    MODIFY kind ENUM('quote_reaction','reflection_reply','reflection_like',
        'collection_like','collection_comment','collection_quote_added',
        'complimentary_campaign','discount_campaign') NOT NULL,
    ADD COLUMN campaign_id BIGINT UNSIGNED NULL,
    ADD UNIQUE KEY unique_campaign_notice (recipient_id, campaign_id),
    ADD FOREIGN KEY (campaign_id) REFERENCES discount_campaigns(id) ON DELETE CASCADE;
