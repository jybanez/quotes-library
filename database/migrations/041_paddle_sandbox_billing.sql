CREATE TABLE IF NOT EXISTS paddle_sandbox_accounts (
    user_id BIGINT UNSIGNED PRIMARY KEY,
    checkout_ref CHAR(64) CHARACTER SET ascii COLLATE ascii_bin UNIQUE,
    checkout_price CHAR(30) CHARACTER SET ascii COLLATE ascii_bin,
    checkout_expires_at DATETIME(6),
    subscription_id CHAR(30) CHARACTER SET ascii COLLATE ascii_bin UNIQUE,
    subscription_customer CHAR(30) CHARACTER SET ascii COLLATE ascii_bin,
    subscription_updated_at DATETIME(6),
    subscription_status VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin,
    plan ENUM('free','plus','pro') NOT NULL DEFAULT 'free',
    FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS paddle_sandbox_events (
    event_id CHAR(30) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    received_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    FOREIGN KEY (user_id) REFERENCES paddle_sandbox_accounts(user_id)
) ENGINE=InnoDB;
