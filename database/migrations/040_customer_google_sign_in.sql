CREATE TABLE IF NOT EXISTS customer_google_identities (
    google_subject VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL UNIQUE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS customer_google_flows (
    state_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    nonce CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    verifier CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    status ENUM('started', 'processing', 'ready', 'cancelled', 'failed') NOT NULL DEFAULT 'started',
    google_subject VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NULL,
    email VARCHAR(254) CHARACTER SET ascii COLLATE ascii_bin NULL,
    expires_at DATETIME NOT NULL,
    INDEX (expires_at)
) ENGINE=InnoDB;
