CREATE TABLE IF NOT EXISTS sources (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    canonical_url VARCHAR(2048) NOT NULL,
    url_sha256 BINARY(32) GENERATED ALWAYS AS (UNHEX(SHA2(canonical_url, 256))) STORED,
    work_id BIGINT UNSIGNED NULL,
    source_date VARCHAR(10) CHARACTER SET ascii COLLATE ascii_bin NULL,
    date_label VARCHAR(255) NULL,
    UNIQUE KEY sources_url_digest (url_sha256),
    CONSTRAINT sources_https_url CHECK (canonical_url LIKE 'https://%'),
    CONSTRAINT sources_date_format CHECK (source_date REGEXP '^[0-9]{4}(-[0-9]{2}-[0-9]{2})?$'),
    FOREIGN KEY (work_id) REFERENCES works(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS quote_sources (
    quote_id BIGINT UNSIGNED NOT NULL,
    source_id BIGINT UNSIGNED NOT NULL,
    matched_text_sha256 BINARY(32) NOT NULL,
    locator VARCHAR(255) NULL,
    evidence TEXT NOT NULL,
    status ENUM('pending', 'verified', 'rejected') NOT NULL DEFAULT 'pending',
    PRIMARY KEY (quote_id, source_id),
    FOREIGN KEY (quote_id) REFERENCES quotes(id) ON DELETE CASCADE,
    FOREIGN KEY (source_id) REFERENCES sources(id)
) ENGINE=InnoDB;
