<?php
declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS commerce_products (
        code VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
        kind ENUM('subscription', 'addon') NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB");
    $db->exec("CREATE TABLE IF NOT EXISTS commerce_product_versions (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        product_code VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        state ENUM('current', 'draft') NOT NULL,
        label VARCHAR(100) NOT NULL,
        monthly_usd_cents INT UNSIGNED NULL,
        storage_gb INT UNSIGNED NOT NULL,
        actor_id BIGINT UNSIGNED NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX (product_code, state, id),
        FOREIGN KEY (product_code) REFERENCES commerce_products(code),
        FOREIGN KEY (actor_id) REFERENCES users(id)
    ) ENGINE=InnoDB");
    $configPath = dirname(__DIR__, 2) . '/config/local.php';
    $settings = is_file($configPath) ? require $configPath : [];
    $pricing = $settings['customer_area']['pricing'] ?? [];
    $prices = ($pricing['approved'] ?? false) === true ? ($pricing['monthly_usd_cents'] ?? []) : [];
    $insert = $db->prepare('INSERT IGNORE INTO commerce_products (code, kind) VALUES (?, ?)');
    $seed = $db->prepare("INSERT INTO commerce_product_versions (product_code, state, label, monthly_usd_cents, storage_gb)
        SELECT ?, 'current', ?, ?, ? WHERE NOT EXISTS (SELECT 1 FROM commerce_product_versions WHERE product_code = ? AND state = 'current')");
    foreach (['free' => ['subscription', 'Free', 0], 'plus' => ['subscription', 'Plus', 1],
        'pro' => ['subscription', 'Pro', 5], 'extra_storage' => ['addon', 'Extra Storage', 5]] as $code => [$kind, $label, $gb]) {
        $cents = $code === 'free' ? 0 : ($prices[$code] ?? null);
        $insert->execute([$code, $kind]);
        $seed->execute([$code, $label, is_int($cents) && $cents >= 0 ? $cents : null, $gb, $code]);
    }
    $db->exec('DROP PROCEDURE IF EXISTS quotes_admin_save_product');
    $db->exec("CREATE PROCEDURE quotes_admin_save_product(
        IN actor BIGINT UNSIGNED, IN actor_version BIGINT UNSIGNED, IN product VARCHAR(48),
        IN product_kind VARCHAR(16), IN expected_version BIGINT UNSIGNED, IN product_label VARCHAR(100),
        IN cents INT UNSIGNED, IN gb INT UNSIGNED)
        SQL SECURITY DEFINER
        MODIFIES SQL DATA
        BEGIN
            DECLARE actor_role VARCHAR(16) DEFAULT NULL;
            DECLARE saved_kind VARCHAR(16) DEFAULT NULL;
            DECLARE latest_version BIGINT UNSIGNED;
            SELECT role INTO actor_role FROM users WHERE id = actor AND active = TRUE AND access_version = actor_version FOR SHARE;
            IF actor_role IS NULL OR actor_role <> 'administrator' THEN
                SELECT 'forbidden';
            ELSE
                IF expected_version = 0 THEN
                    INSERT IGNORE INTO commerce_products (code, kind) VALUES (product, product_kind);
                END IF;
                SELECT kind INTO saved_kind FROM commerce_products WHERE code = product FOR UPDATE;
                SELECT COALESCE(MAX(id), 0) INTO latest_version FROM commerce_product_versions WHERE product_code = product;
                IF saved_kind IS NULL OR latest_version <> expected_version OR product_kind <> saved_kind THEN
                    SELECT 'stale';
                ELSE
                    INSERT INTO commerce_product_versions (product_code, state, label, monthly_usd_cents, storage_gb, actor_id)
                        VALUES (product, 'draft', product_label, cents, gb, actor);
                    SELECT 'saved';
                END IF;
            END IF;
        END");
};
