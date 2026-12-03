<?php
declare(strict_types=1);

return static function (PDO $db): void {
    $column = $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'full_name'")->fetchColumn();
    if (!(int) $column) {
        $db->exec('ALTER TABLE users ADD COLUMN full_name VARCHAR(150) NULL');
    }

    $db->exec('DROP PROCEDURE IF EXISTS register_quotes_customer');
    $db->exec("CREATE PROCEDURE register_quotes_customer(
        IN customer_name VARCHAR(150), IN customer_email VARCHAR(254), IN customer_password_hash VARCHAR(255))
        SQL SECURITY DEFINER
        MODIFIES SQL DATA
        BEGIN
            INSERT INTO users (full_name, email, password_hash, role)
                VALUES (customer_name, customer_email, customer_password_hash, 'customer');
            SELECT LAST_INSERT_ID();
        END");
};
