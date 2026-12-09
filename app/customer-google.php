<?php
declare(strict_types=1);

require_once __DIR__ . '/system-settings.php';
require_once __DIR__ . '/server-configuration.php';
require_once __DIR__ . '/profile-images.php';

const QUOTES_GOOGLE_CALLBACK = 'https://quotes.wizaya.com/sign-in/google/';
const QUOTES_GOOGLE_AUTH = 'https://accounts.google.com/o/oauth2/v2/auth';
const QUOTES_GOOGLE_TOKEN = 'https://oauth2.googleapis.com/token';
const QUOTES_GOOGLE_KEYS = 'https://www.googleapis.com/oauth2/v3/certs';

function quotesGoogleConfig(): ?array
{
    return systemGoogleSignInEnabled() ? quotesGoogleCredentials() : null;
}

function quotesGoogleCredentials(): ?array
{
    static $loaded = false;
    static $config = null;
    if (!$loaded) {
        $loaded = true;
        try {
            $json = managedServerCredential('google_oauth');
        } catch (RuntimeException $error) {
            error_log('Quotes Google sign-in: managed client configuration is unavailable.');
            return null;
        }
        if ($json === null) {
            $path = databaseConfig()['google_oauth_file'] ?? null;
            $json = is_string($path) && is_readable($path) ? file_get_contents($path) : null;
        }
        if (is_string($json)) {
            $web = quotesGoogleWebClient($json);
            $config = $web === null ? null : ['client_id' => $web['client_id'], 'client_secret' => $web['client_secret']];
            if ($config === null) {
                error_log('Quotes Google sign-in: client configuration is invalid.');
            }
        }
    }
    return $config;
}

function quotesGoogleWebClient(string $json): ?array
{
    $web = json_decode($json, true)['web'] ?? null;
    return is_array($web) && is_string($web['client_id'] ?? null) && str_ends_with($web['client_id'], '.apps.googleusercontent.com')
        && is_string($web['client_secret'] ?? null) && $web['client_secret'] !== '' ? $web : null;
}

function quotesGoogleEncode(string $bytes): string
{
    return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
}

function quotesGoogleDecode(string $value): string
{
    $bytes = preg_match('/\A[A-Za-z0-9_-]+\z/D', $value)
        ? base64_decode(strtr($value, '-_', '+/'), true) : false;
    if ($bytes === false || quotesGoogleEncode($bytes) !== $value) {
        throw new RuntimeException('Invalid Google token encoding.');
    }
    return $bytes;
}

function quotesGoogleRequest(string $url, ?array $fields = null): array
{
    $data = json_decode(quotesGoogleFetch($url, 'application/json', 65_536, 12, $fields), true, 16, JSON_THROW_ON_ERROR);
    if (!is_array($data)) {
        throw new RuntimeException('Invalid Google identity response.');
    }
    return $data;
}

function quotesGoogleFetch(string $url, string $accept, int $limit, int $timeout, ?array $fields = null): string
{
    $handle = curl_init($url);
    $body = '';
    curl_setopt_array($handle, [
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HTTPHEADER => ['Accept: ' . $accept],
        CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body, $limit): int {
            if (strlen($body) + strlen($chunk) > $limit) {
                return 0;
            }
            $body .= $chunk;
            return strlen($chunk);
        },
    ]);
    if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
        curl_setopt($handle, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
    }
    if ($fields !== null) {
        curl_setopt($handle, CURLOPT_POSTFIELDS, http_build_query($fields, '', '&', PHP_QUERY_RFC3986));
    }
    $ok = curl_exec($handle);
    if (!$ok || curl_getinfo($handle, CURLINFO_RESPONSE_CODE) !== 200) {
        throw new RuntimeException('Google did not return a successful response.');
    }
    return $body;
}

function quotesGoogleDer(int $tag, string $value): string
{
    $length = strlen($value);
    $bytes = ltrim(pack('N', $length), "\0");
    return chr($tag) . ($length < 128 ? chr($length) : chr(128 + strlen($bytes)) . $bytes) . $value;
}

