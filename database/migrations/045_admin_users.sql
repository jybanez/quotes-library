ALTER TABLE users ADD COLUMN access_version BIGINT UNSIGNED NOT NULL DEFAULT 0;

CREATE TABLE admin_user_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    actor_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    previous_access JSON NOT NULL,
    new_access JSON NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (user_id, id),
    FOREIGN KEY (actor_id) REFERENCES users(id),
    FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE PROCEDURE quotes_admin_update_user(
    IN actor BIGINT UNSIGNED, IN actor_version BIGINT UNSIGNED, IN target BIGINT UNSIGNED,
    IN target_version BIGINT UNSIGNED, IN next_role VARCHAR(16), IN next_active BOOLEAN, IN next_rights BOOLEAN)
    SQL SECURITY DEFINER
    MODIFIES SQL DATA
    BEGIN
        DECLARE locked_id BIGINT UNSIGNED DEFAULT NULL;
        DECLARE old_role VARCHAR(16) DEFAULT NULL;
        DECLARE old_active BOOLEAN;
        DECLARE old_rights BOOLEAN;
        DECLARE old_version BIGINT UNSIGNED;
        SELECT id INTO locked_id FROM users WHERE id = LEAST(actor, target) FOR UPDATE;
        SELECT id INTO locked_id FROM users WHERE id = GREATEST(actor, target) FOR UPDATE;
        IF actor = target OR NOT EXISTS (SELECT 1 FROM users WHERE id = actor AND role = 'administrator'
            AND active = TRUE AND access_version = actor_version) THEN
            SELECT 'forbidden';
        ELSE
            SELECT role, active, access_version INTO old_role, old_active, old_version FROM users WHERE id = target;
            SET old_rights = EXISTS (SELECT 1 FROM rights_reviewers WHERE user_id = target);
            IF old_role IS NULL OR old_version <> target_version THEN
                SELECT 'stale';
            ELSEIF next_role NOT IN ('administrator', 'reviewer', 'publisher', 'customer')
                OR (next_rights AND (next_role <> 'reviewer' OR NOT next_active)) THEN
                SELECT 'invalid';
            ELSEIF old_role = next_role AND old_active = next_active AND old_rights = next_rights THEN
                SELECT 'unchanged';
            ELSE
                UPDATE users SET role = next_role, active = next_active, access_version = access_version + 1 WHERE id = target;
                IF next_rights THEN
                    INSERT IGNORE INTO rights_reviewers (user_id) VALUES (target);
                ELSE
                    DELETE FROM rights_reviewers WHERE user_id = target;
                END IF;
                INSERT INTO admin_user_events (actor_id, user_id, previous_access, new_access)
                    VALUES (actor, target, JSON_OBJECT('role', old_role, 'active', old_active, 'rights', old_rights),
                        JSON_OBJECT('role', next_role, 'active', next_active, 'rights', next_rights));
                SELECT 'updated';
            END IF;
        END IF;
    END;
