<?php
declare(strict_types=1);

require_once __DIR__ . '/customer-media-disk.php';

const CUSTOMER_FONT_MAX_BYTES = 5_000_000;

function customerFonts(int $userId): array
{
    return query('SELECT id, name, provenance IS NOT NULL AS imported FROM customer_fonts WHERE user_id = ? ORDER BY name, id', [$userId])->fetchAll();
}

function customerImportedGoogleFontStyles(int $userId): array
{
    $fonts = query("SELECT JSON_UNQUOTE(JSON_EXTRACT(provenance, '$.family')) AS family,
        JSON_UNQUOTE(JSON_EXTRACT(provenance, '$.style')) AS style
        FROM customer_fonts WHERE user_id = ?
        AND JSON_UNQUOTE(JSON_EXTRACT(provenance, '$.source')) = 'Google Fonts'", [$userId])->fetchAll();
    $styles = [];
    foreach ($fonts as $font) {
        $styles[$font['family']][] = $font['style'];
    }
    return $styles;
}

function customerFontType(string $font): string
{
    $size = strlen($font);
    $signature = substr($font, 0, 4);
    if ($signature === 'wOF2' && $size > 48) {
        $header = unpack('Nlength/ntables/nreserved/Nexpanded', $font, 8);
        if ($header['length'] === $size && $header['tables'] > 0 && $header['reserved'] === 0
            && $header['expanded'] > 12 && $header['expanded'] <= 4 * CUSTOMER_FONT_MAX_BYTES) {
            return 'font/woff2';
        }
    }
    if ($size >= 12 && in_array($signature, ["\x00\x01\x00\x00", 'OTTO'], true)) {
        $count = unpack('n', $font, 4)[1];
        if ($count > 0 && 12 + 16 * $count <= $size) {
            for ($index = 0; $index < $count; $index++) {
                $table = unpack('Noffset/Nlength', $font, 20 + 16 * $index);
                if ($table['offset'] > $size || $table['length'] > $size - $table['offset']) {
                    throw new InputError('The font file is incomplete.');
                }
            }
            return $signature === 'OTTO' ? 'font/otf' : 'font/ttf';
        }
    }
    throw new InputError('Choose a valid TTF, OTF, or WOFF2 font.');
}

function requireCustomerFontStorage(int $userId): void
{
    if (!customerHasCapability($userId, 'quote-images') || customerMediaQuotaBytes($userId) === 0) {
        throw new InputError('Custom quote card fonts require the Pro plan and media storage.', 403);
    }
}

function addCustomerFont(int $userId): array
{
    requireCustomerFontStorage($userId);
    $font = file_get_contents('php://input', false, null, 0, CUSTOMER_FONT_MAX_BYTES + 1);
    if ($font === false || strlen($font) > CUSTOMER_FONT_MAX_BYTES) {
        throw new InputError('Choose a font up to 5 MB.');
    }
    $name = rawurldecode(substr($_SERVER['HTTP_X_FONT_NAME'] ?? '', 0, 3100));
    $name = basename(str_replace('\\', '/', $name));
    $name = mb_check_encoding($name, 'UTF-8') ? trim(preg_replace('/\p{C}/u', '', $name)) : '';
    return saveCustomerFont($userId, $font, mb_substr($name ?: 'Custom font', 0, 255));
}

function saveCustomerFont(int $userId, string $font, string $name, ?array $provenance = null): array
{
    if (strlen($font) > CUSTOMER_FONT_MAX_BYTES) {
        throw new InputError('Choose a font up to 5 MB.');
    }
    $type = customerFontType($font);
    $metadata = $provenance === null ? null : json_encode($provenance, JSON_THROW_ON_ERROR);
    $size = strlen($font);
    $digest = hash('sha256', $font);
    $disk = customerMediaDisk();
    $key = null;
    try {
        return changeCustomerMedia($userId, static function () use ($userId, $type, $name, $font, $size, $digest, $disk, $metadata, &$key): array {
            $existing = query('SELECT id, name, provenance IS NOT NULL AS imported FROM customer_fonts WHERE user_id = ? AND digest = UNHEX(?)',
                [$userId, $digest])->fetch();
            if ($existing) {
                if ($metadata !== null && !$existing['imported']) {
                    query('UPDATE customer_fonts SET provenance = ? WHERE user_id = ? AND id = ?',
                        [$metadata, $userId, $existing['id']]);
                    $existing['imported'] = 1;
                }
                return $existing;
            }
            $storage = customerMediaStorage($userId);
            if ($size + $storage['usedBytes'] > $storage['limitBytes']) {
                throw new InputError('This font exceeds your media storage allowance.', 409);
            }
            $key = customerMediaPublish($disk, $font, $digest);
            query('INSERT INTO customer_fonts (user_id, name, mime_type, byte_size, digest, storage_key, provenance)
                VALUES (?, ?, ?, ?, UNHEX(?), ?, ?)', [$userId, $name, $type, $size, $digest, $key, $metadata]);
            return ['id' => db()->lastInsertId(), 'name' => $name, 'imported' => $metadata !== null];
        });
    } catch (Throwable $error) {
        if ($key !== null && !query('SELECT id FROM customer_fonts WHERE user_id = ? AND storage_key = ?', [$userId, $key])->fetch()) {
            customerMediaRemovePublished($disk, [$key]);
        }
        throw $error;
    }
}

function deleteCustomerFont(int $userId, int $id): array
{
    $disk = customerMediaDisk();
    $key = changeCustomerMedia($userId, static function () use ($userId, $id): array {
        $row = query('SELECT storage_key FROM customer_fonts WHERE user_id = ? AND id = ? FOR UPDATE', [$userId, $id])->fetch();
        if (!$row) {
            throw new InputError('Font not found in your account.', 404);
        }
        query('DELETE FROM customer_fonts WHERE user_id = ? AND id = ?', [$userId, $id]);
        return $row;
    });
    customerMediaRemovePublished($disk, [$key['storage_key']]);
    return ['storage' => customerMediaStorage($userId)];
}

function serveCustomerFont(int $userId, int $id): never
{
    $row = query('SELECT mime_type, byte_size, storage_key FROM customer_fonts WHERE user_id = ? AND id = ?',
        [$userId, $id])->fetch();
    if (!$row) {
        throw new InputError('Font not found in your account.', 404);
    }
    $size = (int) $row['byte_size'];
    $stream = customerMediaOpen(customerMediaDisk(), $row['storage_key'], $size);
    header('Content-Type: ' . $row['mime_type']);
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . $size);
    customerMediaStream($stream, $size);
    exit;
}
