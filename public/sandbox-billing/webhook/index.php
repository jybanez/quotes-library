<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('zend.exception_ignore_args', '1');
$root = dirname(__DIR__, 3);
require $root . '/app/common.php';
require $root . '/app/http.php';
require $root . '/app/paddle-sandbox.php';
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');

try {
    $settings = paddleSandboxSettings();
    if ($settings === null || !paddleSandboxRequestOriginMatches($settings)) {
        throw new InputError('Page not found.', 404);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        throw new InputError('Method not allowed.', 405);
    }
    $body = file_get_contents('php://input', false, null, 0, 1_048_577);
    if ($body === false || strlen($body) > 1_048_576) {
        throw new InputError('Invalid Paddle payload size.', 413);
    }
    paddleSandboxReceive($body, $_SERVER['HTTP_PADDLE_SIGNATURE'] ?? '', $settings);
    reply(['ok' => true]);
} catch (InputError $error) {
    reply(['error' => $error->getMessage()], $error->status);
} catch (Throwable $error) {
    error_log('Quotes Paddle Sandbox webhook: ' . get_class($error));
    reply(['error' => 'Could not process the Sandbox event.'], 503);
}
