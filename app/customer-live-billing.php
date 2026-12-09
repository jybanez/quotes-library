<?php
declare(strict_types=1);

require_once __DIR__ . '/server-configuration.php';

function customerLiveBillingCustomer(int $userId): ?string
{
    $customerId = query(
        "SELECT binding.customer_id
         FROM paddle_live_customer_bindings binding
         JOIN users ON users.id = binding.user_id
         WHERE binding.user_id = ? AND users.role = 'customer' AND users.active = TRUE",
        [$userId]
    )->fetchColumn();
    return paddleSandboxId($customerId, 'ctm') ? $customerId : null;
}

function customerLiveBillingPortal(int $userId, ?callable $request = null): string
{
    $customerId = customerLiveBillingCustomer($userId);
    if ($customerId === null) {
        throw new InputError('Billing link not found.', 404);
    }
    $key = customerLiveBillingApiKey();
    if ($key === null) {
        throw new InputError('The billing portal is temporarily unavailable.', 503);
    }

    $request ??= 'paddleCommerceRequest';
    [$status, $response] = $request(
        'live', '/customers/' . $customerId . '/portal-sessions',
        ['api_key' => $key], new stdClass(), 4500, 'POST'
    );
    $url = $response['data']['urls']['general']['overview'] ?? null;
    if ($status !== 201 || ($response['data']['customer_id'] ?? null) !== $customerId
        || !is_string($url) || !customerLiveBillingPortalUrl($url)) {
        error_log('Quotes Paddle Live portal session failed (HTTP ' . $status . ').');
        throw new InputError('The billing portal is temporarily unavailable.', 503);
    }
    return $url;
}

function customerLiveBillingApiKey(): ?string
{
    $encrypted = query('SELECT paddle_live FROM managed_server_configuration WHERE id = 1')->fetchColumn();
    $credentials = json_decode(
        openServerConfigurationCredential('paddle_live', is_string($encrypted) ? $encrypted : null) ?? '{}',
        true,
        flags: JSON_THROW_ON_ERROR
    );
    $key = $credentials['api_key'] ?? null;
    return is_string($key) && str_starts_with($key, 'pdl_live_apikey_') ? $key : null;
}

function customerLiveBillingPortalUrl(string $url): bool
{
    if (preg_match('/[\x00-\x20\x7f]/', $url)) {
        return false;
    }
    $parts = parse_url($url);
    if (($parts['scheme'] ?? null) !== 'https' || ($parts['host'] ?? null) !== 'customer-portal.paddle.com'
        || isset($parts['user']) || isset($parts['pass']) || isset($parts['port']) || isset($parts['fragment'])
        || !preg_match('/\A\/cpl_[a-z0-9]{26}\z/D', $parts['path'] ?? '')) {
        return false;
    }
    parse_str($parts['query'] ?? '', $query);
    return ($query['action'] ?? null) === 'overview' && is_string($query['token'] ?? null) && $query['token'] !== '';
}
