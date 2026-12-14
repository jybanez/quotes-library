<?php
declare(strict_types=1);

function customerMediaDisk(string $setting = 'customer_media_disk'): array
{
    $path = databaseConfig()[$setting]['root'] ?? '';
    if (!is_string($path) || !preg_match('~\A(?:[A-Za-z]:[\\\\/]|/)~D', $path)) {
        throw new RuntimeException('Invalid private media storage configuration.');
    }
    $root = realpath($path);
    $app = realpath(dirname(__DIR__));
    $document = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: $app;
    if ($root === false || !is_dir($root) || !is_writable($root)
        || customerMediaUnder($root, $app) || customerMediaUnder($app, $root)
        || customerMediaUnder($root, $document) || customerMediaUnder($document, $root)) {
        throw new RuntimeException('Private media storage must be a writable dedicated directory outside the application and document roots.');
    }
    return ['root' => $root];
}

function customerMediaUnder(string $path, string $root): bool
{
    $path = rtrim(str_replace('\\', '/', $path), '/');
    $root = rtrim(str_replace('\\', '/', $root), '/');
    if (DIRECTORY_SEPARATOR === '\\') {
        $path = strtolower($path);
        $root = strtolower($root);
    }
    return $path === $root || str_starts_with($path, $root . '/');
}

function customerMediaObjectPath(string $root, string $key, bool $create = false): string
{
    if (!preg_match('/\A[a-f0-9]{64}\z/D', $key)) {
        throw new RuntimeException('Invalid private media object key.');
    }
    $directory = $root . DIRECTORY_SEPARATOR . substr($key, 0, 2);
    if ($create && !is_dir($directory) && !@mkdir($directory, 0700) && !is_dir($directory)) {
        throw new RuntimeException('Unable to create a private media shard.');
    }
    $resolved = realpath($directory);
    if ($resolved === false || !is_dir($resolved) || !customerMediaUnder($resolved, $directory)
        || !customerMediaUnder($directory, $resolved)) {
        throw new RuntimeException('Private media shard is unavailable.');
    }
    return $resolved . DIRECTORY_SEPARATOR . $key;
}

function customerMediaPublish(array $disk, string $bytes, string $digest): string
{
    $key = bin2hex(random_bytes(32));
    $path = customerMediaObjectPath($disk['root'], $key, true);
    $temporary = $path . '.part';
    $stream = @fopen($temporary, 'xb');
    if ($stream === false) {
        throw new RuntimeException('Unable to stage a private media object.');
    }
    try {
        if (DIRECTORY_SEPARATOR !== '\\' && !chmod($temporary, 0600)) {
            throw new RuntimeException('Unable to restrict private media permissions.');
        }
        $size = strlen($bytes);
        for ($offset = 0; $offset < $size; $offset += $written) {
            $written = fwrite($stream, substr($bytes, $offset, 1024 * 1024));
            if (!$written) {
                throw new RuntimeException('Unable to write private media.');
            }
        }
        if (!fflush($stream) || !fsync($stream)) {
            throw new RuntimeException('Unable to flush private media.');
        }
        fclose($stream);
        $stream = null;
        if (filesize($temporary) !== $size || !hash_equals($digest, (string) hash_file('sha256', $temporary))
            || file_exists($path) || !rename($temporary, $path)) {
            throw new RuntimeException('Unable to verify or publish private media.');
        }
        return $key;
    } finally {
        if (is_resource($stream)) {
            fclose($stream);
        }
        if (file_exists($temporary)) {
            unlink($temporary);
        }
    }
}

function customerMediaOpen(array $disk, string $key, int $size)
{
    try {
        $path = customerMediaObjectPath($disk['root'], $key);
        $real = realpath($path);
        if ($real === false || !customerMediaUnder($real, $path) || !customerMediaUnder($path, $real)
            || !is_file($real)) {
            throw new RuntimeException('Private media object is unavailable.');
        }
        $stream = @fopen($real, 'rb');
        if ($stream === false || (fstat($stream)['size'] ?? null) !== $size) {
            if (is_resource($stream)) {
                fclose($stream);
            }
            throw new RuntimeException('Private media object has an invalid length or cannot be read.');
        }
        return $stream;
    } catch (RuntimeException) {
        error_log('Quotes media: expected disk object is missing, unreadable, or invalid.');
        throw new InputError('Media file not found.', 404);
    }
}

function customerMediaStream($stream, int $length): void
{
    try {
        while ($length > 0) {
            $bytes = fread($stream, min($length, 1024 * 1024));
            if ($bytes === false || $bytes === '') {
                throw new RuntimeException('Private media stream ended early.');
            }
            echo $bytes;
            $length -= strlen($bytes);
        }
    } finally {
        fclose($stream);
    }
}


/** Call only after SQL no longer references these per-row, immutable keys. */
function customerMediaRemovePublished(array $disk, array $keys): void
{
    foreach (array_filter($keys) as $key) {
        try {
            $path = customerMediaObjectPath($disk['root'], $key);
            if (is_file($path) && !@unlink($path)) {
                throw new RuntimeException('Private media cleanup deferred.');
            }
        } catch (RuntimeException) {
            // The account deletion has committed. Offline inventory can find any leftover bytes.
            error_log('Quotes media: disk cleanup needs maintenance inventory.');
        }
    }
}

function serveCustomerRangedMedia(string $key, int $size, string $mime, bool $head): never
{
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
    $stream = customerMediaOpen(customerMediaDisk(), $key, $size);
    if (fseek($stream, $start) !== 0) {
        fclose($stream);
        throw new RuntimeException('Unable to seek private media.');
    }
    if ($partial) {
        header("Content-Range: bytes $start-$end/$size", true, 206);
    }
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . $length);
    if ($head) {
        fclose($stream);
    } else {
        customerMediaStream($stream, $length);
    }
    exit;
}
