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

try {
    if (!driveMusicImportIsHttps() || is_file($root . '/config/maintenance.flag') || !($settings = driveMusicImportConfig())
        || managedServerConfiguration()['maintenance_enabled']) {
        http_response_code(404);
        exit('Page not found.');
    }
    session_cache_limiter('');
    startQuotesSession();
    $user = currentUser();
    session_write_close();
    if (($user['role'] ?? null) !== 'customer' || customerMediaQuotaBytes((int) $user['id']) <= 0) {
        http_response_code(404);
        exit('Page not found.');
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        http_response_code(405);
        exit('Method not allowed.');
    }
    $settings['maxBytes'] = min(SYSTEM_MP3_LIMIT_MB, (int) systemSettings()['mp3_limit_mb']) * 1_000_000;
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
    . "base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
header('Content-Type: text/html; charset=UTF-8');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Import from Google Drive | Quotes Library</title>
    <link rel="stylesheet" href="/assets/drive-music-import.css?v=1">
</head>
<body>
    <main id="drive-music-import" data-config="<?= $config ?>">
        <h1>Import from Google Drive</h1>
        <p>Choose an MP3 to save to your background music playlist.</p>
        <button type="button" id="pick" disabled>Choose MP3</button>
        <button type="button" id="close-import">Close</button>
        <p id="import-status" role="status">Loading Google Picker…</p>
    </main>
    <script type="module" src="/assets/drive-music-import.js?v=1"></script>
</body>
</html>
