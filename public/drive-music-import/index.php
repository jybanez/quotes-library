<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
ini_set('display_errors', '0');
ini_set('zend.exception_ignore_args', '1');
header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');

require $root . '/app/common.php';
require $root . '/app/http.php';
require $root . '/app/customer-area.php';
require $root . '/app/drive-music-import.php';
require_once $root . '/app/system-settings.php';
require_once $root . '/app/customer-images.php';

try {
    if (is_file($root . '/config/maintenance.flag')) {
        http_response_code(404);
        exit('Page not found.');
    }
    session_cache_limiter('');
    startQuotesSession();
    $user = currentUser();
    session_write_close();
    $settings = driveMusicImportConfigForUser($user);
    if ($settings === null) {
        http_response_code(404);
        exit('Page not found.');
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        http_response_code(405);
        exit('Method not allowed.');
    }
    $kind = match ($_GET['kind'] ?? '') {
        'image' => 'image',
        'background' => 'background',
        'video' => 'video',
        default => 'music',
    };
    $settings['kind'] = $kind;
    $limits = systemSettings();
    $settings['maxBytes'] = match ($kind) {
        'background', 'video' => CUSTOMER_BACKGROUND_VIDEO_LIMIT_MB,
        'image' => min(SYSTEM_IMAGE_LIMIT_MB, (int) $limits['image_limit_mb']),
        default => min(SYSTEM_MP3_LIMIT_MB, (int) $limits['mp3_limit_mb']),
    } * 1_000_000;
    $settings['imageMaxBytes'] = min(SYSTEM_IMAGE_LIMIT_MB, (int) $limits['image_limit_mb']) * 1_000_000;
    $loginHint = quotesGoogleLinkedSubject((int) $user['id']);
    if ($loginHint !== null) {
        $settings['loginHint'] = $loginHint;
    }
    $config = htmlspecialchars(jsonValue($settings), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
} catch (Throwable $error) {
    error_log('Quotes Drive music import: ' . get_class($error));
    http_response_code(503);
    exit('Drive import is temporarily unavailable.');
}

header('Referrer-Policy: strict-origin-when-cross-origin');
header('Cross-Origin-Opener-Policy: same-origin-allow-popups');
header("Content-Security-Policy: default-src 'none'; "
    . "script-src 'self' https://apis.google.com https://accounts.google.com/gsi/client; "
    . "style-src 'none'; style-src-elem 'self' 'unsafe-inline' https://accounts.google.com/gsi/style; style-src-attr 'none'; "
    . "frame-src https://docs.google.com https://accounts.google.com/gsi/; "
    . "connect-src https://accounts.google.com/gsi/ https://www.googleapis.com; "
    . "base-uri 'none'; form-action 'none'; frame-ancestors 'self'");
header('Content-Type: text/html; charset=UTF-8');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Import from Google Drive | Quotes Library</title>
    <link rel="stylesheet" href="/assets/drive-music-import.css?v=4">
</head>
<body>
    <main id="drive-music-import" data-config="<?= $config ?>">
        <button type="button" id="pick" disabled><?= match ($kind) {
            'background' => 'Choose image or video', 'video' => 'Choose video', 'image' => 'Choose image', default => 'Choose MP3',
        } ?></button>
        <p id="import-status" role="status">Loading Google Picker…</p>
    </main>
    <script type="module" src="/assets/drive-music-import.js?v=video-section"></script>
</body>
</html>
