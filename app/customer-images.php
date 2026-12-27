<?php
declare(strict_types=1);

require_once __DIR__ . '/system-settings.php';
require_once __DIR__ . '/customer-media-disk.php';
require_once __DIR__ . '/customer-video-normalization.php';
const CUSTOMER_IMAGE_MAX_PIXELS = 24_000_000;
const CUSTOMER_BACKGROUND_VIDEO_LIMIT_MB = 32;
const CUSTOMER_BACKGROUND_VIDEO_MIME_TYPES = ['video/mp4', 'video/webm'];

function customerImages(int $userId): array
{
    $images = query('SELECT id, kind, name, byte_size FROM customer_images WHERE user_id = ? ORDER BY id', [$userId])->fetchAll();
    return ['images' => $images, 'storage' => customerMediaStorage($userId)];
}

function customerImageThumbnail(string $image, array $dimensions): string
{
    $decoded = @imagecreatefromstring($image);
    if ($decoded === false) {
        throw new InputError('The image could not be opened.');
    }
    [$width, $height] = $dimensions;
    $scale = min(1, 192 / max($width, $height));
    $thumbWidth = max(1, (int) round($width * $scale));
    $thumbHeight = max(1, (int) round($height * $scale));
    $thumbnail = imagecreatetruecolor($thumbWidth, $thumbHeight);
    imagealphablending($thumbnail, false);
    imagesavealpha($thumbnail, true);
    imagecopyresampled($thumbnail, $decoded, 0, 0, 0, 0, $thumbWidth, $thumbHeight, $width, $height);
    ob_start();
    try {
        $encoded = imagepng($thumbnail);
        $result = ob_get_contents();
    } finally {
        ob_end_clean();
    }
    if (!$encoded || !$result) {
        throw new RuntimeException('Unable to encode the account image thumbnail.');
    }
    return $result;
}

function addCustomerImage(int $userId): array
{
    if (customerMediaQuotaBytes($userId) === 0) {
        throw new InputError('Saving account images requires Plus or Pro.', 403);
    }
    $kind = input($_GET, 'kind', 16, true);
    if (!in_array($kind, ['background', 'icon', 'video'], true)) {
        throw new InputError('Choose a valid image type.');
    }
    $video = $kind === 'video';
    if ($video && !customerHasCapability($userId, 'quote-images')) {
        throw new InputError('Saving background videos requires the Pro plan.', 403);
    }
    $name = rawurldecode(substr($_SERVER['HTTP_X_IMAGE_NAME'] ?? '', 0, 3100));
    $name = basename(str_replace('\\', '/', $name));
    $name = mb_check_encoding($name, 'UTF-8') ? trim(preg_replace('/\p{C}/u', '', $name)) : '';
    $name = mb_substr($name === '' ? ($video ? 'Video' : 'Image') : $name, 0, 255);

    // Read one bounded binary body per request without depending on multipart upload limits.
    $limitMB = $video ? CUSTOMER_BACKGROUND_VIDEO_LIMIT_MB : (int) systemSettings()['image_limit_mb'];
    $limitBytes = $limitMB * 1_000_000;
    $image = file_get_contents('php://input', false, null, 0, $limitBytes + 1);
    if ($image === false || $image === '') {
        throw new InputError('Choose a file to upload.');
    }
    $size = strlen($image);
    if ($video) {
        $mime = $size <= $limitBytes ? (new finfo(FILEINFO_MIME_TYPE))->buffer($image) : false;
        if ($mime === 'video/quicktime') {
            $image = normalizeCustomerMov($image, $limitBytes);
            $mime = 'video/mp4';
            $size = strlen($image);
            $name = mb_substr(preg_replace('/\.mov$/i', '', $name) ?: 'Video', 0, 251) . '.mp4';
        }
        if (!in_array($mime, CUSTOMER_BACKGROUND_VIDEO_MIME_TYPES, true)) {
            throw new InputError("Choose an MP4, WebM, or MOV video up to $limitMB MB.");
        }
        $thumbnail = null;
    } else {
        $dimensions = $size <= $limitBytes ? @getimagesizefromstring($image) : false;
        $mime = $dimensions['mime'] ?? null;
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)
            || $dimensions[0] < 1 || $dimensions[1] < 1 || $dimensions[0] * $dimensions[1] > CUSTOMER_IMAGE_MAX_PIXELS) {
            throw new InputError("Choose a JPEG, PNG, or WebP image up to $limitMB MB and 24 megapixels.");
        }
        $thumbnail = customerImageThumbnail($image, $dimensions);
    }
    $digest = hash('sha256', $image);
    return changeCustomerMedia($userId, static function () use ($userId, $kind, $name, $mime, $image, $thumbnail, $digest, $size): array {
        $asset = query('SELECT id, kind, name, byte_size FROM customer_images WHERE user_id = ? AND kind = ? AND digest = UNHEX(?)',
            [$userId, $kind, $digest])->fetch();
        $storage = customerMediaStorage($userId);
        if ($asset) {
            return ['image' => $asset, 'storage' => $storage, 'created' => false];
        }
        if ($size + $storage['usedBytes'] > $storage['limitBytes']) {
            throw new InputError('This file exceeds your storage allowance. Delete a saved media file to free up space.', 409);
        }
        $disk = customerMediaDisk();
        $fields = [$userId, $kind, $name, $mime, $size, $digest];
        $thumbDigest = $thumbnail === null ? null : hash('sha256', $thumbnail);
        $key = customerMediaPublish($disk, $image, $digest);
        $thumbKey = $thumbnail === null ? null : customerMediaPublish($disk, $thumbnail, $thumbDigest);
        query("INSERT INTO customer_images (user_id, kind, name, mime_type, byte_size, digest,
            storage_key, thumbnail_key, thumbnail_size, thumbnail_digest)
            VALUES (?, ?, ?, ?, ?, UNHEX(?), ?, ?, ?, UNHEX(?))",
            [...$fields, $key, $thumbKey, $thumbnail === null ? null : strlen($thumbnail), $thumbDigest]);
        $asset = ['id' => db()->lastInsertId(), 'kind' => $kind, 'name' => $name, 'byte_size' => $size];
        $storage['usedBytes'] += $size;
        return ['image' => $asset, 'storage' => $storage, 'created' => true];
    });
}

