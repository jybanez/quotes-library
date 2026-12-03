<?php
declare(strict_types=1);

// Apply only after the separately authorized reset. Validate both tables before any DDL.
return static function (PDO $db): void {
    $changes = [
        'customer_images' => [
            'image',
            "DROP COLUMN image, DROP COLUMN thumbnail,
                ADD storage_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                ADD thumbnail_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                ADD thumbnail_size INT UNSIGNED NOT NULL,
                ADD thumbnail_digest BINARY(32) NOT NULL,
                ADD UNIQUE KEY customer_image_storage_key (storage_key),
                ADD UNIQUE KEY customer_image_thumbnail_key (thumbnail_key)",
        ],
        'customer_music' => [
            'audio',
            "DROP COLUMN audio,
                ADD storage_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                ADD mime_type VARCHAR(24) NOT NULL DEFAULT 'audio/mpeg',
                ADD UNIQUE KEY customer_music_storage_key (storage_key)",
        ],
    ];
    $columns = $db->prepare('SELECT column_name FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = ?');
    $pending = [];
    foreach ($changes as $table => [$legacy, $ddl]) {
        $columns->execute([$table]);
        $names = $columns->fetchAll(PDO::FETCH_COLUMN);
        if (in_array($legacy, $names, true)) {
            if ((int) $db->query("SELECT EXISTS (SELECT 1 FROM $table)")->fetchColumn()) {
                throw new RuntimeException('Customer media must be empty before file-only schema cutover.');
            }
            if (in_array('storage_key', $names, true)) {
                throw new RuntimeException('Unexpected preview media schema. Review the disposable environment before cutover.');
            }
            $pending[$table] = $ddl;
        } elseif (!in_array('storage_key', $names, true)) {
            throw new RuntimeException('Unexpected customer media table schema.');
        }
    }
    foreach ($pending as $table => $ddl) {
        $db->exec("ALTER TABLE $table $ddl");
    }
};

