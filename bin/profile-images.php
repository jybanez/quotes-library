<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

ini_set('zend.exception_ignore_args', '1');
require dirname(__DIR__) . '/app/common.php';
require dirname(__DIR__) . '/app/profile-images.php';

$mode = $argv[1] ?? '';
$options = array_slice($argv, 2);
$database = null;
$maxWrites = null;
foreach ($options as $option) {
    if (preg_match('/\A--database=([a-zA-Z0-9_]+)\z/', $option, $match)) {
        $database = $match[1];
    } elseif (preg_match('/\A--max-writes=([1-9][0-9]{0,8})\z/', $option, $match) && $mode === 'backfill') {
        $maxWrites = (int) $match[1];
    } else {
        $database = null;
        break;
    }
}
if (!in_array($mode, ['backfill', 'verify'], true) || $database === null) {
    fwrite(STDERR, "Usage: php bin/profile-images.php backfill|verify --database=NAME [--max-writes=N]\n");
    exit(2);
}

try {
    $config = databaseConfig();
    $db = $mode === 'verify' ? connectDatabase($config) : connectDatabase(array_replace($config, [
        'user' => getenv('QUOTES_DB_ADMIN') ?: 'root',
        'password' => getenv('QUOTES_DB_ADMIN_PASSWORD') ?: '',
    ]));
    if ($db->query('SELECT DATABASE()')->fetchColumn() !== $database) {
        throw new RuntimeException('Configured database does not match the requested database.');
    }
    $disk = profileImageDisk();
    $reports = [];
    $written = 0;
    $partial = false;
    $invalid = 0;
    foreach ([
        ['public_author_profiles', 'author_id', 'portrait', 'portrait', true],
        ['users', 'id', 'avatar_webp', 'avatar', false],
    ] as [$table, $idField, $blob, $prefix, $hasCountry]) {
        $id = 0;
        $country = '';
        $stats = ['scanned' => 0, 'legacy_count' => 0, 'verified_count' => 0, 'written' => 0, 'invalid' => 0];
        $legacyManifest = hash_init('sha256');
        $fileManifest = hash_init('sha256');
        $cursor = $hasCountry ? "($idField, country_code) > (?, ?)" : "$idField > ?";
        $countryColumn = $hasCountry ? ', country_code' : '';
        $lock = $mode === 'backfill' ? ' FOR UPDATE' : '';
        $next = $db->prepare("SELECT $idField$countryColumn, $blob AS image_blob,
            {$prefix}_file_key AS image_key, {$prefix}_file_sha256 AS image_sha256, {$prefix}_file_size AS image_size
            FROM $table WHERE $cursor AND ($blob IS NOT NULL OR {$prefix}_file_key IS NOT NULL)
            ORDER BY $idField$countryColumn LIMIT 1$lock");
        $update = $mode === 'backfill' ? $db->prepare("UPDATE $table
            SET {$prefix}_file_key = ?, {$prefix}_file_sha256 = ?, {$prefix}_file_size = ?
            WHERE $idField = ?" . ($hasCountry ? ' AND country_code = ?' : '')) : null;
        while (true) {
            if ($mode === 'backfill') {
                $db->beginTransaction();
            }
            try {
                $next->execute($hasCountry ? [$id, $country] : [$id]);
                $row = $next->fetch();
                $next->closeCursor();
                if (!$row) {
                    if ($db->inTransaction()) {
                        $db->commit();
                    }
                    break;
                }
                $id = $row[$idField];
                $country = $row['country_code'] ?? '';
                $legacy = $row['image_blob'];
                ++$stats['scanned'];
                if (is_string($legacy) && $legacy !== '') {
                    ++$stats['legacy_count'];
                    $expected = hash('sha256', $legacy);
                    $line = "$id/$country:$expected\n";
                    hash_update($legacyManifest, $line);
                    $valid = false;
                    if ($row['image_key'] !== null) {
                        try {
                            $file = profileImageRead($row, $disk);
                            $valid = $file === $legacy;
                        } catch (InputError $error) {
                            // In backfill mode a failed object is replaced under the row lock.
                        }
                    }
                    if (!$valid && $update !== null) {
                        if ($maxWrites !== null && $written >= $maxWrites) {
                            $db->rollBack();
                            $partial = true;
                            break;
                        }
                        $keys = $hasCountry ? [$id, $country] : [$id];
                        $update->execute([...profileImageStage($legacy, $disk), ...$keys]);
                        ++$stats['written'];
                        ++$written;
                        $valid = true;
                    }
                    if ($valid) {
                        ++$stats['verified_count'];
                        hash_update($fileManifest, $line);
                    } else {
                        ++$stats['invalid'];
                    }
                } else {
                    ++$stats['invalid'];
                }
                if ($db->inTransaction()) {
                    $db->commit();
                }
            } catch (Throwable $error) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                throw $error;
            }
        }
        $invalid += $stats['invalid'];
        $reports[$table] = $stats + ['legacy_manifest_sha256' => hash_final($legacyManifest),
            'file_manifest_sha256' => hash_final($fileManifest)];
        if ($partial) {
            break;
        }
    }
    echo json_encode(['mode' => $mode, 'database' => $database, 'partial' => $partial, 'tables' => $reports],
        JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
    exit($invalid > 0 ? 1 : 0);
} catch (Throwable $error) {
    fwrite(STDERR, 'Profile image scan failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
