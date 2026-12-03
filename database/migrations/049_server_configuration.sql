CREATE TABLE managed_server_configuration (
    id TINYINT UNSIGNED PRIMARY KEY CHECK (id = 1),
    version BIGINT UNSIGNED NOT NULL DEFAULT 0,
    google_oauth MEDIUMBLOB NULL,
    paddle_sandbox MEDIUMBLOB NULL,
    catalog_signing MEDIUMBLOB NULL,
    maintenance_enabled BOOLEAN NOT NULL DEFAULT FALSE
) ENGINE=InnoDB;

INSERT INTO managed_server_configuration (id) VALUES (1);

CREATE TABLE server_configuration_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    actor_id BIGINT UNSIGNED NOT NULL,
    google_replaced BOOLEAN NOT NULL,
    paddle_replaced BOOLEAN NOT NULL,
    catalog_replaced BOOLEAN NOT NULL,
    old_maintenance BOOLEAN NOT NULL,
    new_maintenance BOOLEAN NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (actor_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE PROCEDURE quotes_admin_update_server_configuration(
    IN actor BIGINT UNSIGNED, IN actor_version BIGINT UNSIGNED, IN expected_version BIGINT UNSIGNED,
    IN next_google MEDIUMBLOB, IN next_paddle MEDIUMBLOB, IN next_catalog MEDIUMBLOB, IN next_maintenance BOOLEAN)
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
            ELSEIF next_google IS NULL AND next_paddle IS NULL AND next_catalog IS NULL AND old_maintenance = next_maintenance THEN
                SELECT 'unchanged';
            ELSE
                UPDATE managed_server_configuration SET
                    version = version + 1, google_oauth = COALESCE(next_google, google_oauth),
                    paddle_sandbox = COALESCE(next_paddle, paddle_sandbox),
                    catalog_signing = COALESCE(next_catalog, catalog_signing), maintenance_enabled = next_maintenance
                    WHERE id = 1;
                INSERT INTO server_configuration_events (actor_id, google_replaced, paddle_replaced, catalog_replaced,
                    old_maintenance, new_maintenance) VALUES (actor, next_google IS NOT NULL, next_paddle IS NOT NULL,
                    next_catalog IS NOT NULL, old_maintenance, next_maintenance);
                SELECT 'updated';
            END IF;
        END IF;
    END;
