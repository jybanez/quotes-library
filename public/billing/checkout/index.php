<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('zend.exception_ignore_args', '1');
$root = dirname(__DIR__, 3);
require $root . '/app/common.php';
require $root . '/app/http.php';
require $root . '/app/paddle-checkout.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    $allowPaymentLinkLanding = true;
    require $root . '/app/views/paddle-payment-link.php';
    return;
}

header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        throw new InputError('Method not allowed.', 405);
    }
    startQuotesSession();
    $user = currentUser();
    if (($user['role'] ?? null) !== 'customer') {
        throw new InputError('Sign in with a customer account to continue.', 401);
    }
    if (!hash_equals(csrf(), $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
        throw new InputError('This session changed. Reload the page and try again.', 403);
    }
    session_write_close();
    reply(paddleIssueCheckout((int) $user['id'], input($_POST, 'plan', 48, true),
        input($_POST, 'mode', 7) ?: 'live', commercePricingCountry($_POST['country'] ?? null),
        discountCode: input($_POST, 'discount_code', 32)));
} catch (InputError $error) {
    reply(['error' => $error->getMessage()], $error->status);
} catch (Throwable $error) {
    error_log('Quotes Paddle checkout issuance: ' . get_class($error));
    reply(['error' => 'Checkout is temporarily unavailable. Try again.'], 503);
}
