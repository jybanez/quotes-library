<?php
declare(strict_types=1);

const QUOTES_REMEMBERED_LOGIN_COOKIE = '__Host-quotes_remember';
const QUOTES_REMEMBERED_LOGIN_SECONDS = 30 * 24 * 60 * 60;
const QUOTES_FRESH_SIGN_IN_SECONDS = 15 * 60;

function browserRememberedLoginHash(): ?string
{
    $token = $_COOKIE[QUOTES_REMEMBERED_LOGIN_COOKIE] ?? null;
    return strtolower($_SERVER['HTTPS'] ?? '') === 'on' && is_string($token)
        && preg_match('/\A[a-f0-9]{64}\z/', $token) ? hash('sha256', $token, true) : null;
}

function setRememberedLoginCookie(string $token, int $expires): void
{
    setcookie(QUOTES_REMEMBERED_LOGIN_COOKIE, $token, [
        'expires' => $expires, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax',
    ]);
}

function forgetQuotesRememberedLogin(): void
{
    $browserToken = browserRememberedLoginHash();
    $sessionToken = $_SESSION['remembered_login_hash'] ?? null;
    if ($browserToken !== null || $sessionToken !== null) {
        query('DELETE FROM customer_remembered_logins WHERE token_hash IN (?, ?)', [$browserToken, $sessionToken]);
        setRememberedLoginCookie('', 1);
        unset($_COOKIE[QUOTES_REMEMBERED_LOGIN_COOKIE]);
    }
}

function setQuotesAuthenticatedSession(int $id, int $accessVersion, ?string $rememberedHash, bool $fresh = false): void
{
    if (!session_regenerate_id(true)) {
        throw new RuntimeException('Could not start a new sign-in session.');
    }
    $_SESSION = ['user_id' => $id, 'access_version' => $accessVersion];
    if ($rememberedHash !== null) {
        $_SESSION['remembered_login_hash'] = $rememberedHash;
    }
    if ($fresh) {
        $_SESSION['authenticated_at'] = time();
    }
}

function startQuotesAuthenticatedSignIn(int $id, int $accessVersion, bool $customer, ?string $verifiedPasswordHash = null): void
{
    forgetQuotesRememberedLogin();
    $tokenHash = null;
    if ($customer && strtolower($_SERVER['HTTPS'] ?? '') === 'on') {
        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token, true);
        // A bounded cleanup keeps expired credentials from accumulating on regular sign-ins.
        query('DELETE FROM customer_remembered_logins WHERE expires_at <= UTC_TIMESTAMP() ORDER BY expires_at LIMIT 100');
        $created = query("INSERT INTO customer_remembered_logins (token_hash, user_id, access_version, password_fingerprint, expires_at)
            SELECT ?, id, access_version, UNHEX(SHA2(password_hash, 256)), UTC_TIMESTAMP() + INTERVAL 30 DAY
            FROM users WHERE id = ? AND access_version = ? AND active = TRUE AND role = 'customer'
                AND (? IS NULL OR BINARY password_hash = BINARY ?)",
            [$tokenHash, $id, $accessVersion, $verifiedPasswordHash, $verifiedPasswordHash]);
        if ($created->rowCount() !== 1) {
            throw new InputError('Your account changed. Sign in again to continue.', 409);
        }
        setRememberedLoginCookie($token, time() + QUOTES_REMEMBERED_LOGIN_SECONDS);
    }
    setQuotesAuthenticatedSession($id, $accessVersion, $tokenHash, fresh: true);
}