function deleteCustomerImage(int $userId, int $id): array
{
    $disk = customerMediaDisk();
    $keys = [];
    $result = changeCustomerMedia($userId, static function () use ($userId, $id, &$keys): array {
        $keys = query('SELECT storage_key, thumbnail_key FROM customer_images WHERE id = ? AND user_id = ? FOR UPDATE',
            [$id, $userId])->fetch() ?: [];
        if (!query('DELETE FROM customer_images WHERE id = ? AND user_id = ?', [$id, $userId])->rowCount()) {
            throw new InputError('Media file not found in your account.', 404);
        }
        return ['storage' => customerMediaStorage($userId)];
    });
    customerMediaRemovePublished($disk, $keys);
    return $result;
}

function serveCustomerImage(int $userId, int $id, bool $thumbnail, bool $head = false): never
{
    $fields = $thumbnail ? 'thumbnail_key AS object_key, thumbnail_size AS object_size'
        : 'storage_key AS object_key, byte_size AS object_size';
    $row = query("SELECT mime_type, $fields FROM customer_images WHERE id = ? AND user_id = ?", [$id, $userId])->fetch();
    if (!$row || $row['object_key'] === null) {
        throw new InputError('Media file not found in your account.', 404);
    }
    if (in_array($row['mime_type'], CUSTOMER_BACKGROUND_VIDEO_MIME_TYPES, true)) {
        serveCustomerRangedMedia($row['object_key'], (int) $row['object_size'], $row['mime_type'], $head);
    }
    serveCustomerImageObject($row, $thumbnail ? 'image/png' : $row['mime_type'], $head);
}

function serveCustomerImageObject(array $row, string $mime, bool $head = false): never
{
    $size = (int) $row['object_size'];
    $stream = customerMediaOpen(customerMediaDisk(), $row['object_key'], $size);
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . $size);
    if ($head) {
        fclose($stream);
    } else {
        customerMediaStream($stream, $size);
    }
    exit;
}