function quotesGoogleRsaKey(array $key): string
{
    $modulus = quotesGoogleDecode($key['n'] ?? '');
    $exponent = quotesGoogleDecode($key['e'] ?? '');
    $integer = static fn (string $value): string => quotesGoogleDer(2, (ord($value[0]) & 128 ? "\0" : '') . $value);
    $rsa = quotesGoogleDer(48, $integer($modulus) . $integer($exponent));
    $algorithm = hex2bin('300d06092a864886f70d0101010500');
    $spki = quotesGoogleDer(48, $algorithm . quotesGoogleDer(3, "\0" . $rsa));
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

function quotesGoogleIdentity(string $token, array $keys, string $clientId, string $nonce): array
{
    $parts = explode('.', $token);
    if (count($parts) !== 3 || strlen($token) > 16_384) {
        throw new RuntimeException('Invalid Google identity token.');
    }
    [$head, $payload, $signature] = $parts;
    $header = json_decode(quotesGoogleDecode($head), true, 8, JSON_THROW_ON_ERROR);
    $kid = $header['kid'] ?? null;
    if (($header['alg'] ?? null) !== 'RS256' || !is_string($kid) || $kid === '') {
        throw new RuntimeException('Unsupported Google identity signature.');
    }
    $publicKey = null;
    foreach ($keys as $key) {
        if (($key['kid'] ?? null) === $kid && ($key['kty'] ?? null) === 'RSA'
            && ($key['use'] ?? null) === 'sig' && ($key['alg'] ?? null) === 'RS256') {
            $publicKey = quotesGoogleRsaKey($key);
            break;
        }
    }
    if ($publicKey === null || openssl_verify("$head.$payload", quotesGoogleDecode($signature),
        $publicKey, OPENSSL_ALGO_SHA256) !== 1) {
        throw new RuntimeException('Google identity signature could not be verified.');
    }
    $claims = json_decode(quotesGoogleDecode($payload), true, 8, JSON_THROW_ON_ERROR);
    $now = time();
    $subject = $claims['sub'] ?? null;
    $email = $claims['email'] ?? null;
    if (!in_array($claims['iss'] ?? null, ['https://accounts.google.com', 'accounts.google.com'], true)
        || ($claims['aud'] ?? null) !== $clientId || ($claims['azp'] ?? $clientId) !== $clientId
        || !is_int($claims['exp'] ?? null) || $claims['exp'] <= $now
        || !is_int($claims['iat'] ?? null) || $claims['iat'] > $now + 60 || $claims['iat'] < $now - 600
        || !is_string($claims['nonce'] ?? null) || !hash_equals($nonce, $claims['nonce'])
        || !is_string($subject) || !preg_match('/\A[!-~]{1,255}\z/D', $subject)
        || !is_string($email) || strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)
        || !in_array($claims['email_verified'] ?? null, [true, 'true'], true)) {
        throw new RuntimeException('Google identity claims could not be verified.');
    }
    $email = normalizedEmail($email);
    return ['subject' => $subject, 'email' => $email,
        'mailbox_authoritative' => str_ends_with($email, '@gmail.com') || (is_string($claims['hd'] ?? null) && $claims['hd'] !== ''),
        'display_name' => quotesGoogleDisplayName($claims['name'] ?? null),
        'picture_url' => quotesGooglePictureUrl($claims['picture'] ?? null)];
}

function quotesGoogleDisplayName(mixed $value): ?string
{
    if (!is_string($value)) {
        return null;
    }
    $name = preg_replace('/[\s\p{Z}]+/u', ' ', $value);
    $name = $name === null ? '' : trim($name);
    return $name !== '' && mb_strlen($name) <= 150 && !preg_match('/\p{Cc}/u', $name) ? $name : null;
}

function quotesGoogleImportDisplayName(int $userId, ?string $name): void
{
    if ($name !== null) {
        query('CALL import_quotes_google_display_name(?, ?)', [$userId, $name])->closeCursor();
    }
}

function quotesGooglePictureUrl(mixed $value): ?string
{
    return is_string($value) && strlen($value) <= 2048
        && preg_match('#\Ahttps://lh[3-6]\.googleusercontent\.com/[A-Za-z0-9/~_.=+%-]+\z#D', $value)
        ? $value : null;
}

