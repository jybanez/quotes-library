<?php
declare(strict_types=1);

require_once __DIR__ . '/customer-media-disk.php';

function profileImageFileReads(): bool
{
    return (databaseConfig()['profile_image_disk']['read_files'] ?? false) === true;
}

function profileImageFileWrites(): bool
{
    return (databaseConfig()['profile_image_disk']['write_files'] ?? false) === true;
}

function profileImageDisk(): array
{
    $disk = customerMediaDisk('profile_image_disk');
    $customerRoot = databaseConfig()['customer_media_disk']['root'] ?? null;
    $customerRoot = is_string($customerRoot) ? realpath($customerRoot) : false;
    if ($customerRoot !== false && (customerMediaUnder($disk['root'], $customerRoot)
        || customerMediaUnder($customerRoot, $disk['root']))) {
        throw new RuntimeException('Profile images require a separate private directory.');
    }
    return $disk;
}

function profileImageStage(string $bytes, ?array $disk = null): array
{
    $digest = hash('sha256', $bytes);
    $key = customerMediaPublish($disk ?? profileImageDisk(), $bytes, $digest);
    return [$key, $digest, strlen($bytes)];
}

/** The arguments are fixed SQL identifiers supplied by the calling route. */
function profileImageColumns(string $blob, string $filePrefix): string
{
    return profileImageFileReads()
        ? "CASE WHEN {$filePrefix}_file_key IS NULL THEN $blob END AS image_blob,
            {$filePrefix}_file_key AS image_key, {$filePrefix}_file_sha256 AS image_sha256,
            {$filePrefix}_file_size AS image_size"
        : "$blob AS image_blob";
}

function profileImageRead(array|false $row, ?array $disk = null): ?string
{
    if ($row === false) {
        return null;
    }
    if (($row['image_key'] ?? null) === null) {
        return ($row['image_blob'] ?? null) ?: null;
    }
    $stream = customerMediaOpen($disk ?? profileImageDisk(), $row['image_key'], (int) $row['image_size']);
    try {
        $bytes = stream_get_contents($stream);
    } finally {
        fclose($stream);
    }
    if (!is_string($bytes) || strlen($bytes) !== (int) $row['image_size']
        || !hash_equals($row['image_sha256'], hash('sha256', $bytes))) {
        error_log('Quotes profile image: private media digest verification failed.');
        throw new InputError('Profile image not found.', 404);
    }
    return $bytes;
}

function saveAccountProfileImage(int $userId, string $name, ?string $photo): ?string
{
    $version = $photo === null ? null : hash('sha256', $photo);
    if ($photo === null || !profileImageFileWrites()) {
        query('CALL update_quotes_account_profile(?, ?, ?, ?)', [$userId, $name, $photo, $version])->closeCursor();
        return $version;
    }
    [$key, $digest, $size] = profileImageStage($photo);
    query('CALL update_quotes_account_profile_with_file(?, ?, ?, ?, ?, ?)',
        [$userId, $name, $photo, $key, $digest, $size])->closeCursor();
    return $digest;
}

function importAccountProfileImage(int $userId, string $photo): void
{
    if (!profileImageFileWrites()) {
        query('CALL import_quotes_google_avatar(?, ?, ?)', [$userId, $photo, hash('sha256', $photo)])->closeCursor();
        return;
    }
    [$key, $digest, $size] = profileImageStage($photo);
    // Google import can lose a race to a manual upload. The procedure never overwrites it.
    query('CALL import_quotes_google_avatar_with_file(?, ?, ?, ?, ?)',
        [$userId, $photo, $key, $digest, $size])->closeCursor();
}
