<?php
declare(strict_types=1);

function paddleCustomerPortalOverview(string $environment, string $customerId, array $settings, ?callable $request = null): string
{
    $host = match ($environment) {
        'live' => 'customer-portal.paddle.com',
        'sandbox' => 'sandbox-customer-portal.paddle.com',
    };
    $request ??= 'paddleCommerceRequest';
    // An overview session does not need a subscription deep link.
    $result = $request($environment, '/customers/' . $customerId . '/portal-sessions', $settings, new stdClass(), 4500, 'POST');
    [$status, $response] = $result;
    $url = $response['data']['urls']['general']['overview'] ?? null;
    $failure = match (true) {
        $status !== 201 => 'session request',
        ($response['data']['customer_id'] ?? null) !== $customerId => 'customer validation',
        !is_string($url) || !paddleCustomerPortalOverviewUrl($url, $host) => 'overview URL validation',
        default => null,
    };
    if ($failure !== null) {
        $code = $response['error']['code'] ?? null;
        $providerCode = is_string($code) && preg_match('/\A[a-z]+(?:_[a-z]+){0,8}\z/D', $code) ? $code : 'none';
        error_log(sprintf('Quotes Paddle %s portal %s failed (HTTP %d, provider code %s, transport code %d).',
            $environment, $failure, $status, $providerCode, $result[2] ?? 0));
        $message = $environment === 'sandbox' ? 'The Paddle Sandbox customer portal is temporarily unavailable.'
            : 'The billing portal is temporarily unavailable.';
        throw new InputError($message, 503);
    }
    return $url;
}

function paddleCustomerPortalOverviewUrl(string $url, string $host): bool
{
    if (preg_match('/[\x00-\x20\x7f]/', $url)) {
        return false;
    }
    $parts = parse_url($url);
    if (($parts['scheme'] ?? null) !== 'https' || ($parts['host'] ?? null) !== $host
        || isset($parts['user']) || isset($parts['pass']) || isset($parts['port']) || isset($parts['fragment'])
        || !preg_match('/\A\/cpl_[a-z0-9]{26}\z/D', $parts['path'] ?? '')) {
        return false;
    }
    parse_str($parts['query'] ?? '', $query);
    return ($query['action'] ?? null) === 'overview' && is_string($query['token'] ?? null) && $query['token'] !== '';
}
