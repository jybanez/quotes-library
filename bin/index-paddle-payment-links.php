<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || !in_array($argv[1] ?? null, ['sandbox', 'live'], true)
    || (isset($argv[2]) && $argv[2] !== '--write') || count($argv) > 3) {
    fwrite(STDERR, "Usage: php bin/index-paddle-payment-links.php sandbox|live [--write]\n");
    exit(2);
}

ini_set('zend.exception_ignore_args', '1');
require dirname(__DIR__) . '/app/common.php';
require dirname(__DIR__) . '/app/paddle-payment-link.php';

$environment = $argv[1];
$write = ($argv[2] ?? null) === '--write';
$accounts = $environment === 'sandbox' ? 'paddle_sandbox_accounts' : 'paddle_live_accounts';
$settings = $environment === 'sandbox' ? paddleSandboxConfiguration() : ['api_key' => customerLiveBillingApiKey()];
if (empty($settings['api_key'])) {
    fwrite(STDERR, "The selected Paddle environment is unavailable.\n");
    exit(1);
}
$bindings = query("SELECT a.subscription_id, a.subscription_customer FROM $accounts a
    JOIN users u ON u.id = a.user_id WHERE a.subscription_id IS NOT NULL AND a.subscription_customer IS NOT NULL
      AND u.active = TRUE AND u.role = 'customer'")->fetchAll();

$links = 0;
try {
    foreach ($bindings as $binding) {
        $filter = ['subscription_id' => $binding['subscription_id'], 'customer_id' => $binding['subscription_customer'],
            'status' => 'ready,billed,past_due', 'per_page' => 30];
        do {
            [$http, $response] = paddleCommerceRequest($environment, '/transactions?' . http_build_query($filter),
                $settings, null, 8000, 'GET');
            $page = $response['data'] ?? null;
            $more = $response['meta']['pagination']['has_more'] ?? null;
            if ($http !== 200 || !is_array($page) || !is_bool($more)) {
                throw new RuntimeException('Could not list provider transactions.');
            }
            foreach ($page as $payment) {
                if (($payment['subscription_id'] ?? null) !== $binding['subscription_id']
                    || ($payment['customer_id'] ?? null) !== $binding['subscription_customer']
                    || !paddleSandboxId($payment['id'] ?? null, 'txn') || !paddleSubscriptionPaymentLinkOpen($payment)) {
                    continue;
                }
                if ($write) {
                    paddleRecordSubscriptionPaymentLink($environment, $payment);
                }
                $links++;
            }
            if ($more) {
                $after = ($page === [] ? null : $page[array_key_last($page)]['id'] ?? null);
                if (!paddleSandboxId($after, 'txn') || $after === ($filter['after'] ?? null)) {
                    throw new RuntimeException('Invalid provider pagination.');
                }
                $filter['after'] = $after;
            }
        } while ($more);
    }
} catch (Throwable $error) {
    fwrite(STDERR, "Indexing stopped. Check connectivity and permissions, then run the same environment again.\n");
    exit(1);
}
echo jsonValue(['environment' => $environment, 'mode' => $write ? 'write' : 'dry-run',
    'subscription_bindings' => count($bindings), 'eligible_payment_links' => $links]), PHP_EOL;
