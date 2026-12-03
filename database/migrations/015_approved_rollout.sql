CREATE TABLE IF NOT EXISTS approved_quote_staging (
    quote_id BIGINT UNSIGNED NOT NULL,
    register_revision VARCHAR(160) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    approved_text_sha256 BINARY(32) NOT NULL,
    record_sha256 BINARY(32) NOT NULL,
    expected_review_version INT UNSIGNED NOT NULL,
    author_id BIGINT UNSIGNED NOT NULL,
    work_id BIGINT UNSIGNED NOT NULL,
    source_id BIGINT UNSIGNED NULL,
    display_attribution VARCHAR(255) NOT NULL,
    state ENUM('staged','wording_hold','source_hold') NOT NULL,
    evidence JSON NOT NULL,
    PRIMARY KEY (quote_id, register_revision),
    FOREIGN KEY (quote_id) REFERENCES quotes(id),
    FOREIGN KEY (author_id) REFERENCES authors(id),
    FOREIGN KEY (work_id) REFERENCES works(id),
    FOREIGN KEY (source_id) REFERENCES sources(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS daily_rotation_exclusions (
    candidate_id VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    register_revision VARCHAR(160) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    decision_date DATE NOT NULL,
    record_sha256 BINARY(32) NOT NULL,
    evidence JSON NOT NULL,
    PRIMARY KEY (candidate_id, register_revision)
) ENGINE=InnoDB;
