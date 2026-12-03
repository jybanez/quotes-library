<?php
declare(strict_types=1);

return static function (PDO $db): void {
    $type = $db->query("SELECT COLUMN_TYPE FROM information_schema.columns WHERE table_schema = DATABASE()
        AND table_name = 'quote_rights_decisions' AND column_name = 'use_code'")->fetchColumn();
    if (!str_contains((string) $type, "'public_web_copy'")) {
        $db->exec("ALTER TABLE quote_rights_decisions MODIFY use_code
            ENUM('diary_offline_pack','diary_share_card','public_web_display','public_web_copy') NOT NULL");
    }
    $db->exec("CREATE TABLE IF NOT EXISTS public_web_quotes (
        quote_id BIGINT UNSIGNED NOT NULL,
        country_code CHAR(2) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        source_review_version INT UNSIGNED NOT NULL,
        approved_by BIGINT UNSIGNED NOT NULL,
        listed_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        source_url VARCHAR(2048),
        withdrawn_at DATETIME(6),
        withdrawal_notice VARCHAR(500),
        PRIMARY KEY (quote_id, country_code),
        FOREIGN KEY (quote_id) REFERENCES quotes(id),
        FOREIGN KEY (approved_by) REFERENCES users(id)
    ) ENGINE=InnoDB");
    $db->exec("CREATE TABLE IF NOT EXISTS public_author_profiles (
        author_id BIGINT UNSIGNED NOT NULL,
        country_code CHAR(2) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        biography TEXT,
        biography_approved_at DATETIME(6),
        portrait MEDIUMBLOB,
        portrait_type ENUM('image/jpeg','image/png','image/webp'),
        portrait_credit VARCHAR(255),
        portrait_cleared_at DATETIME(6),
        portrait_expires_on DATE,
        PRIMARY KEY (author_id, country_code),
        FOREIGN KEY (author_id) REFERENCES authors(id)
    ) ENGINE=InnoDB");
};
