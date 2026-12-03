CREATE TABLE customer_music (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    position INT UNSIGNED NOT NULL,
    name VARCHAR(255) NOT NULL,
    byte_size INT UNSIGNED NOT NULL,
    digest BINARY(32) NOT NULL,
    audio LONGBLOB NOT NULL,
    UNIQUE KEY customer_music_content (user_id, digest),
    KEY customer_music_order (user_id, position, id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
