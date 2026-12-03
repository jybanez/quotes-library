ALTER TABLE customer_collection_quotes
    ADD COLUMN sort_position BIGINT UNSIGNED NULL AFTER added_at;
