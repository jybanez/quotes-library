<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('zend.exception_ignore_args', '1');
header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");

$root = dirname(__DIR__, 3);
require $root . '/app/common.php';
require $root . '/app/http.php';
require $root . '/app/customer-google.php';

$step = $_GET['step'] ?? 'callback';
$method = $_SERVER['REQUEST_METHOD'] ?? '';
$title = 'Google sign-in';
$message = '';
$return = '/';
$confirm = null;
try {
    if (strtolower($_SERVER['HTTP_HOST'] ?? '') !== 'quotes.wizaya.com'
        || strtolower($_SERVER['HTTPS'] ?? '') !== 'on') {
        throw new InputError('Google sign-in requires the secure Quotes Library website.', 404);
    }
    $config = quotesGoogleConfig();
    if ($config === null) {
        throw new InputError('Google sign-in is not configured yet.', 503);
    }
    $allowed = match ($step) {
        'start', 'callback', 'confirm' => 'POST',
        'finish' => 'GET',
        default => null,
    };
    if ($allowed === null || $allowed !== $method) {
        if ($allowed !== null) {
            header('Allow: ' . $allowed);
        }
        throw new InputError('This Google sign-in request is unavailable.', 405);
    }
    if ($step === 'callback') {
        // Google posts cross-site. State is matched without reading the Lax application session cookie.
        quotesGoogleCallback($config);
        header('Location: /sign-in/google/?step=finish', true, 303);
        exit;
    }
    startQuotesSession();
    $user = currentUser();
    if ($step === 'start') {
        $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!hash_equals(csrf(), $provided)) {
            throw new InputError('This session changed. Reload the page and try again.', 403);
        }
        reply(quotesGoogleStart($config, $user));
    }
    if ($step === 'confirm') {
        $provided = $_POST['csrf'] ?? null;
        $identity = $_SESSION['google_link'] ?? null;
        if (($user['role'] ?? null) !== 'customer' || !is_array($identity)
            || $identity['user_id'] !== (int) $user['id'] || $identity['expires'] <= time()
            || !is_string($provided) || !hash_equals(csrf(), $provided)) {
            throw new InputError('This request expired. Start again from Manage Account.', 403);
        }
        $return = $identity['return'];
        if (($identity['mode'] ?? 'link') === 'unlink') {
            $title = 'Disconnect Google account';
            $confirm = 'unlink';
            $password = confirmedPassword($_POST);
            $confirm = null;
            unset($_SESSION['google_link']);
            quotesGoogleUnlink((int) $user['id'], $identity['subject'], $password);
            session_regenerate_id(true);
            $title = 'Google account disconnected';
            $message = 'Use your Quotes Library email and new password to sign in.';
        } else {
            unset($_SESSION['google_link']);
            transaction(static function () use ($user, $identity): void {
                quotesGoogleLink($user, $identity);
                quotesGoogleImportDisplayName((int) $user['id'], $identity['display_name'] ?? null);
            });
            quotesGoogleImportAvatar((int) $user['id'], $identity['picture_url'] ?? null);
            $title = 'Google account linked';
            $message = 'You can now use Google to sign in to this Quotes Library account.';
        }
    } else {
        $pending = $_SESSION['google_flow'] ?? null;
        if (!$pending || $pending['user_id'] !== ($user ? (int) $user['id'] : null)) {
            throw new InputError('This Google sign-in request expired. Start again from Quotes Library.', 403);
        }
        unset($_SESSION['google_flow']);
        $return = $pending['return'];
        $flow = query('SELECT status, google_subject, email, picture_url, google_display_name, mailbox_authoritative FROM customer_google_flows
            WHERE state_hash = ? AND expires_at > UTC_TIMESTAMP()', [$pending['state_hash']])->fetch();
        query('DELETE FROM customer_google_flows WHERE state_hash = ?', [$pending['state_hash']]);
        if (($flow['status'] ?? null) === 'cancelled') {
            $message = 'Google sign-in was cancelled.';
        } elseif (($flow['status'] ?? null) !== 'ready') {
            throw new InputError('Google could not verify your account. Start again from Quotes Library.', 400);
        } elseif (in_array($pending['mode'], ['link', 'unlink'], true)) {
            if (($user['role'] ?? null) !== 'customer') {
                throw new InputError('Google account settings require a customer account.', 403);
            }
            $linkedSubject = quotesGoogleLinkedSubject((int) $user['id']);
            if ($pending['mode'] === 'unlink' && $flow['google_subject'] !== $linkedSubject) {
                throw new InputError('Choose the Google account currently linked to Quotes Library.', 403);
            }
            if ($pending['mode'] === 'link' && $linkedSubject !== null) {
                throw new InputError('A Google account is already linked.', 409);
            }
            if ($pending['mode'] === 'link' && $flow['email'] !== $user['email']) {
                throw new InputError('Use the verified Google email for your signed-in customer account.', 403);
            }
            $_SESSION['google_link'] = [
                'subject' => $flow['google_subject'], 'email' => $flow['email'], 'user_id' => (int) $user['id'],
                'mode' => $pending['mode'],
                'picture_url' => $flow['picture_url'],
                'display_name' => $flow['google_display_name'],
                'return' => $return, 'expires' => time() + 300,
            ];
            $confirm = $pending['mode'];
            if ($confirm === 'unlink') {
                $title = 'Disconnect Google account';
                $message = 'Set a new Quotes Library password so you can sign in with ' . $user['email'] . ' after disconnecting Google.';
            } else {
                $title = 'Link Google account';
                $message = 'Confirm that you want to use Google to sign in with ' . $flow['email'] . '. If your Quotes Library display name or photo is missing, we can fill it in from your Google profile. Both may appear with your public reflections.';
            }
        } else {
            $accountSession = quotesGoogleCustomer($flow['google_subject'], $flow['email'], $flow['google_display_name'],
                (bool) $flow['mailbox_authoritative']);
            if ($accountSession === null) {
                startRegistrationVerification($flow['email'], $flow['google_display_name'] ?? '', $return, null,
                    $flow['google_subject'], $flow['picture_url']);
                header('Location: /verify-email/', true, 303);
                exit;
            }
            quotesGoogleImportAvatar($accountSession['user_id'], $flow['picture_url']);
            session_regenerate_id(true);
            $_SESSION = ['user_id' => $accountSession['user_id'], 'access_version' => $accountSession['access_version']];
            if ($accountSession['new']) {
                session_write_close();
                sendGoogleRegistrationWelcome($flow['email']);
            }
            header('Location: ' . $return, true, 303);
            exit;
        }
    }
} catch (InputError $error) {
    if ($step === 'start') {
        reply(['error' => $error->getMessage()], $error->status);
    }
    http_response_code($error->status);
    $message = $error->getMessage();
} catch (Throwable $error) {
    error_log('Quotes Google sign-in: request failed (' . get_class($error) . ', ' . $error->getCode() . ').');
    $message = 'Google sign-in is temporarily unavailable.';
    if ($step === 'start') {
        reply(['error' => $message], 503);
    }
    http_response_code(503);
}
$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!doctype html>
<html lang="en" class="quotes-theme" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $escape($title) ?> | Quotes Library</title>
    <link rel="stylesheet" href="/assets/helpers/helpers.ui.bundle.min.css?v=0.21.344">
    <link rel="stylesheet" href="/assets/public-library.css">
    <?php require $root . '/app/views/quotation-head.php'; ?>
</head>
<body>
<main class="wrap page">
    <h1 class="page-title"><?= $escape($title) ?></h1>
    <p><?= $escape($message) ?></p>
    <?php if ($confirm !== null): ?>
        <form method="post" action="/sign-in/google/?step=confirm">
            <input type="hidden" name="csrf" value="<?= $escape(csrf()) ?>">
            <?php if ($confirm === 'unlink'): ?>
                <p><label>New password <input type="password" name="password" autocomplete="new-password" required minlength="12"></label></p>
                <p><label>Confirm password <input type="password" name="confirm_password" autocomplete="new-password" required minlength="12"></label></p>
                <button type="submit" class="button primary">Set password and disconnect Google</button>
            <?php else: ?>
                <button type="submit" class="button primary">Confirm link</button>
            <?php endif ?>
        </form>
    <?php endif ?>
    <p><a href="<?= $escape($return) ?>">Return to Quotes Library</a></p>
</main>
</body>
</html>
