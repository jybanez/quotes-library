<?php
declare(strict_types=1);

return static function (PDO $db): void {
    $column = $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'quotes' AND COLUMN_NAME = 'source_date'")->fetchColumn();
    if (!(int) $column) {
        $db->exec("ALTER TABLE quotes ADD COLUMN source_date VARCHAR(10) CHARACTER SET ascii COLLATE ascii_bin NULL,
            ADD CONSTRAINT quotes_source_date_format CHECK (source_date REGEXP '^[0-9]{4}(-[0-9]{2}-[0-9]{2})?$')");
    }
};
