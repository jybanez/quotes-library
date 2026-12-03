<?php
declare(strict_types=1);

function customerKeyList(): array
{
    return ['keys' => query("SELECT id, CONCAT('qk_', prefix) AS prefix, label, created_at, expires_on,
        revoked_at, rate_limit_per_minute,
        CASE WHEN revoked_at IS NOT NULL THEN 'revoked'
            WHEN expires_on < UTC_DATE() THEN 'expired' ELSE 'active' END AS status
        FROM api_keys WHERE user_id = ? ORDER BY id DESC", [userId()])->fetchAll()];
}

function lockActiveCustomer(): void
{
    if (!query("SELECT id FROM users WHERE id = ? AND active = TRUE AND role = 'customer' FOR SHARE", [userId()])->fetchColumn()) {
        throw new InputError('An active customer account is required.', 403);
    }
}

function createCustomerKey(array $data): array
{
    $label = input($data, 'label', 100, true);
    $expiry = input($data, 'expires_on', 10);
    if ($expiry !== '' && (!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $expiry, $date)
        || !checkdate((int) $date[2], (int) $date[3], (int) $date[1]) || $expiry < gmdate('Y-m-d'))) {
        throw new InputError('Choose today or a future UTC expiry date.');
    }
    return transaction(function () use ($label, $expiry): array {
        lockActiveCustomer();
        $prefix = bin2hex(random_bytes(12));
        $key = 'qk_' . $prefix . '_' . bin2hex(random_bytes(32));
        query('INSERT INTO api_keys (user_id, prefix, secret_hash, label, expires_on)
            VALUES (?, ?, UNHEX(?), ?, ?)', [userId(), $prefix, hash('sha256', $key), $label, $expiry ?: null]);
        $id = (int) db()->lastInsertId();
        query("INSERT INTO api_key_events (key_id, actor_id, action) VALUES (?, ?, 'created')", [$id, userId()]);
        return ['id' => $id, 'prefix' => 'qk_' . $prefix, 'key' => $key];
    });
}

function revokeCustomerKey(int $id): void
{
    transaction(function () use ($id): void {
        lockActiveCustomer();
        $key = query('SELECT id, revoked_at FROM api_keys WHERE id = ? AND user_id = ? FOR UPDATE',
            [$id, userId()])->fetch();
        if (!$key) {
            throw new InputError('API key not found.', 404);
        }
        if ($key['revoked_at'] === null) {
            query('UPDATE api_keys SET revoked_at = UTC_TIMESTAMP(6) WHERE id = ?', [$id]);
            query("INSERT INTO api_key_events (key_id, actor_id, action) VALUES (?, ?, 'revoked')", [$id, userId()]);
        }
    });
}

function requireCustomerBearer(string $authorization): void
{
    if (!preg_match('/\A(?i:Bearer) (qk_([0-9a-f]{24})_[0-9a-f]{64})\z/D', $authorization, $match)) {
        unauthorizedCustomerKey();
    }
    $digest = hash('sha256', $match[1]);
    $prefix = $match[2];
    $quota = transaction(function () use ($digest, $prefix): ?array {
        $key = query("SELECT k.id, k.user_id, HEX(k.secret_hash) AS secret_hash, k.rate_limit_per_minute
            FROM api_keys k JOIN users u ON u.id = k.user_id
            WHERE k.prefix = ? AND k.revoked_at IS NULL AND (k.expires_on IS NULL OR k.expires_on >= UTC_DATE())
                AND u.active = TRUE AND u.role = 'customer' FOR SHARE", [$prefix])->fetch();
        if (!$key || !hash_equals(strtolower($key['secret_hash']), $digest)) {
            return null;
        }

        requireCustomerFeature((int) $key['user_id'], 'api-keys');

        query('INSERT INTO api_key_windows (key_id, window_start, hits) VALUES (?, 0, 0)
            ON DUPLICATE KEY UPDATE key_id = api_key_windows.key_id', [$key['id']]);
        $bucket = query('SELECT window_start, hits, UNIX_TIMESTAMP() AS now_seconds
            FROM api_key_windows WHERE key_id = ?', [$key['id']])->fetch();
        $now = (int) $bucket['now_seconds'];
        $minute = intdiv($now, 60) * 60;
        $used = (int) $bucket['window_start'] === $minute ? (int) $bucket['hits'] : 0;
        $limit = (int) $key['rate_limit_per_minute'];
        $allowed = $used < $limit;
        if ($allowed) {
            ++$used;
            query('UPDATE api_key_windows SET window_start = ?, hits = ? WHERE key_id = ?', [$minute, $used, $key['id']]);
        }
        return ['limit' => $limit, 'remaining' => max(0, $limit - $used), 'reset' => $minute + 60, 'allowed' => $allowed];
    });
    if ($quota === null) {
        unauthorizedCustomerKey();
    }
    header('X-RateLimit-Limit: ' . $quota['limit']);
    header('X-RateLimit-Remaining: ' . $quota['remaining']);
    header('X-RateLimit-Reset: ' . $quota['reset']);
    if (!$quota['allowed']) {
        header('Retry-After: ' . max(1, $quota['reset'] - time()));
        throw new InputError('Rate limit exceeded.', 429);
    }
}

function unauthorizedCustomerKey(): never
{
    header('WWW-Authenticate: Bearer realm="quotes-v1"');
    throw new InputError('A valid customer API key is required.', 401);
}
