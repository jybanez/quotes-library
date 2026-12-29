<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('zend.exception_ignore_args', '1');
header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");

$root = dirname(__DIR__, 2);
require $root . '/app/common.php';
require $root . '/app/http.php';
require $root . '/app/customer-password-reset.php';

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    reply(['error' => 'Method not allowed.'], 405);
}
startQuotesSession();
$isRequest = $method === 'POST' && ($_POST['intent'] ?? null) === 'request';
$complete = $method === 'GET' && ($_GET['complete'] ?? null) === '1';
$error = '';
$token = '';
try {
    if ($method === 'POST') {
        if (strtolower($_SERVER['HTTPS'] ?? '') !== 'on') {
            throw new InputError('Open the secure Quotes Library site to reset your password.', 403);
        }
        $provided = $isRequest ? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null) : ($_POST['csrf'] ?? null);
        if (!is_string($provided) || !hash_equals(csrf(), $provided)) {
            throw new InputError('This session changed. Reload the page and try again.', 403);
        }
        if ($isRequest) {
            session_write_close();
            requestCustomerPasswordReset(normalizedEmail(input($_POST, 'email', 254, true)));
            reply(['ok' => true], 202);
        }
        $token = input($_POST, 'token', 64);
        completeCustomerPasswordReset($token, confirmedPassword($_POST));
        forgetQuotesRememberedLogin();
        $_SESSION = [];
        session_regenerate_id(true);
        header('Location: /reset-password/?complete=1', true, 303);
        exit;
    }
} catch (InputError $failure) {
    if ($isRequest) {
        reply(['error' => $failure->getMessage()], $failure->status);
    }
    http_response_code($failure->status);
    $error = $failure->getMessage();
} catch (Throwable $failure) {
    error_log('Quotes password reset: ' . get_class($failure));
    $error = 'Password reset is temporarily unavailable. Try again shortly.';
    if ($isRequest) {
        reply(['error' => $error], 503);
    }
    http_response_code(503);
}

$escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!doctype html>
<html lang="en" class="quotes-theme" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Reset password | Quotes Library</title>
    <link rel="stylesheet" href="/assets/helpers/helpers.ui.bundle.min.css?v=0.21.349">
    <link rel="stylesheet" href="/assets/public-library.css">
    <?php require $root . '/app/views/quotation-head.php'; ?>
    <link rel="stylesheet" href="/assets/verify-email.css?v=1">
    <?php if (!$complete): ?><script defer src="/assets/customer-password-reset.js?v=1"></script><?php endif ?>
</head>
<body>
<main class="verification-page">
    <section class="verification-card" aria-labelledby="reset-title">
        <h1 id="reset-title"><?= $complete ? 'Password updated' : 'Reset password' ?></h1>
        <?php if ($complete): ?>
            <p role="status">You can now sign in with your new password.</p>
        <?php else: ?>
            <?php if ($error !== ''): ?><p class="verification-notice verification-notice-error" role="alert"><?= $escape($error) ?></p><?php endif ?>
            <p data-reset-link-help>Open the link from your password reset email to continue.</p>
            <div data-reset-fields hidden>
            <form class="verification-form" method="post" action="/reset-password/" data-password-reset>
                <input type="hidden" name="csrf" value="<?= $escape(csrf()) ?>">
                <input type="hidden" name="token" value="<?= $escape($token) ?>">
                <div class="verification-field">
                    <label for="reset-password">New password</label>
                    <input class="ui-input" id="reset-password" type="password" name="password"
                        autocomplete="new-password" minlength="12" maxlength="72" required>
                    <p>Use at least 12 characters.</p>
                </div>
                <div class="verification-field">
                    <label for="reset-confirm-password">Confirm new password</label>
                    <input class="ui-input" id="reset-confirm-password" type="password" name="confirm_password"
                        autocomplete="new-password" minlength="12" maxlength="72" required>
                </div>
                <button class="ui-button ui-button-primary verification-submit" type="submit">Reset password</button>
            </form>
            </div>
        <?php endif ?>
        <nav class="verification-links" aria-label="Account navigation">
            <a href="/?auth=sign-in">Back to sign in</a>
        </nav>
    </section>
</main>
</body>
</html>
