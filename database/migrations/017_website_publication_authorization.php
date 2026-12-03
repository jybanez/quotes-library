<?php
declare(strict_types=1);

return static function (PDO $db): void {
    $column = $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'website_owner_publication_events'
        AND COLUMN_NAME = 'publication_authorization_message_id'")->fetchColumn();
    if (!(int) $column) {
        $db->exec('ALTER TABLE website_owner_publication_events
            ADD COLUMN publication_authorization_message_id BIGINT UNSIGNED NULL');
    }
};
