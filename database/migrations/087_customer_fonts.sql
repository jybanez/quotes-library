CREATE TABLE customer_fonts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(255) NOT NULL,
    mime_type VARCHAR(16) NOT NULL,
    byte_size INT UNSIGNED NOT NULL,
    digest BINARY(32) NOT NULL,
    storage_key CHAR(64) NOT NULL,
    UNIQUE KEY customer_font_content (user_id, digest),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
