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
require $root . '/app/customer-google.php';
startQuotesSession();

$token = '';
$pending = null;
$error = '';
$sentAgain = false;
$canResend = false;
$signedIn = false;
try {
    if (strtolower($_SERVER['HTTPS'] ?? '') !== 'on') {
        throw new InputError('Open the secure Quotes Library website to verify your email.', 403);
    }
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    if (!in_array($method, ['GET', 'POST'], true)) {
        header('Allow: GET, POST');
        throw new InputError('Method not allowed.', 405);
    }
    $signedIn = currentUser() !== null;
    if ($signedIn) {
        throw new InputError('You’re already signed in. Sign out before verifying another account.', 409);
    }
    $canResend = isset($_SESSION['registration_verification']['password_hash']);
    $token = input($method === 'POST' ? $_POST : $_GET, 'token', 64);
    if ($token !== '') {
        $pending = pendingRegistration($token);
        if ($pending === null) {
            throw new InputError('This verification link is invalid, expired, or already used.', 400);
        }
        if ($pending['google_subject'] !== null && !googleRegistrationBrowser($pending)) {
            $pending = null;
            throw new InputError('Open this link in the browser where you started Google sign-up.', 403);
        }
    }
    if ($method === 'POST') {
        if (!hash_equals(csrf(), input($_POST, 'csrf', 64))) {
            throw new InputError('This session changed. Reload the page and try again.', 403);
        }
        if ($pending !== null) {
            $account = activateRegistration($token, inputPassword($_POST));
            quotesGoogleImportAvatar($account['id'], $account['picture']);
            session_regenerate_id(true);
            $_SESSION = ['user_id' => $account['id'], 'access_version' => 0];
            header('Location: ' . $account['destination'], true, 303);
            exit;
        }
        resendRegistrationVerification();
        $sentAgain = true;
    }
} catch (InputError $failure) {
    http_response_code($failure->status);
    $error = $failure->getMessage();
} catch (Throwable $failure) {
    error_log('Quotes email verification failed (' . get_class($failure) . ').');
    http_response_code(503);
    $error = 'Email verification is temporarily unavailable. Please try again.';
}
$mailFailed = (bool) ($_SESSION['registration_mail_failed'] ?? false);
$escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$title = $pending !== null || $error !== '' ? 'Verify your email address' : 'Check your email';
?>
<!doctype html>
<html lang="en" class="quotes-theme" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?= $escape($title) ?> | Quotes Library</title>
    <link rel="stylesheet" href="/assets/helpers/helpers.ui.bundle.min.css?v=0.21.345">
    <link rel="stylesheet" href="/assets/public-library.css">
    <?php require $root . '/app/views/quotation-head.php'; ?>
    <link rel="stylesheet" href="/assets/verify-email.css?v=1">
</head>
<body>
<main class="verification-page">
    <section class="verification-card" aria-labelledby="verification-title">
        <div class="verification-brand">
            <img src="/assets/quotation/quotation-app-icon-180.png" width="36" height="36" alt="">
            <span>Quotes Library</span>
        </div>
        <h1 id="verification-title"><?= $escape($title) ?></h1>
        <?php if ($error !== ''): ?><p class="verification-notice verification-notice-error" role="alert"><?= $escape($error) ?></p><?php endif ?>
        <?php if ($pending !== null): ?>
            <p class="verification-description">Confirm this email address to finish setting up your account.</p>
            <form class="verification-form" method="post" action="/verify-email/">
                <input type="hidden" name="csrf" value="<?= $escape(csrf()) ?>">
                <input type="hidden" name="token" value="<?= $escape($token) ?>">
                <?php if ($pending['google_subject'] === null): ?>
                    <div class="verification-field">
                        <label for="verification-password">Password</label>
                        <input class="ui-input" id="verification-password" type="password" name="password"
                            autocomplete="current-password" maxlength="72" aria-describedby="verification-password-help" required>
                        <p id="verification-password-help">Use the password you chose when you signed up.</p>
                    </div>
                <?php endif ?>
                <button class="ui-button ui-button-primary verification-submit" type="submit">Verify email address</button>
            </form>
        <?php elseif (!$signedIn): ?>
            <?php if ($mailFailed): ?>
                <p class="verification-notice verification-notice-error" role="alert">The verification email could not be sent. Wait a minute, then request a new link.</p>
            <?php elseif ($error === ''): ?>
                <?php if ($sentAgain): ?>
                    <p class="verification-notice" role="status">A new verification email was sent.</p>
                <?php endif ?>
                <p class="verification-description"><?= $sentAgain ? 'Open the link in your latest email to finish setting up your account.' : 'If this is a new account, open the verification link in your inbox to finish signing up.' ?></p>
                <p class="verification-hint">If you don’t see the email, check your spam or junk folder.</p>
            <?php endif ?>
            <?php if ($canResend): ?>
                <form class="verification-form" method="post" action="/verify-email/">
                    <input type="hidden" name="csrf" value="<?= $escape(csrf()) ?>">
                    <button class="ui-button" type="submit">Resend verification email</button>
                </form>
            <?php endif ?>
        <?php endif ?>
        <nav class="verification-links" aria-label="Account navigation">
            <?php if (!$signedIn): ?><a href="/?auth=sign-in">Sign in</a><?php endif ?>
            <a href="/">Back to Quotes Library</a>
        </nav>
    </section>
</main>
</body>
</html>
