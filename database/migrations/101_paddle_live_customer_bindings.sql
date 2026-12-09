CREATE TABLE paddle_live_customer_bindings (
    user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    customer_id CHAR(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
