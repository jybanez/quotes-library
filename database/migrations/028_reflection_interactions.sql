CREATE TABLE IF NOT EXISTS reflection_likes (
    reflection_id BINARY(16) NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (reflection_id, user_id),
    FOREIGN KEY (reflection_id) REFERENCES quote_reflections(public_id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reflection_replies (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reflection_id BINARY(16) NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    request_id BINARY(16) NOT NULL,
    body VARCHAR(500) NOT NULL,
    created_at DATETIME(6) NOT NULL,
    UNIQUE KEY reply_request (reflection_id, user_id, request_id),
    KEY reply_order (reflection_id, id),
    FOREIGN KEY (reflection_id) REFERENCES quote_reflections(public_id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
