<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('zend.exception_ignore_args', '1');
$root = dirname(__DIR__, 3);
require $root . '/app/common.php';
require $root . '/app/http.php';
require $root . '/app/paddle-live-checkout.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; script-src 'self' https://cdn.paddle.com; "
    . "style-src 'self' 'unsafe-inline' https://cdn.paddle.com; frame-src https://buy.paddle.com; "
    . "connect-src 'self' https://*.paddle.com; img-src 'self' data: https://*.paddle.com; base-uri 'none'; frame-ancestors 'none'");

$message = 'Open your Quotes Library payment link to continue.';
$token = null;
try {
    $checkout = paddleLiveCheckoutSettings();
    if ($checkout === null || (!array_key_exists('_ptxn', $_GET) && paddleLiveNewCheckoutSettings() === null)) {
        throw new InputError('Page not found.', 404);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new InputError('Method not allowed.', 405);
    }
    if (array_key_exists('_ptxn', $_GET)) {
        $transaction = $_GET['_ptxn'];
        preg_match_all('/(?:\A|&)_ptxn(?:=|&|\z)/', $_SERVER['QUERY_STRING'] ?? '', $parameters);
        if (count($parameters[0]) !== 1 || !paddleSandboxId($transaction, 'txn')
            || ($_SERVER['QUERY_STRING'] ?? '') !== '_ptxn=' . $transaction) {
            throw new InputError('This payment link is invalid.', 400);
        }
        startQuotesSession();
        $user = currentUser();
        session_write_close();
        if (($user['role'] ?? null) !== 'customer') {
            throw new InputError('Sign in to the Quotes account that requested this payment link, then reopen the link.', 401);
        }
        $account = query("SELECT a.user_id, a.checkout_transaction, a.checkout_ref, a.checkout_offer_id,
            a.checkout_customer_id FROM paddle_live_accounts a
            JOIN commerce_offer_mappings m ON m.offer_id = a.checkout_offer_id
            JOIN commerce_offers o ON o.id = m.offer_id
            JOIN commerce_variants v ON v.id = o.variant_id
            JOIN commerce_variant_fulfillment f ON f.variant_id = v.id
            JOIN commerce_products p ON p.id = v.product_id
            WHERE a.user_id = ? AND a.checkout_transaction = ? AND a.checkout_ref IS NOT NULL
              AND m.provider = 'paddle' AND m.environment = 'live' AND m.verified_at IS NOT NULL
              AND o.channel = 'billing' AND o.state = 'published' AND p.status = 'active' AND f.kind = 'plan'",
            [$user['id'], $transaction])->fetch();
        if (!$account) {
            throw new InputError('This payment link is unavailable for your account.', 404);
        }
        $draft = paddleLiveRead('transactions', $transaction, $checkout);
        if (!paddleLiveCheckoutMatches($draft, $account, paddleCommerceCatalog('live'))
            || !in_array($draft['status'] ?? null, ['draft', 'ready'], true) || !paddleCheckoutIsUnpaid($draft)) {
            throw new InputError('This payment link is no longer ready for payment. Return to Billing.', 409);
        }
        paddleLiveRequireCheckoutCustomer($account, $draft, $user['email'], $checkout);
        $token = $checkout['client_token'];
        $message = 'Opening the Paddle checkout for your Quotes Library payment link.';
    }
} catch (InputError $error) {
    http_response_code($error->status);
    $message = $error->getMessage();
} catch (Throwable $error) {
    error_log('Quotes live Paddle payment link: ' . get_class($error));
    http_response_code(503);
    $message = 'Checkout is temporarily unavailable. Reopen your payment link to retry.';
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Quotes Library checkout</title>
    <link rel="stylesheet" href="/assets/public-library.css?v=835.54">
<?php if ($token !== null): ?>
    <script defer src="https://cdn.paddle.com/paddle/v2/paddle.js"></script>
    <script defer src="/assets/paddle-live-pay.js?v=2"></script>
<?php endif; ?>
</head>
<body>
    <main class="wrap">
        <h1>Quotes Library checkout</h1>
        <p role="status" id="live-payment-status"<?php if ($token !== null): ?> data-client-token="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>"<?php endif; ?>><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p>
        <noscript><p>Enable JavaScript to open the Paddle checkout.</p></noscript>
        <a href="<?= http_response_code() === 401 ? '/?auth=sign-in' : '/dashboard/?section=billing' ?>"><?= http_response_code() === 401 ? 'Sign in to Quotes Library' : 'Return to Billing' ?></a>
    </main>
</body>
</html>
