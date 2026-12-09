CREATE TABLE IF NOT EXISTS paddle_payment_link_transactions (
    transaction_id CHAR(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    environment ENUM('sandbox', 'live') NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    subscription_id CHAR(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    customer_id CHAR(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    PRIMARY KEY (transaction_id, environment),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