function quotesGoogleImportAvatar(int $userId, ?string $picture, ?callable $fetch = null): void
{
    $picture = quotesGooglePictureUrl($picture);
    if ($picture === null) {
        return;
    }
    try {
        $fileCheck = profileImageFileWrites() ? 'AND avatar_file_key IS NULL' : '';
        if (query("SELECT id FROM users WHERE id = ? AND active = TRUE AND role = 'customer'
            AND avatar_webp IS NULL AND avatar_version IS NULL $fileCheck", [$userId])->fetchColumn() === false) {
            return;
        }
        $photo = encodeAccountAvatar(($fetch ?? 'quotesGoogleFetch')($picture, 'image/jpeg,image/png,image/webp', 2 * 1024 * 1024, 3));
        importAccountProfileImage($userId, $photo);
    } catch (Throwable $error) {
        error_log('Quotes Google sign-in: profile photo import failed (' . get_class($error) . ').');
    }
}

function quotesGoogleReturn(mixed $value): string
{
    if (!is_string($value) || strlen($value) > 1800
        || !preg_match('#\A/(?!/)[a-zA-Z0-9/_.?&=%+~-]*\z#D', $value)) {
        return '/';
    }
    $path = explode('?', $value, 2)[0];
    return in_array($path, ['/', '/pricing/', '/pricing/free/', '/pricing/plus/', '/pricing/pro/', '/api-manual/', '/privacy/', '/terms/', '/dashboard/'], true)
        || preg_match('#\A/library(?:/|/[a-zA-Z0-9/_-]+)?\z#D', $path) ? $value : '/';
}

function quotesGoogleConnection(?array $user): ?string
{
    if (($user['role'] ?? null) !== 'customer' || quotesGoogleConfig() === null) {
        return null;
    }
    return quotesGoogleLinkedSubject((int) $user['id']) === null ? 'unlinked' : 'linked';
}

function quotesGoogleLinkedSubject(int $userId): ?string
{
    $subject = query('SELECT google_subject FROM customer_google_identities WHERE user_id = ?', [$userId])->fetchColumn();
    return $subject === false ? null : $subject;
}

function quotesGoogleStart(array $config, ?array $user): array
{
    $mode = $_POST['mode'] ?? null;
    if (($mode === 'sign-in' && $user !== null)
        || (in_array($mode, ['link', 'unlink'], true) && ($user['role'] ?? null) !== 'customer')
        || !in_array($mode, ['sign-in', 'link', 'unlink'], true)) {
        throw new InputError('Google sign-in is unavailable for this session.', 403);
    }
    if ($mode !== 'sign-in') {
        $linked = quotesGoogleLinkedSubject((int) $user['id']) !== null;
        if ($linked !== ($mode === 'unlink')) {
            throw new InputError($linked ? 'A Google account is already linked.' : 'There is no Google account to disconnect.', 409);
        }
    }
    $previous = $_SESSION['google_flow']['state_hash'] ?? null;
    if ($previous !== null) {
        query('DELETE FROM customer_google_flows WHERE state_hash = ?', [$previous]);
    }
    unset($_SESSION['google_link']);
    query('DELETE FROM customer_google_flows WHERE expires_at <= UTC_TIMESTAMP()');
    $state = bin2hex(random_bytes(32));
    $nonce = bin2hex(random_bytes(32));
    $verifier = bin2hex(random_bytes(32));
    $stateHash = hash('sha256', $state);
    query('INSERT INTO customer_google_flows (state_hash, nonce, verifier, expires_at)
        VALUES (?, ?, ?, UTC_TIMESTAMP() + INTERVAL 10 MINUTE)', [$stateHash, $nonce, $verifier]);
    $_SESSION['google_flow'] = [
        'state_hash' => $stateHash, 'mode' => $mode, 'user_id' => $user ? (int) $user['id'] : null,
        'return' => quotesGoogleReturn($_POST['return'] ?? null),
    ];
    return ['url' => QUOTES_GOOGLE_AUTH . '?' . http_build_query([
        'client_id' => $config['client_id'], 'redirect_uri' => QUOTES_GOOGLE_CALLBACK,
        'response_type' => 'code', 'response_mode' => 'form_post', 'scope' => 'openid email profile',
        'state' => $state, 'nonce' => $nonce, 'code_challenge' => quotesGoogleEncode(hash('sha256', $verifier, true)),
        'code_challenge_method' => 'S256', 'prompt' => 'select_account',
    ], '', '&', PHP_QUERY_RFC3986)];
}

function quotesGoogleCallback(array $config): void
{
    $state = $_POST['state'] ?? null;
    if (!is_string($state) || !preg_match('/\A[a-f0-9]{64}\z/D', $state)) {
        throw new InputError('This Google sign-in request expired. Start again from Quotes Library.', 400);
    }
    $hash = hash('sha256', $state);
    $flow = query('SELECT nonce, verifier FROM customer_google_flows
        WHERE state_hash = ? AND expires_at > UTC_TIMESTAMP() AND status = ?', [$hash, 'started'])->fetch();
    if (!$flow || !query('UPDATE customer_google_flows SET status = ?
        WHERE state_hash = ? AND expires_at > UTC_TIMESTAMP() AND status = ?', ['processing', $hash, 'started'])->rowCount()) {
        throw new InputError('This Google sign-in request expired. Start again from Quotes Library.', 400);
    }
    $status = 'failed';
    $identity = [];
    if (($_POST['error'] ?? null) === 'access_denied') {
        $status = 'cancelled';
    } else {
        try {
            $code = $_POST['code'] ?? null;
            if (!is_string($code) || $code === '' || strlen($code) > 4096) {
                throw new RuntimeException('Google did not provide an authorization code.');
            }
            $response = quotesGoogleRequest(QUOTES_GOOGLE_TOKEN, [
                ...$config, 'code' => $code, 'code_verifier' => $flow['verifier'],
                'redirect_uri' => QUOTES_GOOGLE_CALLBACK, 'grant_type' => 'authorization_code',
            ]);
            $keys = quotesGoogleRequest(QUOTES_GOOGLE_KEYS);
            $identity = quotesGoogleIdentity($response['id_token'] ?? '', $keys['keys'] ?? [],
                $config['client_id'], $flow['nonce']);
            $status = 'ready';
        } catch (Throwable $error) {
            error_log('Quotes Google sign-in: token exchange or verification failed (' . get_class($error) . ').');
        }
    }
    query('UPDATE customer_google_flows SET status = ?, google_subject = ?, email = ?, picture_url = ?, google_display_name = ?,
        mailbox_authoritative = ? WHERE state_hash = ?',
        [$status, $identity['subject'] ?? null, $identity['email'] ?? null, $identity['picture_url'] ?? null,
            $identity['display_name'] ?? null, (int) ($identity['mailbox_authoritative'] ?? false), $hash]);
}

function quotesGoogleCustomer(string $subject, string $email, ?string $displayName, bool $mailboxAuthoritative): ?array
{
    try {
        return transaction(static function () use ($subject, $email, $displayName, $mailboxAuthoritative): ?array {
            $linked = query('SELECT u.id, u.active, u.role, u.access_version FROM customer_google_identities i
                JOIN users u ON u.id = i.user_id WHERE i.google_subject = ?', [$subject])->fetch();
            if ($linked) {
                if (!(bool) $linked['active'] || $linked['role'] !== 'customer') {
                    throw new InputError('Google sign-in is unavailable for this account.', 403);
                }
                quotesGoogleImportDisplayName((int) $linked['id'], $displayName);
                return ['user_id' => (int) $linked['id'], 'access_version' => (int) $linked['access_version'], 'new' => false];
            }
            $existing = query('SELECT id FROM users WHERE email = ?', [$email])->fetchColumn();
            if ($existing !== false) {
                $hint = quotesGoogleLinkedSubject((int) $existing) === null
                    ? ' Sign in with your password, then choose Link Google account in Manage Account.' : '';
                throw new InputError('An account already uses this email.' . $hint, 409);
            }
            if (!$mailboxAuthoritative) {
                return null;
            }
            $id = createQuotesCustomer($displayName ?? '', $email, password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT));
            query('INSERT INTO customer_google_identities (google_subject, user_id) VALUES (?, ?)', [$subject, $id]);
            return ['user_id' => $id, 'access_version' => 0, 'new' => true];
        });
    } catch (PDOException $error) {
        if ((int) ($error->errorInfo[1] ?? 0) === 1062) {
            throw new InputError('The account changed while signing in. Start Google sign-in again.', 409);
        }
        throw $error;
    }
}

function quotesGoogleLink(array $user, array $identity): void
{
    if (($user['role'] ?? null) !== 'customer' || $identity['user_id'] !== (int) $user['id']
        || $identity['email'] !== $user['email'] || $identity['expires'] <= time()) {
        throw new InputError('This Google account can’t be linked. Use the verified email for your signed-in customer account and start again.', 403);
    }
    try {
        $linked = query('INSERT INTO customer_google_identities (google_subject, user_id)
            SELECT ?, id FROM users WHERE id = ? AND role = ? AND active = TRUE AND email = ?',
            [$identity['subject'], $user['id'], 'customer', $identity['email']]);
        if (!$linked->rowCount()) {
            throw new InputError('Your account changed. Start again from the Account menu.', 409);
        }
    } catch (PDOException $error) {
        if ((int) ($error->errorInfo[1] ?? 0) === 1062) {
            throw new InputError('A Google account is already linked. Contact support if you need to change it.', 409);
        }
        throw $error;
    }
}

function quotesGoogleUnlink(int $userId, string $subject, string $password): void
{
    $replacement = password_hash($password, PASSWORD_DEFAULT);
    transaction(static function () use ($userId, $subject, $replacement): void {
        $hash = query("SELECT password_hash FROM users WHERE id = ? AND active = TRUE AND role = 'customer'", [$userId])->fetchColumn();
        if ($hash === false) {
            throw new InputError('Your account changed. Open Manage Account and try again.', 409);
        }
        $update = query('CALL change_quotes_account_password(?, ?, ?)', [$userId, $hash, $replacement]);
        $changed = (int) $update->fetchColumn();
        $update->closeCursor();
        $unlink = query('CALL disconnect_quotes_google_account(?, ?)', [$userId, $subject]);
        $removed = (int) $unlink->fetchColumn();
        $unlink->closeCursor();
        if (!$changed || !$removed) {
            throw new InputError('Your account changed. Open Manage Account and try again.', 409);
        }
    });
}
