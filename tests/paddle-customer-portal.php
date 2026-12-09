<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/app/common.php';
require dirname(__DIR__) . '/app/paddle-customer-portal.php';

$customer = 'ctm_' . str_repeat('a', 26);
$other = 'ctm_' . str_repeat('b', 26);
$path = '/cpl_' . str_repeat('c', 26);
$overview = static fn(string $host): string => "https://$host$path?action=overview&token=fixture";
$hosts = ['live' => 'customer-portal.paddle.com', 'sandbox' => 'sandbox-customer-portal.paddle.com'];
$record = static fn(string $owner, string $url): array => [
    'data' => ['customer_id' => $owner, 'urls' => ['general' => ['overview' => $url]]],
];
$logPath = tempnam(sys_get_temp_dir(), 'portal-test');
if ($logPath === false) {
    throw new RuntimeException('Could not allocate the portal test log.');
}
$priorLogPath = ini_set('error_log', $logPath);
try {
    foreach ($hosts as $environment => $host) {
        $url = $overview($host);
        $settings = ['api_key' => 'fixture'];
        $request = static function ($env, $requestPath, $credentials, $body, $timeout, $method)
            use ($environment, $customer, $settings, $record, $url): array {
            if ($env !== $environment || $requestPath !== '/customers/' . $customer . '/portal-sessions'
                || $credentials !== $settings || jsonValue($body) !== '{}' || $method !== 'POST' || $timeout !== 4500) {
                throw new RuntimeException('Expected an overview-only POST for the bound Paddle customer.');
            }
            return [201, $record($customer, $url), 0];
        };
        if (paddleCustomerPortalOverview($environment, $customer, $settings, $request) !== $url) {
            throw new RuntimeException('The expected environment did not produce an overview.');
        }

        $failureCases = [
            'session request' => [403, ['error' => ['code' => 'forbidden', 'detail' => 'fixture secret detail']], 0],
            'customer validation' => [201, $record($other, $url), 0],
            'overview URL validation' => [201, $record($customer, $overview($hosts[$environment === 'live' ? 'sandbox' : 'live'])), 0],
            'missing token' => [201, $record($customer, "https://$host$path?action=overview"), 0],
            'deep link' => [201, $record($customer, "https://$host$path?action=cancel_subscription&token=fixture"), 0],
        ];
        foreach ($failureCases as $case => $response) {
            try {
                paddleCustomerPortalOverview($environment, $customer, $settings, static fn() => $response);
                throw new RuntimeException("Unexpected $environment overview for case $case.");
            } catch (InputError $error) {
                if ($error->status !== 503) {
                    throw $error;
                }
            }
        }
    }
    $log = file_get_contents($logPath);
    foreach (['session request failed (HTTP 403, provider code forbidden', 'customer validation failed', 'overview URL validation failed'] as $part) {
        if (!str_contains($log, $part)) {
            throw new RuntimeException('Missing sanitized phase diagnostic.');
        }
    }
    foreach ([$customer, $other, 'token=', 'fixture secret detail'] as $private) {
        if (str_contains($log, $private)) {
            throw new RuntimeException('The portal diagnostic logged private data.');
        }
    }
} finally {
    if (is_string($priorLogPath)) {
        ini_set('error_log', $priorLogPath);
    }
    unlink($logPath);
}

echo "PASS Live and Sandbox overview-only sessions, ownership, URL validation and sanitized diagnostics\n";
