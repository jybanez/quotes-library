CREATE TABLE IF NOT EXISTS discount_campaign_claims (
    environment ENUM('sandbox','live') NOT NULL,
    transaction_id CHAR(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    campaign_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    redeemed_at DATETIME(6) NOT NULL,
    PRIMARY KEY (environment, transaction_id),
    KEY discount_claim_members (campaign_id, environment, user_id, redeemed_at),
    FOREIGN KEY (campaign_id) REFERENCES discount_campaigns(id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
