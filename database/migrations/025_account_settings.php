<?php
declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec('DROP PROCEDURE IF EXISTS update_quotes_account_name');
    $db->exec("CREATE PROCEDURE update_quotes_account_name(IN account_id BIGINT UNSIGNED, IN display_name VARCHAR(150))
        SQL SECURITY DEFINER
        MODIFIES SQL DATA
        UPDATE users SET full_name = display_name WHERE id = account_id AND active = TRUE");

    $db->exec('DROP PROCEDURE IF EXISTS change_quotes_account_password');
    $db->exec("CREATE PROCEDURE change_quotes_account_password(
        IN account_id BIGINT UNSIGNED, IN expected_hash VARCHAR(255), IN replacement_hash VARCHAR(255))
        SQL SECURITY DEFINER
        MODIFIES SQL DATA
        BEGIN
            UPDATE users SET password_hash = replacement_hash
                WHERE id = account_id AND active = TRUE AND BINARY password_hash = BINARY expected_hash;
            SELECT ROW_COUNT();
        END");
};
