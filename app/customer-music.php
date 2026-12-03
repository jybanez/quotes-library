<?php
declare(strict_types=1);

require_once __DIR__ . '/system-settings.php';
require_once __DIR__ . '/customer-media-disk.php';

function customerMusic(int $userId): array
{
    $tracks = query('SELECT id, name, byte_size FROM customer_music WHERE user_id = ? ORDER BY position, id', [$userId])->fetchAll();
    return ['tracks' => $tracks, 'storage' => customerMediaStorage($userId)];
}

function addCustomerTrack(int $userId): array
{
    if (customerMediaQuotaBytes($userId) === 0) {
        throw new InputError('Saving music to your account requires Plus or Pro.', 403);
    }
    $name = rawurldecode(substr($_SERVER['HTTP_X_TRACK_NAME'] ?? '', 0, 3100));
    $name = basename(str_replace('\\', '/', $name));
    $name = mb_check_encoding($name, 'UTF-8') ? trim(preg_replace('/\p{C}/u', '', $name)) : '';
    if (!preg_match('/\.mp3\z/i', $name)) {
        throw new InputError('Choose an MP3 file.');
    }
    $name = mb_substr(substr($name, 0, -4), 0, 255);
    $limitMB = (int) systemSettings()['mp3_limit_mb'];
    $limitBytes = $limitMB * 1_000_000;
    $audio = file_get_contents('php://input', false, null, 0, $limitBytes + 1);
    if (!$audio || strlen($audio) > $limitBytes
        || (new finfo(FILEINFO_MIME_TYPE))->buffer($audio) !== 'audio/mpeg') {
        throw new InputError("Choose a valid MP3 file up to $limitMB MB.");
    }
    $size = strlen($audio);
    $digest = hash('sha256', $audio);
    return changeCustomerMedia($userId, static function () use ($userId, $name, $audio, $size, $digest): array {
        $existing = query('SELECT id FROM customer_music WHERE user_id = ? AND digest = UNHEX(?)', [$userId, $digest])->fetchColumn();
        $created = $existing === false;
        if ($created) {
            $storage = customerMediaStorage($userId);
            if ($storage['usedBytes'] + $size > $storage['limitBytes']) {
                throw new InputError('This track exceeds your storage allowance. Delete a saved track or image to free up space.', 409);
            }
            $position = (int) query('SELECT COALESCE(MAX(position), 0) + 1 FROM customer_music WHERE user_id = ?', [$userId])->fetchColumn();
            $disk = customerMediaDisk();
            $fields = [$userId, $position, $name ?: 'Track', $size, $digest];
            $key = customerMediaPublish($disk, $audio, $digest);
            query("INSERT INTO customer_music (user_id, position, name, byte_size, digest, storage_key)
                VALUES (?, ?, ?, ?, UNHEX(?), ?)", [...$fields, $key]);
            $existing = db()->lastInsertId();
        }
        return customerMusic($userId) + ['trackId' => (string) $existing, 'created' => $created];
    });
}

function editCustomerTrackRequest(int $userId, array $data): array
{
    $id = positiveId($data['id'] ?? null);
    $operation = input($data, 'operation', 10, true);
    if ($operation === 'move') {
        return moveCustomerTrack($userId, $id, positiveId($data['targetId'] ?? null), input($data, 'placement', 6, true));
    }
    return editCustomerTrack($userId, $id, $operation);
}

function moveCustomerTrack(int $userId, int $id, int $targetId, string $placement): array
{
    if (!in_array($placement, ['before', 'after'], true)) {
        throw new InputError('Choose a valid playlist placement.');
    }
    return changeCustomerMedia($userId, static function () use ($userId, $id, $targetId, $placement): array {
        $order = query('SELECT CAST(id AS CHAR) FROM customer_music WHERE user_id = ? ORDER BY position, id',
            [$userId])->fetchAll(PDO::FETCH_COLUMN);
        $index = array_search((string) $id, $order, true);
        $targetIndex = array_search((string) $targetId, $order, true);
        if ($index === false || $targetIndex === false) {
            throw new InputError('Track not found in your account.', 404);
        }
        if ($index === $targetIndex) {
            return customerMusic($userId);
        }
        $updated = $order;
        array_splice($updated, $index, 1);
        $destination = $targetIndex - (int) ($index < $targetIndex) + (int) ($placement === 'after');
        array_splice($updated, $destination, 0, [(string) $id]);
        if ($updated !== $order) {
            query("UPDATE customer_music AS music
                JOIN JSON_TABLE(?, '$[*]' COLUMNS (position FOR ORDINALITY, track_id BIGINT UNSIGNED PATH '$')) AS reordered
                  ON reordered.track_id = music.id
                SET music.position = reordered.position
                WHERE music.user_id = ? AND music.position <> reordered.position", [jsonValue($updated), $userId]);
        }
        return customerMusic($userId);
    });
}

function editCustomerTrack(int $userId, int $id, string $operation): array
{
    if (!in_array($operation, ['up', 'down', 'remove'], true)) {
        throw new InputError('Choose a valid playlist action.');
    }
    $disk = $operation === 'remove' ? customerMediaDisk() : null;
    $keys = [];
    $result = changeCustomerMedia($userId, static function () use ($userId, $id, $operation, &$keys): array {
        if ($operation === 'remove') {
            $keys = query('SELECT storage_key FROM customer_music WHERE id = ? AND user_id = ? FOR UPDATE',
                [$id, $userId])->fetch() ?: [];
            if (!query('DELETE FROM customer_music WHERE user_id = ? AND id = ?', [$userId, $id])->rowCount()) {
                throw new InputError('Track not found in your account.', 404);
            }
            return customerMusic($userId);
        }
        $position = query('SELECT position FROM customer_music WHERE user_id = ? AND id = ?', [$userId, $id])->fetchColumn();
        if ($position === false) {
            throw new InputError('Track not found in your account.', 404);
        }
        $neighbor = $operation === 'up' ? 'position < ? ORDER BY position DESC' : 'position > ? ORDER BY position';
        $next = query("SELECT id, position FROM customer_music WHERE user_id = ? AND $neighbor LIMIT 1", [$userId, $position])->fetch();
        if ($next) {
            query('UPDATE customer_music SET position = CASE WHEN id = ? THEN ? ELSE ? END
                WHERE user_id = ? AND id IN (?, ?)', [$id, $next['position'], $position, $userId, $id, $next['id']]);
        }
        return customerMusic($userId);
    });
    if ($disk !== null) {
        customerMediaRemovePublished($disk, $keys);
    }
    return $result;
}

function serveCustomerTrack(?int $userId, int $id, bool $head, ?string $publicToken = null): never
{
    $access = 'user_id = ?';
    if ($publicToken !== null) {
        $access = 'EXISTS (SELECT 1 FROM customer_collection_tracks saved
            JOIN customer_collections collection ON collection.id = saved.collection_id
            WHERE saved.track_id = customer_music.id AND collection.user_id = customer_music.user_id
              AND collection.public_token = ? AND collection.music_enabled = TRUE)';
    }
    $params = [$id, $publicToken ?? $userId];
    $disk = customerMediaDisk();
    $track = query("SELECT byte_size, storage_key, mime_type FROM customer_music WHERE id = ? AND $access", $params)->fetch();
    $size = (int) ($track['byte_size'] ?? 0);
    if (!$size) {
        throw new InputError('Track not found.', 404);
    }
    $start = 0;
    $end = $size - 1;
    $partial = isset($_SERVER['HTTP_RANGE']);
    header('Accept-Ranges: bytes');
    if ($partial) {
        $valid = preg_match('/\Abytes=(\d*)-(\d*)\z/i', $_SERVER['HTTP_RANGE'], $range) === 1
            && ($range[1] !== '' || (int) $range[2] > 0);
        if ($valid && $range[1] === '') {
            $start = max(0, $size - (int) $range[2]);
        } elseif ($valid) {
            $start = (int) $range[1];
            $end = $range[2] === '' ? $end : min($end, (int) $range[2]);
        }
        if (!$valid || $start > $end) {
            header("Content-Range: bytes */$size", true, 416);
            exit;
        }
    }
    $length = $end - $start + 1;
    $stream = customerMediaOpen($disk, $track['storage_key'], $size);
    if (fseek($stream, $start) !== 0) {
        fclose($stream);
        throw new RuntimeException('Unable to seek private media.');
    }
    if ($partial) {
        header("Content-Range: bytes $start-$end/$size", true, 206);
    }
    header('Content-Type: ' . ($track['mime_type'] ?? 'audio/mpeg'));
    header('Content-Length: ' . $length);
    if ($head) {
        fclose($stream);
    } else {
        customerMediaStream($stream, $length);
    }
    exit;
}
