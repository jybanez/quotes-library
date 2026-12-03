CREATE TABLE IF NOT EXISTS rights_reviewers (
    user_id BIGINT UNSIGNED PRIMARY KEY,
    granted_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS quote_editorial_decisions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    quote_id BIGINT UNSIGNED NOT NULL,
    actor_id BIGINT UNSIGNED NOT NULL,
    source_review_version INT UNSIGNED NOT NULL,
    disposition ENUM('advance','hold','replace','approved','rejected','duplicate') NOT NULL,
    canonical_quote_id BIGINT UNSIGNED,
    reason TEXT NOT NULL,
    decided_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    INDEX editorial_latest (quote_id, id),
    INDEX editorial_canonical (canonical_quote_id, quote_id),
    FOREIGN KEY (quote_id) REFERENCES quotes(id),
    FOREIGN KEY (actor_id) REFERENCES users(id),
    FOREIGN KEY (canonical_quote_id) REFERENCES quotes(id),
    CHECK ((disposition = 'duplicate') = (canonical_quote_id IS NOT NULL))
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS quote_rights_decisions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    quote_id BIGINT UNSIGNED NOT NULL,
    actor_id BIGINT UNSIGNED NOT NULL,
    source_review_version INT UNSIGNED NOT NULL,
    country_code CHAR(2) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    use_code ENUM('diary_offline_pack','diary_share_card') NOT NULL,
    status ENUM('cleared','restricted','denied','withdrawn') NOT NULL,
    basis TEXT NOT NULL,
    evidence TEXT NOT NULL,
    restrictions TEXT NOT NULL,
    expires_on DATE,
    decided_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    INDEX rights_latest (quote_id, country_code, use_code, id),
    INDEX rights_scope (country_code, use_code, quote_id, id),
    FOREIGN KEY (quote_id) REFERENCES quotes(id),
    FOREIGN KEY (actor_id) REFERENCES users(id)
) ENGINE=InnoDB;
