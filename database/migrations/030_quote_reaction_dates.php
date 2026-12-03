<?php
declare(strict_types=1);

return static function (PDO $db): void {
    $present = $db->query("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'quote_reactions' AND COLUMN_NAME = 'created_at'")->fetchColumn();
    if (!$present) {
        $db->exec('ALTER TABLE quote_reactions ADD COLUMN created_at DATETIME(6) NULL DEFAULT NULL');
    }
};
