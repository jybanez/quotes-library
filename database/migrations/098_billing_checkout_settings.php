<?php
declare(strict_types=1);

return static function (PDO $db): void {
    if (!$db->query("SHOW COLUMNS FROM managed_server_configuration LIKE 'billing_checkout'")->fetch()) {
        $db->exec('ALTER TABLE managed_server_configuration ADD COLUMN billing_checkout JSON NULL');
    }
    if (!$db->query("SHOW COLUMNS FROM server_configuration_events LIKE 'billing_checkout_changed'")->fetch()) {
        $db->exec('ALTER TABLE server_configuration_events ADD COLUMN billing_checkout_changed BOOLEAN NOT NULL DEFAULT FALSE');
    }
    $db->exec(<<<'SAVE_CONFIGURATION'
    CREATE PROCEDURE IF NOT EXISTS quotes_admin_save_system_configuration_v3(
        IN actor BIGINT UNSIGNED, IN actor_version BIGINT UNSIGNED, IN expected_version BIGINT UNSIGNED,
        IN next_google MEDIUMBLOB, IN next_paddle MEDIUMBLOB, IN next_catalog MEDIUMBLOB, IN next_maintenance BOOLEAN,
        IN next_billing_sender_email VARCHAR(254), IN next_billing_sender_name VARCHAR(100),
        IN next_smtp JSON, IN smtp_password_changed BOOLEAN, IN next_smtp_password BLOB, IN next_paddle_live MEDIUMBLOB, IN next_checkout JSON)
        SQL SECURITY DEFINER
        MODIFIES SQL DATA
        BEGIN
            DECLARE actor_role VARCHAR(16) DEFAULT NULL;
            DECLARE saved_version BIGINT UNSIGNED;
            DECLARE old_maintenance BOOLEAN;
            SELECT role INTO actor_role FROM users
                WHERE id = actor AND active = TRUE AND access_version = actor_version FOR SHARE;
            IF actor_role IS NULL OR actor_role <> 'administrator' THEN
                SELECT 'forbidden';
            ELSE
                SELECT version, maintenance_enabled INTO saved_version, old_maintenance
                    FROM managed_server_configuration WHERE id = 1 FOR UPDATE;
                IF saved_version <> expected_version THEN
                    SELECT 'stale';
                ELSEIF next_google IS NULL AND next_paddle IS NULL AND next_catalog IS NULL
                    AND old_maintenance = next_maintenance AND next_billing_sender_email IS NULL
                    AND next_smtp IS NULL AND NOT smtp_password_changed AND next_paddle_live IS NULL AND next_checkout IS NULL THEN
                    SELECT 'unchanged';
                ELSE
                    UPDATE managed_server_configuration SET
                        version = version + 1, google_oauth = COALESCE(next_google, google_oauth),
                        paddle_sandbox = COALESCE(next_paddle, paddle_sandbox),
                        paddle_live = COALESCE(next_paddle_live, paddle_live),
                        billing_checkout = COALESCE(next_checkout, billing_checkout),
                        catalog_signing = COALESCE(next_catalog, catalog_signing), maintenance_enabled = next_maintenance,
                        billing_sender_email = IF(next_billing_sender_email IS NULL, billing_sender_email, NULLIF(next_billing_sender_email, '')),
                        billing_sender_name = IF(next_billing_sender_email IS NULL, billing_sender_name, NULLIF(next_billing_sender_name, '')),
                        billing_smtp = COALESCE(next_smtp, billing_smtp),
                        billing_smtp_password = IF(smtp_password_changed, next_smtp_password, billing_smtp_password)
                        WHERE id = 1;
                    INSERT INTO server_configuration_events (actor_id, google_replaced, paddle_replaced, catalog_replaced,
                        old_maintenance, new_maintenance, billing_sender_changed, billing_smtp_changed, paddle_live_replaced, billing_checkout_changed)
                        VALUES (actor, next_google IS NOT NULL, next_paddle IS NOT NULL, next_catalog IS NOT NULL,
                            old_maintenance, next_maintenance, next_billing_sender_email IS NOT NULL,
                            next_smtp IS NOT NULL OR smtp_password_changed, next_paddle_live IS NOT NULL, next_checkout IS NOT NULL);
                    SELECT 'updated';
                END IF;
            END IF;
        END
    SAVE_CONFIGURATION);
};
