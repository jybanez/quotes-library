<?php
declare(strict_types=1);

return static function (PDO $db): void {
    if (!$db->query("SHOW COLUMNS FROM managed_server_configuration LIKE 'paddle_live'")->fetch()) {
        $db->exec('ALTER TABLE managed_server_configuration ADD COLUMN paddle_live MEDIUMBLOB NULL');
    }
    $db->exec("CREATE TABLE IF NOT EXISTS paddle_live_webhook_receipts (
        event_id CHAR(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
        event_type VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        occurred_at DATETIME(6) NOT NULL,
        payload_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        received_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
    ) ENGINE=InnoDB");
};
