<?php
declare(strict_types=1);

require_once __DIR__ . '/server-configuration.php';
require_once __DIR__ . '/billing-mail.php';

function registrationRateLimit(string $scope = 'registration'): void
{
    $client = hash('sha256', $scope . ':' . ($_SERVER['REMOTE_ADDR'] ?? ''));
    $allowed = query('INSERT INTO login_attempts (client_hash, attempts, expires_at)
        VALUES (?, 1, UTC_TIMESTAMP() + INTERVAL 15 MINUTE)
        ON DUPLICATE KEY UPDATE attempts = IF(expires_at <= UTC_TIMESTAMP(), 1, LEAST(attempts + 1, 6)),
            expires_at = IF(expires_at <= UTC_TIMESTAMP(), UTC_TIMESTAMP() + INTERVAL 15 MINUTE, expires_at)', [$client]);
    if ($allowed->rowCount() === 0) {
        throw new InputError('Too many registration requests. Try again in 15 minutes.', 429);
    }
}

function createQuotesCustomer(string $name, string $email, string $passwordHash): int
{
    $account = query('CALL register_quotes_customer(?, ?, ?)', [$name, $email, $passwordHash]);
    $id = (int) $account->fetchColumn();
    $account->closeCursor();
    return $id;
}

function startRegistrationVerification(string $email, string $name, string $destination, ?string $password,
    ?string $googleSubject = null, ?string $picture = null): void
{
    registrationRateLimit();
    query('DELETE FROM pending_customer_registrations WHERE expires_at <= UTC_TIMESTAMP() - INTERVAL 1 DAY LIMIT 100');
    $token = bin2hex(random_bytes(32));
    $hash = password_hash($password ?? bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
    $send = transaction(static function () use ($email, $name, $hash, $password, $destination, $googleSubject, $picture, $token): bool {
        if (query('SELECT id FROM users WHERE email = ?', [$email])->fetchColumn() !== false) {
            return false;
        }
        $pending = query('SELECT *, expires_at > UTC_TIMESTAMP() AS valid,
            sent_at > UTC_TIMESTAMP() - INTERVAL 1 MINUTE AS cooling_down
            FROM pending_customer_registrations WHERE email = ? FOR UPDATE', [$email])->fetch();
        if ($pending && (bool) $pending['valid']) {
            $matches = $googleSubject !== null ? $pending['google_subject'] === $googleSubject
                : $pending['google_subject'] === null && password_verify($password, $pending['password_hash']);
            if (!$matches || (bool) $pending['cooling_down']) {
                return false;
            }
        }
        query('INSERT INTO pending_customer_registrations
            (email, full_name, password_hash, google_subject, picture_url, destination, token_hash, sent_at, expires_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP() + INTERVAL 24 HOUR) AS incoming
            ON DUPLICATE KEY UPDATE full_name = incoming.full_name, password_hash = incoming.password_hash,
                google_subject = incoming.google_subject, picture_url = incoming.picture_url, destination = incoming.destination,
                token_hash = incoming.token_hash, sent_at = incoming.sent_at, expires_at = incoming.expires_at',
            [$email, $name, $hash, $googleSubject, $picture, $destination, hash('sha256', $token)]);
        return true;
    });
    $previous = $_SESSION['registration_verification'] ?? [];
    if (($previous['email'] ?? null) !== $email) {
        unset($_SESSION['registration_mail_failed']);
    }
    $previousHash = ($previous['email'] ?? null) === $email && ($previous['google_subject'] ?? null) === $googleSubject
        ? ($previous['password_hash'] ?? null) : null;
    $_SESSION['registration_verification'] = ['email' => $email, 'google_subject' => $googleSubject,
        'password_hash' => $send ? $hash : $previousHash];
    if ($send) {
        emailRegistrationLink($email, $token, $googleSubject !== null);
    }
}

function emailRegistrationLink(string $email, string $token, bool $google): void
{
    $body = "Confirm that this email address belongs to you. This link expires in 24 hours.\n\n"
        . ($google ? "Open the link in the browser where you started Google sign-up.\n\n" : '')
        . 'If you didn’t request this account, you can ignore this email.';
    try {
        sendQuotesMail($email, 'Verify your email address', $body, action: [
            'label' => 'Verify email address', 'path' => '/verify-email/?token=' . $token,
        ]);
        unset($_SESSION['registration_mail_failed']);
    } catch (Throwable $error) {
        error_log('Quotes registration: verification mail failed (' . get_class($error) . ').');
        $_SESSION['registration_mail_failed'] = true;
    }
}

function resendRegistrationVerification(): void
{
    $session = $_SESSION['registration_verification'] ?? null;
    if (!isset($session['password_hash'])) {
        throw new InputError('Return to Quotes Library and restart sign-up to request a new link.', 422);
    }
    registrationRateLimit();
    $token = bin2hex(random_bytes(32));
    $updated = query('UPDATE pending_customer_registrations
        SET token_hash = ?, sent_at = UTC_TIMESTAMP(), expires_at = UTC_TIMESTAMP() + INTERVAL 24 HOUR
        WHERE email = ? AND password_hash = ?
            AND NOT EXISTS (SELECT 1 FROM users WHERE users.email = pending_customer_registrations.email)
            AND sent_at <= UTC_TIMESTAMP() - INTERVAL 1 MINUTE',
        [hash('sha256', $token), $session['email'], $session['password_hash']])->rowCount();
    if (!$updated) {
        throw new InputError('Wait a minute before resending. If the problem persists, restart sign-up.', 429);
    }
    emailRegistrationLink($session['email'], $token, $session['google_subject'] !== null);
}

function pendingRegistration(string $token, bool $lock = false): ?array
{
    if (!preg_match('/\A[a-f0-9]{64}\z/D', $token)) {
        return null;
    }
    return query('SELECT * FROM pending_customer_registrations
        WHERE token_hash = ? AND expires_at > UTC_TIMESTAMP()' . ($lock ? ' FOR UPDATE' : ''),
        [hash('sha256', $token)])->fetch() ?: null;
}

function googleRegistrationBrowser(array $pending): bool
{
    $session = $_SESSION['registration_verification'] ?? [];
    return ($session['email'] ?? null) === $pending['email']
        && ($session['google_subject'] ?? null) === $pending['google_subject']
        && ($session['password_hash'] ?? null) === $pending['password_hash'];
}

function activateRegistration(string $token, string $password): array
{
    registrationRateLimit('registration-verification');
    try {
        return transaction(static function () use ($token, $password): array {
            $pending = pendingRegistration($token, true);
            if ($pending === null) {
                throw new InputError('This verification link is invalid, expired, or already used.', 400);
            }
            $subject = $pending['google_subject'];
            if ($subject !== null ? !googleRegistrationBrowser($pending) : !password_verify($password, $pending['password_hash'])) {
                throw new InputError($subject !== null ? 'Open this link in the browser where you started Google sign-up.'
                    : 'Enter the password you chose when signing up.', 403);
            }
            $id = createQuotesCustomer($pending['full_name'], $pending['email'], $pending['password_hash']);
            if ($subject !== null) {
                query('INSERT INTO customer_google_identities (google_subject, user_id) VALUES (?, ?)', [$subject, $id]);
            }
            query('DELETE FROM pending_customer_registrations WHERE email = ?', [$pending['email']]);
            return ['id' => $id, 'destination' => $pending['destination'], 'picture' => $pending['picture_url']];
        });
    } catch (PDOException $error) {
        if ((int) ($error->errorInfo[1] ?? 0) === 1062) {
            throw new InputError('An account already exists. Please sign in to Quotes Library.', 409);
        }
        throw $error;
    }
}

function sendGoogleRegistrationWelcome(string $email): void
{
    try {
        sendQuotesMail($email, 'Welcome to Quotes Library', 'Your Quotes Library account is ready.',
            action: ['label' => 'Explore Quotes Library', 'path' => '/']);
    } catch (Throwable $error) {
        error_log('Quotes registration: welcome mail failed (' . get_class($error) . ').');
    }
}
