<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
require $root . '/app/common.php';
require $root . '/app/http.php';
require $root . '/app/customer-area.php';

header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");

startQuotesSession();
$user = currentUser();
$isCustomer = ($user['role'] ?? null) === 'customer';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$token = csrf();
$notice = $_SESSION['complimentary_notice'] ?? null;
unset($_SESSION['complimentary_notice']);
$error = null;
try {
    if ($method === 'POST') {
        if (!$isCustomer) {
            throw new InputError('Sign in with a customer account to claim access.', 403);
        }
        $provided = $_POST['csrf'] ?? null;
        if (!is_string($provided) || !hash_equals($token, $provided)) {
            throw new InputError('This session changed. Reload the page and try again.', 403);
        }
        $grant = complimentaryClaim((int) $user['id'], input($_POST, 'code', 32, true));
        $_SESSION['complimentary_notice'] = $grant;
        header('Location: /complimentary/', true, 303);
        exit;
    }
    if (!in_array($method, ['GET', 'HEAD'], true)) {
        header('Allow: GET, HEAD, POST');
        throw new InputError('Method not allowed.', 405);
    }
} catch (InputError $exception) {
    http_response_code($exception->status);
    $error = $exception->getMessage();
}
session_write_close();

$escape = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$active = $isCustomer ? complimentaryCurrentAccess((int) $user['id']) : null;
$planLabel = $active === null ? '' : (complimentaryPlans()[$active['plan_id']]['label'] ?? 'Complimentary plan');
?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Claim complimentary access | Quotes Library</title>
    <link rel="stylesheet" href="/assets/public-library.css">
</head>
<body><main class="wrap page">
    <p><a href="/pricing/">Pricing</a></p>
    <h1>Claim complimentary access</h1>
    <?php if ($error !== null): ?><p role="alert"><?= $escape($error) ?></p><?php endif ?>
    <?php if (!$isCustomer): ?>
        <p><a href="/?auth=sign-in">Sign in to Quotes Library</a>, then return here to claim your access.</p>
    <?php elseif ($active !== null): ?>
        <?php if ($notice !== null && !$notice['already_claimed']): ?><p role="status">Complimentary access claimed.</p><?php endif ?>
        <p><strong><?= $escape($planLabel) ?></strong> complimentary access ends
            <strong><?= $escape(complimentaryAccessEndLabel($active['ends_at'])) ?></strong>.</p>
        <p><a href="/dashboard/?section=billing">View Billing</a></p>
    <?php else: ?>
        <p>Enter your campaign code. No payment details are required.</p>
        <form action="/complimentary/" method="post">
            <input type="hidden" name="csrf" value="<?= $escape($token) ?>">
            <label>Campaign code <input class="ui-input" name="code" required maxlength="32" autocomplete="off"></label>
            <button class="ui-button ui-button-primary" type="submit">Claim access</button>
        </form>
    <?php endif ?>
</main></body>
</html>
