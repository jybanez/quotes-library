<?php
declare(strict_types=1);

return static function (PDO $db): void {
    $columns = $db->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('avatar_webp', $columns, true)) {
        $db->exec('ALTER TABLE users ADD COLUMN avatar_webp MEDIUMBLOB NULL');
    }
    if (!in_array('avatar_version', $columns, true)) {
        $db->exec('ALTER TABLE users ADD COLUMN avatar_version CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL');
    }
    $db->exec('DROP PROCEDURE IF EXISTS update_quotes_account_profile');
    $db->exec("CREATE PROCEDURE update_quotes_account_profile(
        IN account_id BIGINT UNSIGNED, IN display_name VARCHAR(150),
        IN photo MEDIUMBLOB, IN photo_version CHAR(64))
        SQL SECURITY DEFINER
        MODIFIES SQL DATA
        UPDATE users SET full_name = display_name,
            avatar_webp = COALESCE(photo, avatar_webp), avatar_version = COALESCE(photo_version, avatar_version)
        WHERE id = account_id AND active = TRUE");
};
