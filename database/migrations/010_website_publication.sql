CREATE TABLE IF NOT EXISTS website_publication_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    quote_id BIGINT UNSIGNED NOT NULL,
    country_code CHAR(2) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    actor_id BIGINT UNSIGNED NOT NULL,
    source_review_version INT UNSIGNED NOT NULL,
    request_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    operation ENUM('publish','unlist') NOT NULL,
    reason VARCHAR(500),
    occurred_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY website_publication_request (actor_id, request_id),
    INDEX website_publication_history (quote_id, country_code, id),
    FOREIGN KEY (quote_id) REFERENCES quotes(id),
    FOREIGN KEY (actor_id) REFERENCES users(id)
) ENGINE=InnoDB;
