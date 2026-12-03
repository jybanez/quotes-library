<?php
declare(strict_types=1);

return static function (PDO $db): void {
    $column = $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'authors' AND COLUMN_NAME = 'research_author_id'")->fetchColumn();
    if (!(int) $column) {
        $db->exec('ALTER TABLE authors ADD COLUMN research_author_id INT UNSIGNED NULL,
            ADD UNIQUE KEY authors_research_author (research_author_id),
            ADD FOREIGN KEY (research_author_id) REFERENCES research_author_profiles(id)');
    }
};
