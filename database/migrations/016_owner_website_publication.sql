CREATE TABLE IF NOT EXISTS website_owner_approvals (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    quote_id BIGINT UNSIGNED NOT NULL,
    register_revision VARCHAR(160) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    authorization_message_id BIGINT UNSIGNED NOT NULL,
    input_sha256 BINARY(32) NOT NULL,
    intake_text_sha256 BINARY(32) NOT NULL,
    approved_text TEXT NOT NULL,
    display_attribution VARCHAR(255) NOT NULL,
    author_id BIGINT UNSIGNED NOT NULL,
    work_id BIGINT UNSIGNED NOT NULL,
    source_id BIGINT UNSIGNED NOT NULL,
    source_title VARCHAR(255) NOT NULL,
    source_url VARCHAR(2048) NOT NULL,
    source_date VARCHAR(10) CHARACTER SET ascii COLLATE ascii_bin NULL,
    date_label VARCHAR(255) NULL,
    translator VARCHAR(255) NULL,
    evidence JSON NOT NULL,
    recorded_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY website_owner_register_quote (quote_id, register_revision, authorization_message_id),
    FOREIGN KEY (quote_id) REFERENCES quotes(id),
    FOREIGN KEY (author_id) REFERENCES authors(id),
    FOREIGN KEY (work_id) REFERENCES works(id),
    FOREIGN KEY (source_id) REFERENCES sources(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS website_owner_publication_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    quote_id BIGINT UNSIGNED NOT NULL,
    approval_id BIGINT UNSIGNED NOT NULL,
    operation ENUM('publish','unlist') NOT NULL,
    actor VARCHAR(255) NOT NULL,
    occurred_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY website_owner_approval_event (approval_id, operation),
    KEY website_owner_latest (quote_id,id),
    FOREIGN KEY (quote_id) REFERENCES quotes(id),
    FOREIGN KEY (approval_id) REFERENCES website_owner_approvals(id)
) ENGINE=InnoDB;
