<?php
declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS customer_password_resets (
        user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
        token_hash BINARY(32) NOT NULL UNIQUE,
        password_fingerprint BINARY(32) NOT NULL,
        requested_at DATETIME NOT NULL,
        expires_at DATETIME NOT NULL,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB");

    $db->exec("CREATE PROCEDURE reset_quotes_customer_password(
        IN supplied_token BINARY(32), IN replacement_hash VARCHAR(255))
        SQL SECURITY DEFINER
        MODIFIES SQL DATA
        BEGIN
            UPDATE users u
            JOIN customer_password_resets r ON r.user_id = u.id
            SET u.password_hash = replacement_hash, u.access_version = u.access_version + 1
            WHERE r.token_hash = supplied_token AND r.expires_at > UTC_TIMESTAMP()
                AND u.role = 'customer' AND u.active = TRUE
                AND r.password_fingerprint = UNHEX(SHA2(u.password_hash, 256));
            SELECT ROW_COUNT();
        END");
};
