<?php
declare(strict_types=1);

return static function (PDO $db): void {
    $present = $db->query("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'customer_notifications' AND COLUMN_NAME = 'reflection_id'")->fetchColumn();
    if (!$present) {
        $db->exec("ALTER TABLE customer_notifications
            MODIFY kind ENUM('quote_reaction','reflection_reply','reflection_like') NOT NULL,
            ADD COLUMN reflection_id BINARY(16) NULL,
            ADD FOREIGN KEY (reflection_id) REFERENCES quote_reflections(public_id) ON DELETE CASCADE");
    }
};
