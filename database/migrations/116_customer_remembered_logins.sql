CREATE TABLE customer_remembered_logins (
    token_hash BINARY(32) PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    access_version BIGINT UNSIGNED NOT NULL,
    password_fingerprint BINARY(32) NOT NULL,
    expires_at DATETIME NOT NULL,
    KEY customer_remembered_login_expiry (expires_at),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
