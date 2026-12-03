CREATE TABLE pending_customer_registrations (
    email VARCHAR(254) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    full_name VARCHAR(150) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    google_subject VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NULL,
    picture_url VARCHAR(2048) NULL,
    destination VARCHAR(1800) NOT NULL,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    sent_at DATETIME NOT NULL,
    expires_at DATETIME NOT NULL,
    INDEX (expires_at)
) ENGINE=InnoDB;

ALTER TABLE customer_google_flows
    ADD COLUMN mailbox_authoritative BOOLEAN NOT NULL DEFAULT FALSE;
