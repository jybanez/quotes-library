CREATE TABLE IF NOT EXISTS catalog_releases (
    release_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    catalog_version BIGINT UNSIGNED NOT NULL UNIQUE,
    actor_id BIGINT UNSIGNED NOT NULL,
    request_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    country_code CHAR(2) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    language VARCHAR(12) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL,
    use_code ENUM('diary_offline_pack','diary_share_card') NOT NULL,
    environment ENUM('production','sandbox') NOT NULL,
    created_at DATETIME(6) NOT NULL,
    quote_count INT UNSIGNED NOT NULL,
    revocation_sequence BIGINT UNSIGNED NOT NULL,
    content_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    signing_key_id CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    pack LONGBLOB NOT NULL,
    manifest MEDIUMBLOB NOT NULL,
    UNIQUE KEY catalog_request (actor_id, request_id),
    INDEX catalog_scope (country_code, language, use_code, catalog_version),
    FOREIGN KEY (actor_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS catalog_release_quotes (
    release_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    quote_id BIGINT UNSIGNED NOT NULL,
    snapshot JSON NOT NULL,
    PRIMARY KEY (release_id, quote_id),
    INDEX catalog_quote_releases (quote_id, release_id),
    FOREIGN KEY (release_id) REFERENCES catalog_releases(release_id),
    FOREIGN KEY (quote_id) REFERENCES quotes(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS catalog_revocations (
    sequence BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    quote_id BIGINT UNSIGNED NOT NULL,
    actor_id BIGINT UNSIGNED NOT NULL,
    request_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    country_code CHAR(2) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    language VARCHAR(12) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL,
    use_code ENUM('diary_offline_pack','diary_share_card') NOT NULL,
    event_type ENUM('corrected','restricted','withdrawn') NOT NULL,
    source_review_version INT UNSIGNED NOT NULL,
    effective_at DATETIME(6) NOT NULL,
    reason TEXT NOT NULL,
    notice VARCHAR(500) NOT NULL,
    UNIQUE KEY revocation_request (actor_id, request_id),
    INDEX revocation_scope (country_code, language, use_code, sequence),
    INDEX revocation_quote (quote_id, country_code, language, use_code, event_type, sequence),
    FOREIGN KEY (quote_id) REFERENCES quotes(id),
    FOREIGN KEY (actor_id) REFERENCES users(id)
) ENGINE=InnoDB;
