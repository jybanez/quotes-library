CREATE TABLE IF NOT EXISTS paddle_live_accounts (
    user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    checkout_transaction CHAR(30) CHARACTER SET ascii COLLATE ascii_bin UNIQUE,
    checkout_ref CHAR(64) CHARACTER SET ascii COLLATE ascii_bin UNIQUE,
    checkout_offer_id BIGINT UNSIGNED,
    subscription_id CHAR(30) CHARACTER SET ascii COLLATE ascii_bin UNIQUE,
    subscription_customer CHAR(30) CHARACTER SET ascii COLLATE ascii_bin UNIQUE,
    subscription_status VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin,
    subscription_updated_at DATETIME(6),
    last_event_occurred_at DATETIME(6),
    plan_offer_id BIGINT UNSIGNED,
    base_storage_gb INT UNSIGNED NOT NULL DEFAULT 0,
    additional_storage_gb INT UNSIGNED NOT NULL DEFAULT 0,
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (checkout_offer_id) REFERENCES commerce_offers(id),
    FOREIGN KEY (plan_offer_id) REFERENCES commerce_offers(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS paddle_live_applied_events (
    event_id CHAR(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    event_type VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    occurred_at DATETIME(6) NOT NULL,
    outcome ENUM('applied','stale') NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    applied_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    FOREIGN KEY (user_id) REFERENCES paddle_live_accounts(user_id)
) ENGINE=InnoDB;
