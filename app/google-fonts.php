<?php
declare(strict_types=1);

function googleFontsGet(string $url, int $limit, string $failure, bool $allowMissing = false): ?string
{
    $body = '';
    $request = curl_init($url);
    curl_setopt_array($request, [
        CURLOPT_PROTOCOLS_STR => 'HTTPS',
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT => 12,
        CURLOPT_USERAGENT => 'Quotes Library Google Fonts',
        CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body, $limit): int {
            $length = strlen($chunk);
            if (strlen($body) + $length > $limit) {
                return 0;
            }
            $body .= $chunk;
            return $length;
        },
    ]);
    if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
        curl_setopt($request, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
    }
    $ok = curl_exec($request);
    $status = curl_getinfo($request, CURLINFO_RESPONSE_CODE);
    if ($allowMissing && $status === 404) {
        return null;
    }
    if ($ok === false || $status !== 200 || $body === '') {
        throw new InputError($failure, 502);
    }
    return $body;
}

function googleFontFamilyId(mixed $value): bool
{
    return is_string($value) && strlen($value) <= 160
        && preg_match('/\A[\p{L}\p{N}][\p{L}\p{N} .()&_-]*\z/u', $value) === 1;
}

function googleFontStyleId(mixed $value): bool
{
    return is_string($value) && preg_match('/\A(?:regular|italic|[1-9]00(?:italic)?)\z/D', $value) === 1;
}

function googleFontFileUrl(mixed $value): ?string
{
    if (!is_string($value)
        || !preg_match('~\Ahttps?://fonts\.gstatic\.com(/s/[a-z0-9]+/v[0-9]+/[A-Za-z0-9_-]+\.(?:woff2|ttf|otf))\z~D', $value, $match)) {
        return null;
    }
    return 'https://fonts.gstatic.com' . $match[1];
}

function googleFontFamilies(?string $family = null): array
{
    $key = trim((string) (getenv('QUOTES_GOOGLE_FONTS_API_KEY') ?: (databaseConfig()['google_fonts_api_key'] ?? '')));
    if ($key === '') {
        throw new InputError('Google Fonts has not been configured yet.', 503);
    }
    $params = $family === null ? ['sort' => 'alpha'] : ['family' => $family];
    $params += ['key' => $key, 'capability' => 'WOFF2'];
    $failure = 'The Google Fonts catalog is unavailable. Try again.';
    $response = googleFontsGet('https://www.googleapis.com/webfonts/v1/webfonts?' . http_build_query($params),
        8_000_000, $failure);
    $items = json_decode($response, true)['items'] ?? null;
    if (!is_array($items)) {
        throw new InputError($failure, 502);
    }
    $families = [];
    foreach ($items as $item) {
        $name = $item['family'] ?? null;
        $version = $item['version'] ?? null;
        if (!googleFontFamilyId($name) || !is_string($version) || !preg_match('/\Av[0-9]{1,10}\z/D', $version)
            || !is_array($item['files'] ?? null)) {
            continue;
        }
        $styles = [];
        foreach ($item['files'] as $style => $url) {
            if (googleFontStyleId($style = (string) $style) && ($file = googleFontFileUrl($url)) !== null) {
                $styles[$style] = $file;
            }
        }
        if ($styles !== []) {
            $families[$name] = ['family' => $name, 'version' => $version, 'styles' => $styles];
        }
    }
    return $families;
}

function googleFontCatalog(int $userId): array
{
    $imported = customerImportedGoogleFontStyles($userId);
    $catalog = [];
    foreach (googleFontFamilies() as $font) {
        $styles = array_map('strval', array_keys($font['styles']));
        $available = array_values(array_diff($styles, $imported[$font['family']] ?? []));
        if ($available !== []) {
            $catalog[] = ['family' => $font['family'], 'version' => $font['version'], 'styles' => $available];
        }
    }
    return $catalog;
}

function googleFontSelection(array $selection): array
{
    $family = $selection['family'] ?? null;
    $style = $selection['style'] ?? null;
    $version = $selection['version'] ?? null;
    if (!googleFontFamilyId($family) || !googleFontStyleId($style) || !is_string($version)
        || !preg_match('/\Av[0-9]{1,10}\z/D', $version)) {
        throw new InputError('Choose a Google Fonts family and style.');
    }
    $font = googleFontFamilies($family)[$family] ?? null;
    $file = $font['styles'][$style] ?? null;
    if ($file === null || $font['version'] !== $version) {
        throw new InputError('This style changed or is no longer available. Reopen Browse Google Fonts and try again.', 409);
    }
    $bytes = googleFontsGet($file, CUSTOMER_FONT_MAX_BYTES, 'The Google Fonts file could not be downloaded.');
    try {
        $type = customerFontType($bytes);
    } catch (InputError) {
        throw new InputError('Google Fonts returned an invalid font file.', 502);
    }
    return ['family' => $family, 'style' => $style, 'version' => $version, 'bytes' => $bytes, 'type' => $type];
}

function googleFontLicense(string $family): array
{
    $slug = preg_replace('/[^a-z0-9]/', '', strtolower($family));
    $failure = 'The license for this Google Fonts family could not be verified.';
    if ($slug === '') {
        throw new InputError($failure, 502);
    }
    foreach ([
        'ofl' => ['OFL', 'OFL-1.1', 'OFL.txt'],
        'apache' => ['APACHE2', 'Apache-2.0', 'LICENSE.txt'],
        'ufl' => ['UFL', 'Ubuntu-font-1.0', 'UFL.txt'],
    ] as $directory => [$metadataLicense, $license, $file]) {
        $path = "$directory/$slug";
        $metadata = googleFontsGet("https://raw.githubusercontent.com/google/fonts/main/$path/METADATA.pb", 350_000, $failure, true);
        if ($metadata !== null
            && preg_match('/^name: "(.*)"\r?$/m', $metadata, $name) && $name[1] === $family
            && preg_match('/^license: "([A-Z0-9]+)"\r?$/m', $metadata, $kind) && $kind[1] === $metadataLicense) {
            return ['license' => $license, 'licenseUrl' => "https://github.com/google/fonts/blob/main/$path/$file"];
        }
    }
    throw new InputError($failure, 502);
}

function serveGoogleFontPreview(array $selection): never
{
    $font = googleFontSelection($selection);
    header('Content-Type: ' . $font['type']);
    header('Content-Length: ' . strlen($font['bytes']));
    header('X-Content-Type-Options: nosniff');
    echo $font['bytes'];
    exit;
}

function importGoogleFont(int $userId, array $selection): array
{
    $font = googleFontSelection($selection);
    $digest = $selection['digest'] ?? null;
    if (!is_string($digest) || !hash_equals(hash('sha256', $font['bytes']), $digest)) {
        throw new InputError('This Google Fonts file changed. Preview the style again before importing it.', 409);
    }
    $family = $font['family'];
    $style = $font['style'];
    $provenance = ['source' => 'Google Fonts', 'family' => $family, 'style' => $style, 'version' => $font['version']]
        + googleFontLicense($family);
    $label = match ($style) {
        'regular' => 'Regular',
        'italic' => 'Italic',
        default => str_replace('italic', ' Italic', $style),
    };
    return saveCustomerFont($userId, $font['bytes'], "$family · $label", $provenance);
}
