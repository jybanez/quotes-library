<?php
declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec("SET time_zone = '+00:00'");
    $present = $db->query("SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'quote_reflections' AND COLUMN_NAME = 'public_id'")->fetchColumn();
    if (!$present) {
        $db->exec('ALTER TABLE quote_reflections ADD COLUMN public_id BINARY(16) NULL UNIQUE');
    }
    $db->exec('UPDATE quote_reflections SET public_id = UUID_TO_BIN(UUID()) WHERE public_id IS NULL');
    $db->exec('ALTER TABLE quote_reflections MODIFY public_id BINARY(16) NOT NULL DEFAULT (UUID_TO_BIN(UUID()))');
    $db->exec("CREATE TABLE IF NOT EXISTS reflection_post_limits (
        user_id BIGINT UNSIGNED PRIMARY KEY,
        day_utc DATE NOT NULL,
        posts_today SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        last_posted_at DATETIME(6) NULL,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB");
    $db->exec("INSERT IGNORE INTO reflection_post_limits (user_id, day_utc, posts_today, last_posted_at)
        SELECT user_id, UTC_DATE(), SUM(DATE(created_at) = UTC_DATE()), MAX(created_at)
        FROM quote_reflections GROUP BY user_id");
    $db->exec("CREATE TABLE IF NOT EXISTS reflection_reports (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        reflection_id BINARY(16) NOT NULL,
        quote_id BIGINT UNSIGNED NOT NULL,
        reporter_id BIGINT UNSIGNED NOT NULL,
        reported_body VARCHAR(500) NOT NULL,
        created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        status ENUM('pending','dismissed','removed') NOT NULL DEFAULT 'pending',
        reviewed_by BIGINT UNSIGNED NULL,
        reviewed_at DATETIME(6) NULL,
        UNIQUE KEY reporter_reflection (reflection_id, reporter_id),
        KEY review_queue (status, id),
        FOREIGN KEY (reporter_id) REFERENCES users(id),
        FOREIGN KEY (reviewed_by) REFERENCES users(id)
    ) ENGINE=InnoDB");
};
