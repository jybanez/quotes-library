CREATE TABLE system_settings (
    id TINYINT UNSIGNED PRIMARY KEY CHECK (id = 1),
    version BIGINT UNSIGNED NOT NULL DEFAULT 0,
    google_sign_in BOOLEAN NULL,
    image_limit_mb TINYINT UNSIGNED NOT NULL DEFAULT 16 CHECK (image_limit_mb BETWEEN 1 AND 16),
    mp3_limit_mb TINYINT UNSIGNED NOT NULL DEFAULT 32 CHECK (mp3_limit_mb BETWEEN 1 AND 32)
) ENGINE=InnoDB;

INSERT INTO system_settings (id) VALUES (1);

CREATE TABLE system_settings_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    actor_id BIGINT UNSIGNED NOT NULL,
    previous_settings JSON NOT NULL,
    new_settings JSON NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (actor_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE PROCEDURE quotes_admin_update_system_settings(
    IN actor BIGINT UNSIGNED, IN actor_version BIGINT UNSIGNED, IN expected_version BIGINT UNSIGNED,
    IN next_google BOOLEAN, IN next_image TINYINT UNSIGNED, IN next_mp3 TINYINT UNSIGNED)
    SQL SECURITY DEFINER
    MODIFIES SQL DATA
    BEGIN
        DECLARE actor_role VARCHAR(16) DEFAULT NULL;
        DECLARE old_version BIGINT UNSIGNED;
        DECLARE old_google BOOLEAN;
        DECLARE old_image TINYINT UNSIGNED;
        DECLARE old_mp3 TINYINT UNSIGNED;
        SELECT role INTO actor_role FROM users
            WHERE id = actor AND active = TRUE AND access_version = actor_version FOR SHARE;
        IF actor_role IS NULL OR actor_role <> 'administrator' THEN
            SELECT 'forbidden';
        ELSE
            SELECT version, google_sign_in, image_limit_mb, mp3_limit_mb
                INTO old_version, old_google, old_image, old_mp3 FROM system_settings WHERE id = 1 FOR UPDATE;
            IF old_version <> expected_version THEN
                SELECT 'stale';
            ELSEIF (old_google <=> next_google) AND old_image = next_image AND old_mp3 = next_mp3 THEN
                SELECT 'unchanged';
            ELSE
                UPDATE system_settings SET version = version + 1, google_sign_in = next_google,
                    image_limit_mb = next_image, mp3_limit_mb = next_mp3 WHERE id = 1;
                INSERT INTO system_settings_events (actor_id, previous_settings, new_settings) VALUES (actor,
                    JSON_OBJECT('google_sign_in', old_google, 'image_limit_mb', old_image, 'mp3_limit_mb', old_mp3),
                    JSON_OBJECT('google_sign_in', next_google, 'image_limit_mb', next_image, 'mp3_limit_mb', next_mp3));
                SELECT 'updated';
            END IF;
        END IF;
    END;
