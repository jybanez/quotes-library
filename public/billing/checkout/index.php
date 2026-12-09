<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('zend.exception_ignore_args', '1');
$root = dirname(__DIR__, 3);
require $root . '/app/common.php';
require $root . '/app/http.php';
require $root . '/app/paddle-live-checkout.php';

header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");

try {
    if (paddleLiveNewCheckoutSettings() === null) {
        throw new InputError('Page not found.', 404);
    }
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    if (!in_array($method, ['GET', 'POST'], true)) {
        header('Allow: GET, POST');
        throw new InputError('Method not allowed.', 405);
    }
    startQuotesSession();
    $user = currentUser();
    if (($user['role'] ?? null) !== 'customer') {
        throw new InputError('Sign in with a customer account to continue.', 401);
    }
    $formToken = csrf();
    if ($method === 'POST') {
        if (!hash_equals($formToken, input($_POST, 'csrf', 128, true))) {
            throw new InputError('This session changed. Reload the page and try again.', 403);
        }
        session_write_close();
        $location = paddleLiveIssueCheckout((int) $user['id'], input($_POST, 'plan', 48, true));
        header('Location: ' . $location, true, 303);
        exit;
    }
    session_write_close();
    $plan = input($_GET, 'plan', 48, true);
    $offer = paddleLivePlanOffers()[$plan] ?? null;
    if ($offer === null) {
        throw new InputError('This plan is unavailable for checkout.', 404);
    }
    $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    header('Content-Type: text/html; charset=UTF-8');
} catch (InputError $error) {
    reply(['error' => $error->getMessage()], $error->status);
} catch (Throwable $error) {
    error_log('Quotes live checkout issuance: ' . get_class($error));
    reply(['error' => 'Checkout is temporarily unavailable. Try again from Billing.'], 503);
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Confirm plan | Quotes Library</title>
    <link rel="stylesheet" href="/assets/public-library.css">
</head>
<body>
    <main class="wrap">
        <h1>Subscribe to <?= $escape($offer['label']) ?></h1>
        <p>US$<?= $escape(number_format($offer['amount_minor'] / 100, 2)) ?> per month before tax</p>
        <form method="post" action="/billing/checkout/">
            <input type="hidden" name="plan" value="<?= $escape($plan) ?>">
            <input type="hidden" name="csrf" value="<?= $escape($formToken) ?>">
            <button type="submit">Continue to checkout</button>
        </form>
        <a href="/dashboard/?section=billing">Return to Billing</a>
    </main>
</body>
</html>
