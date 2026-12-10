CREATE TABLE IF NOT EXISTS discount_campaigns (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    label VARCHAR(120) NOT NULL,
    code VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    kind ENUM('percentage','flat') NOT NULL,
    amount VARCHAR(16) NOT NULL,
    currency CHAR(3) CHARACTER SET ascii NULL,
    offer_ids JSON NOT NULL,
    recurring BOOLEAN NOT NULL,
    recurring_intervals SMALLINT UNSIGNED NULL,
    starts_at DATETIME NOT NULL,
    expires_at DATETIME NULL,
    usage_limit INT UNSIGNED NULL,
    eligibility ENUM('anyone','first_paid','selected') NOT NULL,
    member_ids JSON NOT NULL,
    archived BOOLEAN NOT NULL DEFAULT FALSE,
    version INT UNSIGNED NOT NULL DEFAULT 1,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS discount_campaign_mappings (
    campaign_id BIGINT UNSIGNED NOT NULL,
    environment ENUM('sandbox','live') NOT NULL,
    discount_id CHAR(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    verified_version INT UNSIGNED NULL,
    provider_state VARCHAR(20) NOT NULL,
    times_used INT UNSIGNED NOT NULL DEFAULT 0,
    verified_at DATETIME NULL,
    PRIMARY KEY (campaign_id, environment),
    UNIQUE KEY discount_provider_mapping (environment, discount_id),
    FOREIGN KEY (campaign_id) REFERENCES discount_campaigns(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS discount_campaign_redemptions (
    campaign_id BIGINT UNSIGNED NOT NULL,
    environment ENUM('sandbox','live') NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    reference CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    discount_id CHAR(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    provider_price CHAR(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    provider_customer CHAR(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    transaction_id CHAR(30) CHARACTER SET ascii COLLATE ascii_bin NULL,
    state ENUM('reserved','redeemed','released') NOT NULL,
    PRIMARY KEY (campaign_id, environment, user_id),
    UNIQUE KEY discount_provider_transaction (environment, transaction_id),
    KEY discount_reservation_capacity (campaign_id, environment, state),
    FOREIGN KEY (campaign_id) REFERENCES discount_campaigns(id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
