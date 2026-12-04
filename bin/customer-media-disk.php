<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/app/common.php';
require dirname(__DIR__) . '/app/customer-media-disk.php';

$command = $argv[1] ?? '';
if (!in_array($command, ['schema', 'verify', 'inventory'], true) || count($argv) !== 2) {
    fwrite(STDERR, "Usage: php bin/customer-media-disk.php schema|verify|inventory\n");
    exit(2);
}
$disk = customerMediaDisk();
if ($command === 'schema') {
    $operator = getenv('QUOTES_MEDIA_DB_USER');
    if (!$operator) {
        throw new RuntimeException('Provide the maintenance database username with QUOTES_MEDIA_DB_USER.');
    }
    $db = connectDatabase(['dsn' => databaseConfig()['dsn'], 'user' => $operator,
        'password' => getenv('QUOTES_MEDIA_DB_PASSWORD') ?: '']);
    $database = (string) $db->query('SELECT DATABASE()')->fetchColumn();
    $lock = 'quotes-media-schema-' . substr(hash('sha256', $database), 0, 32);
    if ((int) query('SELECT GET_LOCK(?, 10)', [$lock], $db)->fetchColumn() !== 1) {
        throw new RuntimeException('Another private media schema operation is running.');
    }
    try {
        $migration = '082_customer_media_files_only.php';
        $apply = require dirname(__DIR__) . '/database/migrations/' . $migration;
        $apply($db);
        query('INSERT INTO schema_migrations (name) VALUES (?) ON DUPLICATE KEY UPDATE name = name', [$migration], $db);
    } finally {
        query('SELECT RELEASE_LOCK(?)', [$lock], $db);
    }
    echo json_encode(['command' => 'schema', 'database' => $database], JSON_THROW_ON_ERROR) . PHP_EOL;
    exit;
}

$referenced = [];
$rows = 0;
$queries = [
    ['customer_images', 'id, storage_key, byte_size, LOWER(HEX(digest)) AS digest, thumbnail_key, thumbnail_size,
        LOWER(HEX(thumbnail_digest)) AS thumb_digest'],
    ['customer_music', 'id, storage_key, byte_size, LOWER(HEX(digest)) AS digest'],
    ['customer_fonts', 'id, storage_key, byte_size, LOWER(HEX(digest)) AS digest'],
];
foreach ($queries as [$table, $fields]) {
    $last = '0';
    while ($batch = query("SELECT $fields FROM $table WHERE id > CAST(? AS UNSIGNED) ORDER BY id LIMIT 100", [$last])->fetchAll()) {
        foreach ($batch as $row) {
            $last = (string) $row['id'];
            $objects = [[$row['storage_key'], (int) $row['byte_size'], $row['digest']]];
            if (isset($row['thumbnail_key'])) {
                $objects[] = [$row['thumbnail_key'], (int) $row['thumbnail_size'], $row['thumb_digest']];
            }
            foreach ($objects as [$key, $bytes, $digest]) {
                if ($command === 'inventory') {
                    $referenced[$key] = true;
                    continue;
                }
                $file = customerMediaOpen($disk, $key, $bytes);
                try {
                    $hash = hash_init('sha256');
                    if (hash_update_stream($hash, $file) !== $bytes || !hash_equals($digest, hash_final($hash))) {
                        throw new RuntimeException('Private media digest verification failed.');
                    }
                } finally {
                    fclose($file);
                }
            }
            $rows++;
        }
    }
}
$result = ['command' => $command, 'rows' => $rows];
if ($command === 'inventory') {
    $orphans = [];
    $count = 0;
    foreach (new DirectoryIterator($disk['root']) as $shard) {
        if ($shard->isDot() || !preg_match('/\A[a-f0-9]{2}\z/D', $shard->getFilename())) {
            continue;
        }
        if (!$shard->isDir() || $shard->isLink() || realpath($shard->getPathname()) !== $shard->getPathname()) {
            throw new RuntimeException('Unexpected private media shard.');
        }
        foreach (new DirectoryIterator($shard->getPathname()) as $file) {
            if ($file->isDot()) {
                continue;
            }
            $name = $file->getFilename();
            if (!$file->isFile() || $file->isLink() || !preg_match('/\A[a-f0-9]{64}(?:\.part)?\z/D', $name)
                || !str_starts_with($name, $shard->getFilename())) {
                throw new RuntimeException('Unexpected private media object.');
            }
            $count++;
            if (!isset($referenced[$name])) {
                $orphans[] = $shard->getFilename() . '/' . $name;
            }
        }
    }
    $result += ['objects' => $count, 'unreferenced' => $orphans];
}
echo json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . PHP_EOL;

