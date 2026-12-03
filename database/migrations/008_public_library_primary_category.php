<?php
declare(strict_types=1);

return static function (PDO $db): void {
    $exists = $db->query("SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE()
        AND table_name = 'public_web_quotes' AND column_name = 'primary_category_id'")->fetchColumn();
    if (!$exists) {
        $db->exec("ALTER TABLE public_web_quotes
            ADD COLUMN primary_category_id VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin,
            ADD CONSTRAINT fk_public_web_primary_category FOREIGN KEY (quote_id, primary_category_id)
                REFERENCES quote_categories (quote_id, category_id)");
    }
};
