<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('zend.exception_ignore_args', '1');
$root = dirname(__DIR__, 3);
require $root . '/app/common.php';
require $root . '/app/http.php';
require $root . '/app/paddle-live-webhook.php';
require_once $root . '/app/customer-live-billing.php';

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');

try {
    if (strtolower($_SERVER['HTTPS'] ?? '') !== 'on' || strtolower($_SERVER['HTTP_HOST'] ?? '') !== 'quotes.wizaya.com') {
        throw new InputError('Page not found.', 404);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        throw new InputError('Method not allowed.', 405);
    }
    $secret = paddleLiveWebhookSecret();
    if ($secret === null) {
        throw new InputError('Live webhook is not configured.', 503);
    }
    $raw = file_get_contents('php://input', false, null, 0, 1_048_577);
    if ($raw === false || strlen($raw) > 1_048_576) {
        throw new InputError('Invalid Paddle payload size.', 413);
    }
    paddleLiveReceive($raw, $_SERVER['HTTP_PADDLE_SIGNATURE'] ?? '', $secret, time());
    reply(['ok' => true]);
} catch (InputError $error) {
    reply(['error' => $error->getMessage()], $error->status);
} catch (Throwable $error) {
    error_log('Quotes Paddle Live webhook: ' . get_class($error));
    reply(['error' => 'Could not process the Live notification.'], 503);
}
