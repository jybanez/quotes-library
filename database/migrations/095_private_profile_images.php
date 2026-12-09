<?php
declare(strict_types=1);

return static function (PDO $db): void {
    foreach ([
        ['users', 'avatar_webp', 'avatar'],
        ['public_author_profiles', 'portrait', 'portrait'],
    ] as [$table, $blob, $prefix]) {
        $columns = $db->query("SHOW COLUMNS FROM $table")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array($prefix . '_file_key', $columns, true)) {
            $db->exec("ALTER TABLE $table
                ADD COLUMN {$prefix}_file_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
                ADD COLUMN {$prefix}_file_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
                ADD COLUMN {$prefix}_file_size INT UNSIGNED NULL,
                ADD CONSTRAINT {$prefix}_file_metadata CHECK (
                    ({$prefix}_file_key IS NULL AND {$prefix}_file_sha256 IS NULL AND {$prefix}_file_size IS NULL)
                    OR ({$prefix}_file_key IS NOT NULL AND {$prefix}_file_sha256 IS NOT NULL
                        AND {$prefix}_file_size IS NOT NULL AND {$prefix}_file_size > 0))");
        }
        // An older application or publisher can still write only the blob during rollout.
        $db->exec("CREATE TRIGGER IF NOT EXISTS {$table}_profile_image_update BEFORE UPDATE ON $table
            FOR EACH ROW
            BEGIN
                IF (NEW.{$prefix}_file_key <=> OLD.{$prefix}_file_key) AND NOT (NEW.$blob <=> OLD.$blob) THEN
                    SET NEW.{$prefix}_file_key = NULL, NEW.{$prefix}_file_sha256 = NULL, NEW.{$prefix}_file_size = NULL;
                END IF;
            END");
    }
    $db->exec("CREATE PROCEDURE IF NOT EXISTS update_quotes_account_profile_with_file(
        IN account_id BIGINT UNSIGNED, IN display_name VARCHAR(150), IN photo MEDIUMBLOB,
        IN object_key CHAR(64), IN photo_digest CHAR(64), IN photo_size INT UNSIGNED)
        SQL SECURITY DEFINER MODIFIES SQL DATA
        UPDATE users SET full_name = display_name, avatar_webp = photo, avatar_version = photo_digest,
            avatar_file_key = object_key, avatar_file_sha256 = photo_digest, avatar_file_size = photo_size
        WHERE id = account_id AND active = TRUE");
    $db->exec("CREATE PROCEDURE IF NOT EXISTS import_quotes_google_avatar_with_file(
        IN account_id BIGINT UNSIGNED, IN photo MEDIUMBLOB,
        IN object_key CHAR(64), IN photo_digest CHAR(64), IN photo_size INT UNSIGNED)
        SQL SECURITY DEFINER MODIFIES SQL DATA
        UPDATE users SET avatar_webp = photo, avatar_version = photo_digest,
            avatar_file_key = object_key, avatar_file_sha256 = photo_digest, avatar_file_size = photo_size
        WHERE id = account_id AND role = 'customer' AND active = TRUE
            AND avatar_webp IS NULL AND avatar_version IS NULL AND avatar_file_key IS NULL");
};
