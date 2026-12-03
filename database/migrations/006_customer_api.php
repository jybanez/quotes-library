<?php
declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS api_keys (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id BIGINT UNSIGNED NOT NULL,
        prefix CHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
        secret_hash BINARY(32) NOT NULL,
        label VARCHAR(100) NOT NULL,
        rate_limit_per_minute SMALLINT UNSIGNED NOT NULL DEFAULT 60 CHECK (rate_limit_per_minute > 0),
        expires_on DATE NULL,
        created_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        revoked_at DATETIME(6) NULL,
        INDEX api_key_owner (user_id, id),
        FOREIGN KEY (user_id) REFERENCES users(id)
    ) ENGINE=InnoDB");
    $db->exec("CREATE TABLE IF NOT EXISTS api_key_events (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        key_id BIGINT UNSIGNED NOT NULL,
        actor_id BIGINT UNSIGNED NOT NULL,
        action ENUM('created','revoked') NOT NULL,
        created_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        FOREIGN KEY (key_id) REFERENCES api_keys(id),
        FOREIGN KEY (actor_id) REFERENCES users(id)
    ) ENGINE=InnoDB");
    $db->exec("CREATE TABLE IF NOT EXISTS api_key_windows (
        key_id BIGINT UNSIGNED PRIMARY KEY,
        window_start BIGINT UNSIGNED NOT NULL,
        hits INT UNSIGNED NOT NULL,
        FOREIGN KEY (key_id) REFERENCES api_keys(id)
    ) ENGINE=InnoDB");

    $environment = str_starts_with((string) $db->query('SELECT DATABASE()')->fetchColumn(), 'wizaya_quotes_sandbox_')
        ? 'sandbox' : 'production';
    $present = $db->query("SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE()
        AND table_name = 'catalog_revocations' AND column_name = 'environment'")->fetchColumn();
    if (!$present) {
        $db->exec("ALTER TABLE catalog_revocations
            ADD COLUMN environment ENUM('production','sandbox') NOT NULL DEFAULT '$environment',
            ADD INDEX revocation_channel (environment, country_code, language, use_code, sequence)");
    }
};
