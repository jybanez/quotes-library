<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/paddle-payment-link.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
$policy = "default-src 'self'; style-src 'self'; object-src 'none'; base-uri 'none'; frame-ancestors 'none'";
header('Content-Security-Policy: ' . $policy);

$checkout = null;
$queryString = $_SERVER['QUERY_STRING'] ?? '';
$message = 'Open the payment link you received from Paddle, or return to Billing.';
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new InputError('Method not allowed.', 405);
    }
    if ($queryString !== '' || !($allowPaymentLinkLanding ?? false)) {
        $transaction = paddlePaymentLinkTransactionId($queryString);
        startQuotesSession();
        $user = currentUser();
        session_write_close();
        if (($user['role'] ?? null) !== 'customer') {
            throw new InputError('Sign in to the Quotes account that owns this payment, then reopen your link.', 401);
        }
        $checkout = paddlePaymentLinkOpen($user, $transaction, $legacyPaymentEnvironment ?? null);
        header('Content-Security-Policy: ' . $policy
            . ($checkout['environment'] === 'live' ? paddleLiveOverlayPolicy() : paddleSandboxOverlayPolicy()));
        $message = 'Opening Paddle checkout for your payment link.';
    }
} catch (InputError $error) {
    http_response_code($error->status);
    $message = $error->getMessage();
} catch (Throwable $error) {
    error_log('Quotes Paddle payment link: ' . get_class($error));
    http_response_code(503);
    $message = 'Checkout is temporarily unavailable. Return to Billing to check your payment.';
}
$escape = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Quotes Library checkout</title>
    <link rel="stylesheet" href="/assets/public-library.css">
    <?php if ($checkout !== null): ?>
        <script defer src="https://cdn.paddle.com/paddle/v2/paddle.js"></script>
        <script defer src="/assets/paddle-payment-link.js?v=1"></script>
    <?php endif ?>
</head>
<body>
    <main class="wrap">
        <h1>Quotes Library checkout</h1>
        <p role="status" id="paddle-payment-status"<?php if ($checkout !== null): ?>
            data-environment="<?= $escape($checkout['environment']) ?>"
            data-client-token="<?= $escape($checkout['token']) ?>"
            data-allow-logout="<?= $checkout['allow_logout'] ? '1' : '0' ?>"
        <?php endif ?>><?= $escape($message) ?></p>
        <noscript><p>Enable JavaScript to open the Paddle checkout.</p></noscript>
        <?php if (http_response_code() === 401): ?>
            <a href="/?auth=sign-in">Sign in to Quotes Library</a>
        <?php else: ?>
            <a href="/dashboard/?section=billing">Return to Billing</a>
        <?php endif ?>
    </main>
</body>
</html>
