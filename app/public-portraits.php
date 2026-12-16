<?php
declare(strict_types=1);

const PUBLIC_PORTRAIT_VARIANT_VERSION = '2';

function webPublicPortraitUrl(int $authorId, array $profile, bool $thumbnail = false, bool $original = false): string
{
    $path = webAuthorPath($authorId) . '/portrait';
    $version = $profile['portrait_version'] ?? null;
    if ($version === null) {
        return $path;
    }
    $options = ['v' => PUBLIC_PORTRAIT_VARIANT_VERSION . '-' . $version];
    if ($original) {
        $options['format'] = 'original';
    } elseif ($thumbnail) {
        $options['size'] = 'thumb';
    }
    return $path . '?' . http_build_query($options);
}

function publicPortraitVariantPath(string $version, bool $thumbnail): string
{
    return dirname(__DIR__, 3) . '/private/quotes/website-portraits/'
        . PUBLIC_PORTRAIT_VARIANT_VERSION . '-' . $version . ($thumbnail ? '-thumb' : '') . '.webp';
}

/** Read only the reviewed rendition and verify the same bytes that will be served. */
function publicVerifiedEditorialPortrait(array $renditions, bool $thumbnail): ?string
{
    $approved = $renditions[$thumbnail ? 'thumbnail' : 'portrait'];
    $path = publicPortraitVariantPath($renditions['portrait']['sha256'], $thumbnail);
    $bytes = @file_get_contents($path, false, null, 0, $approved['size'] + 1);
    return is_string($bytes) && strlen($bytes) === $approved['size']
        && hash('sha256', $bytes) === $approved['sha256'] ? $bytes : null;
}

function generatePublicPortraitVariant(string $path, string $original, bool $thumbnail): ?string
{
    $bytes = encodePublicPortrait($original, $thumbnail ? 384 : 768);
    if ($bytes === null) {
        return null;
    }

    $directory = dirname($path);
    if (is_dir($directory) || @mkdir($directory, 0750) || is_dir($directory)) {
        $temporary = @tempnam($directory, 'portrait-');
        if ($temporary !== false) {
            try {
                if (@file_put_contents($temporary, $bytes) === strlen($bytes)) {
                    @rename($temporary, $path);
                }
            } finally {
                if (is_file($temporary)) {
                    @unlink($temporary);
                }
            }
        }
    }
    return $bytes;
}

function encodePublicPortrait(string $original, int $edge): ?string
{
    if (!function_exists('imagewebp')) {
        return null;
    }
    $source = @getimagesizefromstring($original);
    if ($source === false || min($source[0], $source[1]) < 1
        || !in_array($source[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
        return null;
    }
    [$width, $height, $type] = $source;
    $pixels = $width * $height;
    $memoryLimit = ini_parse_quantity(ini_get('memory_limit'));
    if ($pixels > 32_000_000 || ($memoryLimit > 0
        && memory_get_usage(true) + $pixels * 4 + 16 * 1024 * 1024 > $memoryLimit)) {
        return null;
    }
    $image = @imagecreatefromstring($original);
    if ($image === false || (!imageistruecolor($image) && !imagepalettetotruecolor($image))) {
        return null;
    }
    if (max($width, $height) > $edge) {
        $scale = $edge / max($width, $height);
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));
        $resized = @imagecreatetruecolor($targetWidth, $targetHeight);
        if ($resized === false) {
            return null;
        }
        imagealphablending($resized, false);
        if (!imagecopyresampled($resized, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height)) {
            return null;
        }
        $image = $resized;
    }
    if ($type === IMAGETYPE_JPEG) {
        $orientation = publicPortraitJpegOrientation($original);
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, $orientation === 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
        }
        $angle = match ($orientation) {
            3 => 180, 5, 8 => 90, 6, 7 => -90, default => 0,
        };
        if ($angle !== 0) {
            $image = @imagerotate($image, $angle, 0);
            if ($image === false) {
                return null;
            }
        }
    }
    imagesavealpha($image, true);

    ob_start();
    try {
        $encoded = @imagewebp($image, null, 85);
        $bytes = ob_get_contents();
    } finally {
        ob_end_clean();
    }
    return $encoded && is_string($bytes) && str_starts_with($bytes, 'RIFF')
        && substr($bytes, 8, 4) === 'WEBP' ? $bytes : null;
}

function publicPortraitJpegOrientation(string $original): int
{
    if (!function_exists('exif_read_data')) {
        return 1;
    }
    $stream = fopen('php://memory', 'w+b');
    fwrite($stream, $original);
    rewind($stream);
    try {
        $metadata = @exif_read_data($stream, 'IFD0');
        return (int) ($metadata['Orientation'] ?? 1);
    } finally {
        fclose($stream);
    }
}
