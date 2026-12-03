ALTER TABLE customer_collections
    ADD COLUMN cover_image_id BIGINT UNSIGNED NULL,
    ADD CONSTRAINT customer_collection_cover_image
        FOREIGN KEY (cover_image_id) REFERENCES customer_images(id) ON DELETE SET NULL;
