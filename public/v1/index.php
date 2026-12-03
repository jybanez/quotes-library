<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('zend.exception_ignore_args', '1');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

require dirname(__DIR__, 2) . '/app/common.php';
require dirname(__DIR__, 2) . '/app/review.php';
require dirname(__DIR__, 2) . '/app/publisher.php';
require dirname(__DIR__, 2) . '/app/catalog-signing.php';
require dirname(__DIR__, 2) . '/app/catalog.php';
require dirname(__DIR__, 2) . '/app/http.php';
require dirname(__DIR__, 2) . '/app/customer-area.php';
require dirname(__DIR__, 2) . '/app/api-keys.php';
require dirname(__DIR__, 2) . '/app/customer-api.php';

if (is_file(dirname(__DIR__, 2) . '/config/maintenance.flag')) {
    header('Retry-After: 60');
    reply(['error' => 'The Quotes API is temporarily paused.'], 503);
}
try {
    if (strtolower($_SERVER['HTTPS'] ?? '') !== 'on') {
        throw new InputError('HTTPS is required.', 403);
    }
    if (managedServerConfiguration()['maintenance_enabled']) {
        header('Retry-After: 60');
        throw new InputError('The Quotes API is temporarily paused.', 503);
    }
    $requestPath = explode('?', $_SERVER['REQUEST_URI'] ?? '', 2)[0];
    $prefix = '/v1/index.php';
    if (!str_starts_with($requestPath, $prefix . '/')) {
        throw new InputError('API route not found.', 404);
    }
    dispatchCustomerApi('/v1' . substr($requestPath, strlen($prefix)));
} catch (InputError $error) {
    reply(['error' => $error->getMessage()], $error->status);
} catch (Throwable $error) {
    error_log('Quotes API: ' . get_class($error) . ' [' . $error->getCode() . ']');
    reply(['error' => 'The Quotes API could not complete the request.'], 500);
}
