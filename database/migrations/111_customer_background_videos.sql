ALTER TABLE customer_images
    MODIFY kind ENUM('background','icon','video') NOT NULL,
    MODIFY thumbnail_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    MODIFY thumbnail_size INT UNSIGNED NULL,
    MODIFY thumbnail_digest BINARY(32) NULL;
