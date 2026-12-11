<?php
declare(strict_types=1);

require_once __DIR__ . '/customer-registration.php';

function requestCustomerPasswordReset(string $email, ?callable $mailer = null): void
{
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InputError('Enter a valid email address.');
    }
    registrationRateLimit('password-reset-email');
    $token = bin2hex(random_bytes(32));
    $account = query("SELECT id, email, password_hash FROM users
        WHERE email = ? AND role = 'customer' AND active = TRUE", [$email])->fetch();
    if (!$account || !$account['password_hash']) {
        return;
    }
    $issued = query('INSERT INTO customer_password_resets (user_id, token_hash, password_fingerprint, requested_at, expires_at)
        VALUES (?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP() + INTERVAL 30 MINUTE) AS incoming
        ON DUPLICATE KEY UPDATE
            token_hash = IF(customer_password_resets.requested_at <= UTC_TIMESTAMP() - INTERVAL 1 MINUTE, incoming.token_hash, customer_password_resets.token_hash),
            password_fingerprint = IF(customer_password_resets.requested_at <= UTC_TIMESTAMP() - INTERVAL 1 MINUTE, incoming.password_fingerprint, customer_password_resets.password_fingerprint),
            expires_at = IF(customer_password_resets.requested_at <= UTC_TIMESTAMP() - INTERVAL 1 MINUTE, incoming.expires_at, customer_password_resets.expires_at),
            requested_at = IF(customer_password_resets.requested_at <= UTC_TIMESTAMP() - INTERVAL 1 MINUTE, incoming.requested_at, customer_password_resets.requested_at)',
        [$account['id'], hash('sha256', $token, true), hash('sha256', $account['password_hash'], true)]);
    if ($issued->rowCount() === 0) {
        return;
    }
    $mailer ??= 'sendQuotesMail';
    try {
        $mailer($account['email'], 'Reset your Quotes Library password',
            "Use the link below to choose a new password. The link expires in 30 minutes.\n\n"
            . 'If you didn’t request this, you can ignore this email.',
            action: ['label' => 'Reset password', 'path' => '/reset-password/#' . $token]);
    } catch (Throwable $error) {
        error_log('Quotes password reset: mail unavailable (' . get_class($error) . ').');
    }
}

function completeCustomerPasswordReset(string $token, string $password): void
{
    if (!preg_match('/\A[a-f0-9]{64}\z/D', $token)) {
        throw new InputError('This reset link is invalid, expired, or already used.', 400);
    }
    registrationRateLimit('password-reset-password');
    $tokenHash = hash('sha256', $token, true);
    transaction(static function () use ($tokenHash, $password): void {
        $result = query('CALL reset_quotes_customer_password(?, ?)', [$tokenHash, password_hash($password, PASSWORD_DEFAULT)]);
        $changed = (int) $result->fetchColumn();
        $result->closeCursor();
        if ($changed !== 1) {
            throw new InputError('This reset link is invalid, expired, or already used.', 400);
        }
        query('DELETE FROM customer_password_resets WHERE token_hash = ?', [$tokenHash]);
    });
}
