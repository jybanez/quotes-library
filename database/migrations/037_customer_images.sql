CREATE TABLE customer_images (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    kind ENUM('background','icon') NOT NULL,
    name VARCHAR(255) NOT NULL,
    mime_type VARCHAR(24) NOT NULL,
    byte_size INT UNSIGNED NOT NULL,
    digest BINARY(32) NOT NULL,
    image LONGBLOB NOT NULL,
    thumbnail MEDIUMBLOB NOT NULL,
    UNIQUE KEY customer_image_content (user_id, kind, digest),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
