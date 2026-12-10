<?php
declare(strict_types=1);

require_once __DIR__ . '/server-configuration.php';
require_once __DIR__ . '/product-catalog.php';
require_once __DIR__ . '/discount-campaign-checkout.php';

const PADDLE_SANDBOX_STORAGE_MAX = 100;
const PADDLE_SANDBOX_LIFECYCLE = [
    'subscription.activated', 'subscription.updated', 'subscription.canceled',
    'subscription.paused', 'subscription.resumed', 'subscription.past_due',
];

function paddleSandboxSettings(): ?array
{
    $settings = paddleSandboxConfiguration();
    return ($settings['enabled'] ?? false) ? $settings : null;
}

function billingCheckoutSettings(?array $sandbox): array
{
    $saved = managedServerConfiguration()['billing_checkout'];
    if ($saved === null) {
        return ['gateway' => 'paddle', 'mode' => 'sandbox', 'enabled' => (bool) ($sandbox['enabled'] ?? false)];
    }
    $checkout = json_decode($saved, true, flags: JSON_THROW_ON_ERROR);
    return ['gateway' => $checkout['gateway'], 'mode' => $checkout['mode'], 'enabled' => $checkout['enabled']];
}

function billingCheckoutLabel(array $checkout): string
{
    return ['paddle' => 'Paddle'][$checkout['gateway']] . ' · ' . ucfirst($checkout['mode'])
        . ($checkout['enabled'] ? ' · Checkout On' : ' · Checkout Off');
}

function paddleSandboxNewCheckoutSettings(): ?array
{
    $settings = paddleSandboxSettings();
    if ($settings === null) return null;
    $checkout = billingCheckoutSettings($settings);
    return $checkout['gateway'] === 'paddle' && $checkout['mode'] === 'sandbox' && $checkout['enabled'] ? $settings : null;
}

function paddleSandboxConfiguration(): ?array
{
    static $loaded = false, $settings = null;
    if (!$loaded) {
        $loaded = true;
        $bytes = managedServerCredential('paddle_sandbox');
        if ($bytes === null) {
            $path = databaseConfig()['paddle_sandbox_file'] ?? null;
            if (!is_string($path) || $path === '') {
                return null;
            }
            $resolved = realpath($path);
            $root = strtolower(str_replace('\\', '/', dirname(__DIR__))) . '/';
            $outsideApp = $resolved !== false && !str_starts_with(strtolower(str_replace('\\', '/', $resolved)), $root);
            $bytes = $outsideApp && is_file($resolved) && is_readable($resolved) ? file_get_contents($resolved) : false;
        }
        $settings = paddleSandboxParseConfiguration(is_string($bytes) ? $bytes : '');
    }
    return $settings;
}

function paddleSandboxParseConfiguration(string $bytes): array
{
    $value = json_decode($bytes, true);
    if (!is_array($value) || !is_bool($value['enabled'] ?? null)) {
        throw new RuntimeException('The configured Paddle Sandbox settings are unavailable or invalid.');
    }
    if (!$value['enabled']) {
        return $value;
    }
    if (!is_string($value['api_key'] ?? null) || !str_starts_with($value['api_key'], 'pdl_sdbx_apikey_')
        || !is_string($value['client_token'] ?? null) || !str_starts_with($value['client_token'], 'test_')
        || !is_string($value['webhook_secret'] ?? null) || strlen($value['webhook_secret']) < 16
        || !is_string($value['checkout_origin'] ?? null)
        || !preg_match('#\Ahttps://[a-z0-9.-]+(?::[0-9]{1,5})?\z#D', $value['checkout_origin'])) {
        throw new RuntimeException('The enabled Paddle Sandbox settings are incomplete.');
    }
    return $value;
}

function paddleSandboxRequestOriginMatches(array $settings): bool
{
    return strtolower($_SERVER['HTTPS'] ?? '') === 'on'
        && 'https://' . strtolower($_SERVER['HTTP_HOST'] ?? '') === $settings['checkout_origin'];
}

function paddleSandboxOverlayPolicy(string $otherFrameSources = ''): string
{
    return "; script-src 'self' https://cdn.paddle.com; connect-src 'self' https://*.paddle.com"
        . "; frame-src https://sandbox-buy.paddle.com" . $otherFrameSources
        . "; style-src-elem 'self' https://sandbox-cdn.paddle.com 'unsafe-inline'; style-src-attr 'unsafe-inline'";
}

function paddleSandboxPlan(int $userId): ?string
{
    return paddleSandboxEntitlement($userId)['plan_product_id'] ?? null;
}

function paddleSandboxEntitlement(int $userId): ?array
{
    if (paddleSandboxSettings() === null) {
        return null;
    }
    return query("SELECT CAST(a.plan_product_id AS CHAR) AS plan_product_id, a.storage_units, a.storage_gb,
        IF(a.plan_product_id IS NULL,NULL,a.base_storage_gb) AS base_storage_gb,
        IF(a.plan_product_id IS NULL,NULL,a.plan_offer_id) AS plan_offer_id FROM paddle_sandbox_accounts a JOIN users u ON u.id = a.user_id
        WHERE a.user_id = ? AND a.subscription_id IS NOT NULL AND u.active = TRUE AND u.role = 'customer'",
        [$userId])->fetch() ?: null;
}

function paddleSandboxMatchesCheckout(array $entity, array $account): bool
{
    $reference = paddleSandboxReference($entity);
    return ($entity['id'] ?? null) === $account['checkout_transaction']
        && ($entity['origin'] ?? null) === 'api'
        && ($entity['collection_mode'] ?? null) === 'automatic'
        && $reference !== null && $reference === $account['checkout_ref']
        && paddleSandboxPrice($entity) === $account['checkout_price']
        && ($account['subscription_customer'] === null || ($entity['customer_id'] ?? null) === $account['subscription_customer']);
}

function paddleCheckoutIsUnpaid(array $entity): bool
{
    return array_key_exists('subscription_id', $entity) && $entity['subscription_id'] === null
        && paddleCheckoutHasNoPendingPayment($entity);
}

function paddleCheckoutHasNoPendingPayment(array $entity): bool
{
    $payments = $entity['payments'] ?? null;
    if (!is_array($payments) || !array_is_list($payments)) {
        return false;
    }
    foreach ($payments as $payment) {
        if (!in_array($payment['status'] ?? null, ['canceled', 'error', 'dropped'], true)) {
            return false;
        }
    }
    return true;
}

function paddleSandboxExistingCheckout(array $account, string $price, array $settings, callable $request,
    string $country = '', string $currency = 'USD', ?string $discountRef = null): ?string
{
    $id = $account['checkout_transaction'];
    $path = '/transactions/' . $id;
    [$http, $response] = $request($path, $settings, null, 5000);
    $existing = $response['data'] ?? [];
    $legacyUnassigned = is_array($existing) && array_key_exists('customer_id', $existing)
        && $existing['customer_id'] === null && $account['subscription_customer'] !== null;
    $identity = $legacyUnassigned ? array_replace($account, ['subscription_customer' => null]) : $account;
    if ($http !== 200 || !is_array($existing) || !paddleSandboxMatchesCheckout($existing, $identity)) {
        paddleSandboxLogFailure('existing checkout verification', $http, $response);
        throw new InputError('Paddle Sandbox could not verify your previous checkout. Try again.', 503);
    }
    $status = $existing['status'] ?? null;
    if (!in_array($status, ['draft', 'ready', 'canceled'], true) || !paddleCheckoutIsUnpaid($existing)) {
        throw new InputError('A Sandbox payment may still be processing. Check Billing before trying again.', 409);
    }
    if ($status === 'canceled') {
        discountCampaignSettle('sandbox', (int) $account['user_id'], $existing, false);
        return null;
    }
    if (!$legacyUnassigned && discountCampaignReference($existing) === $discountRef && $account['checkout_price'] === $price && ($account['checkout_country'] ?? '') === $country
        && ($account['checkout_currency'] ?? 'USD') === $currency) {
        return $id;
    }
    // Let Paddle arbitrate a simultaneous payment and cancellation before replacing the local binding.
    [$http, $response] = $request($path, $settings, ['status' => 'canceled'], 8000, 'PATCH');
    $canceled = $response['data'] ?? [];
    if ($http !== 200 || !is_array($canceled) || ($canceled['status'] ?? null) !== 'canceled'
        || !paddleSandboxMatchesCheckout($canceled, $identity) || !paddleCheckoutIsUnpaid($canceled)) {
        paddleSandboxLogFailure('checkout cancellation', $http, $response);
        throw new InputError('Paddle Sandbox could not confirm the previous checkout was canceled. Try again after it finishes.', 409);
    }
    discountCampaignSettle('sandbox', (int) $account['user_id'], $canceled, false);
    return null;
}

function paddleSandboxCheckout(int $userId, string $plan, ?callable $request = null, string $country = '',
    ?array $discount = null): array
{
    $settings = paddleSandboxNewCheckoutSettings();
    if ($settings === null) {
        throw new InputError('Page not found.', 404);
    }
    if (!commerceProductId($plan)) {
        throw new InputError('Choose an available subscription plan.');
    }
    $request ??= 'paddleSandboxRequest';
    return transaction(static function () use ($userId, $plan, $settings, $request, $country, $discount): array {
        if (query('SELECT status FROM commerce_products WHERE id=CAST(CAST(? AS CHAR) AS UNSIGNED) FOR SHARE', [$plan])->fetchColumn() !== 'active') {
            throw new InputError('Choose an available subscription plan.');
        }
        sandboxCatalog(refresh: true);
        $price = sandboxPlanOffers()[$plan]['id'] ?? null;
        if ($price === null) {
            throw new InputError('Choose an available subscription plan.');
        }
        $offer = sandboxPlanOffer($plan);
        $currency = commerceOfferUnitPrice($offer, $country)['currency_code'];
        $email = query("SELECT email FROM users WHERE id = ? AND role = 'customer' AND active = TRUE FOR SHARE", [$userId])->fetchColumn();
        if ($email === false) {
            throw new InputError('Page not found.', 404);
        }
        query('INSERT INTO paddle_sandbox_accounts (user_id) VALUES (?)
            ON DUPLICATE KEY UPDATE user_id = paddle_sandbox_accounts.user_id', [$userId]);
        $account = query('SELECT * FROM paddle_sandbox_accounts WHERE user_id = ? FOR UPDATE', [$userId])->fetch();
        if ($account['subscription_id'] !== null && $account['subscription_status'] !== 'canceled') {
            throw new InputError('Cancel the existing Sandbox subscription before starting another checkout.', 409);
        }
        // Returning checkouts use the provider customer already attached to their transaction.
        $prefill = $account['subscription_customer'] === null ? ['customer' => ['email' => $email]] : [];
        if ($country !== '' && isset($prefill['customer'])) {
            $prefill['customer']['address'] = ['countryCode' => $country];
        }
        if ($account['checkout_transaction'] !== null) {
            $existing = paddleSandboxExistingCheckout($account, $price, $settings, $request, $country, $currency, $discount['reference'] ?? null);
            if ($existing !== null) {
                return ['transactionId' => $existing] + $prefill;
            }
        } elseif ($account['checkout_ref'] !== null) {
            throw new InputError('Paddle Sandbox could not verify your previous checkout. Check Billing before trying again.', 409);
        }
        if (($discount['transaction_id'] ?? null) !== null) {
            throw new InputError('The reserved discount checkout could not be reopened. Try again.', 409);
        }
        $reference = bin2hex(random_bytes(32));
        $body = ['items' => [['price_id' => $price, 'quantity' => 1]], 'currency_code' => $currency,
            'custom_data' => ['quotes_sandbox_checkout' => $reference], 'collection_mode' => 'automatic'];
        if ($account['subscription_customer'] !== null) {
            $body['customer_id'] = $account['subscription_customer'];
        }
        if ($discount !== null) {
            $body['discount_id'] = $discount['discount_id'];
            $body['custom_data']['quotes_discount'] = $discount['reference'];
        }
        [$status, $response] = $request('/transactions', $settings, $body, 8000);
        $id = $response['data']['id'] ?? null;
        if ($status !== 201 || !paddleSandboxId($id, 'txn')
            || ($account['subscription_customer'] !== null && ($response['data']['customer_id'] ?? null) !== $account['subscription_customer'])) {
            paddleSandboxLogFailure('checkout creation', $status, $response);
            throw new InputError($status === 403 ? 'Sandbox checkout is temporarily unavailable.' :
                'Paddle Sandbox could not prepare this checkout.', 503);
        }
        discountCampaignBind('sandbox', $userId, $discount, $response['data']);
        $includedStorage = commercePlanIncludedStorage((string) $plan, $offer);
        query('UPDATE paddle_sandbox_accounts SET checkout_ref = ?, checkout_price = ?,
            checkout_transaction = ?, checkout_expires_at = NULL, checkout_storage_gb = ?, checkout_country = ?, checkout_currency = ?
            WHERE user_id = ?', [$reference, $price, $id, $includedStorage, $country ?: null, $currency, $userId]);
        return ['transactionId' => $id] + $prefill;
    });
}

function paddleSandboxVerify(string $body, string $header, string $secret, int $now): void
{
    $times = [];
    $signatures = [];
    foreach (explode(';', $header) as $part) {
        [$name, $value] = array_pad(explode('=', trim($part), 2), 2, '');
        if ($name === 'ts') {
            $times[] = $value;
        } elseif ($name === 'h1') {
            $signatures[] = $value;
        }
    }
    if (count($times) === 1 && preg_match('/\A[0-9]{10}\z/D', $times[0]) && abs($now - (int) $times[0]) <= 5) {
        $expected = hash_hmac('sha256', $times[0] . ':' . $body, $secret);
        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return;
            }
        }
    }
    throw new InputError('Invalid Paddle signature.', 401);
}

function paddleSandboxId(mixed $value, string $prefix): bool
{
    return is_string($value) && preg_match('/\A' . $prefix . '_[a-z0-9]{26}\z/D', $value) === 1;
}

function paddleSandboxRequest(string $path, array $settings, ?array $body = null, int $timeout = 1800,
    string $method = 'POST', int $connectTimeout = 1500): array
{
    return paddleCommerceRequest('sandbox', $path, $settings, $body, $timeout, $method, $connectTimeout);
}

function paddleCommerceRequest(string $environment, string $path, array $settings, array|stdClass|null $body,
    int $timeout, string $method, int $connectTimeout = 1500): array
{
    [$baseUrl, $keyPrefix] = match ($environment) {
        'sandbox' => ['https://sandbox-api.paddle.com', 'pdl_sdbx_apikey_'],
        'live' => ['https://api.paddle.com', 'pdl_live_apikey_'],
    };
    if (!str_starts_with($settings['api_key'] ?? '', $keyPrefix)) {
        throw new RuntimeException('Paddle credentials do not match the provider environment.');
    }
    $curl = curl_init($baseUrl . $path);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_PROTOCOLS_STR => 'https',
        CURLOPT_CONNECTTIMEOUT_MS => min($connectTimeout, intdiv($timeout, 2)),
        CURLOPT_TIMEOUT_MS => $timeout,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $settings['api_key'], 'Paddle-Version: 1',
            'Accept: application/json', 'Content-Type: application/json'],
    ]);
    if ($body !== null) {
        curl_setopt_array($curl, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_POSTFIELDS => jsonValue($body)]);
    }
    if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
        curl_setopt($curl, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
    }
    $checkoutOperation = match (true) {
        $method === 'POST' && $path === '/transactions' => 'draft creation',
        $method === 'POST' && $path === '/customers' => 'customer creation',
        $method === 'GET' && str_starts_with($path, '/customers?email=') => 'customer lookup',
        $method === 'GET' && str_starts_with($path, '/customers/') => 'customer verification',
        $method === 'PATCH' && str_starts_with($path, '/customers/') => 'customer name sync',
        $environment === 'live' && $method === 'GET' && str_starts_with($path, '/transactions/') => 'transaction verification',
        $environment === 'live' && $method === 'PATCH' && str_starts_with($path, '/transactions/') => 'draft cancellation',
        default => null,
    };
    $requestId = null;
    if ($checkoutOperation !== null) {
        curl_setopt($curl, CURLOPT_HEADERFUNCTION, static function (CurlHandle $handle, string $line) use (&$requestId): int {
            if (preg_match('/\A(?:x-paddle-request-id|paddle-request-id|x-request-id):\s*([0-9a-f-]{36})\s*\z/iD', $line, $matches)) {
                $requestId = $matches[1];
            }
            return strlen($line);
        });
    }
    $body = curl_exec($curl);
    $payload = is_string($body) ? json_decode($body, true) : null;
    $http = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $errno = curl_errno($curl);
    $expected = $method === 'POST' ? 201 : 200;
    if ($checkoutOperation !== null && ($http !== $expected || $errno !== 0
        || ($checkoutOperation === 'draft creation' && !paddleSandboxId($payload['data']['id'] ?? null, 'txn')))) {
        paddleLogCheckoutTransport($curl, $environment, $checkoutOperation, $http, $errno,
            $payload['meta']['request_id'] ?? $requestId, $payload['error']['code'] ?? null);
    }
    return [$http, is_array($payload) ? $payload : [], $errno];
}

function paddleLogCheckoutTransport(CurlHandle $curl, string $environment, string $operation, int $http, int $errno,
    mixed $requestId, mixed $errorCode): void
{
    $fields = ['http' => $http, 'curl_errno' => $errno];
    foreach ([
        'dns_ms' => CURLINFO_NAMELOOKUP_TIME_T,
        'connect_ms' => CURLINFO_CONNECT_TIME_T,
        'tls_ms' => CURLINFO_APPCONNECT_TIME_T,
        'first_byte_ms' => CURLINFO_STARTTRANSFER_TIME_T,
        'total_ms' => CURLINFO_TOTAL_TIME_T,
    ] as $field => $option) {
        $fields[$field] = round(curl_getinfo($curl, $option) / 1000, 1);
    }
    if (is_string($requestId) && preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/iD', $requestId)) {
        $fields['request_id'] = $requestId;
    }
    if (is_string($errorCode) && preg_match('/\A[a-z_0-9]{1,80}\z/D', $errorCode)) {
        $fields['error_code'] = $errorCode;
    }
    error_log('Quotes Paddle ' . ucfirst($environment) . ' ' . $operation . ' transport ' . jsonValue($fields));
}

function paddleSandboxRead(string $kind, string $id, array $settings, int $timeout = 1800): array
{
    if (!paddleSandboxId($id, match ($kind) { 'transactions' => 'txn', 'subscriptions' => 'sub' })) {
        throw new RuntimeException('Invalid Paddle Sandbox resource ID.');
    }
    [$status, $payload] = paddleSandboxRequest("/$kind/$id", $settings, timeout: $timeout);
    $data = $payload['data'] ?? null;
    if ($status !== 200 || !is_array($data) || ($data['id'] ?? null) !== $id) {
        throw new RuntimeException('Could not verify the Paddle Sandbox resource.');
    }
    return $data;
}

function paddleSandboxLogFailure(string $operation, int $status, array $response): void
{
    $code = $response['error']['code'] ?? '';
    $suffix = is_string($code) && preg_match('/\A[a-z_0-9]{1,80}\z/D', $code) ? ' (' . $code . ')' : '';
    error_log('Quotes Paddle Sandbox ' . $operation . ' HTTP ' . $status . $suffix);
}

function paddleSandboxPrice(array $entity): ?string
{
    $items = $entity['items'] ?? [];
    $item = $items[0] ?? [];
    if (!commerceCurrencySupported($entity['currency_code'] ?? null) || count($items) !== 1 || ($item['quantity'] ?? null) !== 1) {
        return null;
    }
    $price = $item['price']['id'] ?? null;
    return is_string($price) ? $price : null;
}

function paddleSandboxSubscriptionItems(array $subscription): ?array
{
    return paddleCommerceSubscriptionItems($subscription, sandboxCatalog());
}

function paddleCommerceSubscriptionItems(array $subscription, array $catalog): ?array
{
    if (!commerceCurrencySupported($subscription['currency_code'] ?? null)) {
        return null;
    }
    $parent = null;
    $items = [];
    foreach ($subscription['items'] ?? [] as $item) {
        $price = $item['price']['id'] ?? null;
        $quantity = $item['quantity'] ?? null;
        if (!paddleSandboxId($price, 'pri') || !is_int($quantity) || $quantity < 1 || isset($items[$price])) {
            return null;
        }
        $offerId = $catalog['prices'][$price] ?? null;
        if (($catalog['offers'][$offerId]['kind'] ?? null) === 'plan') {
            if ($parent !== null || $quantity !== 1) {
                return null;
            }
            $parent = $offerId;
        }
        $items[$price] = $quantity;
    }
    if ($parent === null) {
        return null;
    }
    return ['plan_product_id' => $catalog['offers'][$parent]['product_id'], 'parent' => $parent, 'items' => $items,
        'base_storage_gb' => (int) $catalog['offers'][$parent]['capacity_gb']]
        + paddleCommerceStorageSelection($items, $parent, $catalog);
}

function paddleSandboxStorageSelection(array $items, int $parent, array $prospective = []): array
{
    return paddleCommerceStorageSelection($items, $parent, sandboxCatalog(), $prospective);
}

function paddleCommerceStorageSelection(array $items, int $parent, array $catalog, array $prospective = []): array
{
    $gb = $units = 0;
    $unmapped = false;
    foreach ($items as $price => $quantity) {
        $id = $catalog['prices'][$price] ?? null;
        if ($id === $parent) {
            continue;
        }
        $rules = array_filter([
            $catalog['eligibility'][$id][$parent] ?? null,
            $catalog['addon_history'][$id][$parent] ?? null,
            $prospective[$id] ?? null,
        ]);
        if (($catalog['offers'][$id]['kind'] ?? null) !== 'storage'
            || !array_filter($rules, static fn(array $rule): bool => $quantity >= $rule['min_quantity'] && $quantity <= $rule['max_quantity'])) {
            $unmapped = true;
            continue;
        }
        $units += $quantity;
        $gb += (int) $catalog['offers'][$id]['capacity_gb'] * $quantity;
    }
    return ['storage_gb' => $gb, 'storage_units' => $units, 'unmapped' => $unmapped];
}

function paddleSandboxItemsFingerprint(array $items): string
{
    ksort($items);
    return hash('sha256', jsonValue($items));
}

function paddleSandboxReference(array $entity): ?string
{
    $value = $entity['custom_data']['quotes_sandbox_checkout'] ?? null;
    return is_string($value) && preg_match('/\A[a-f0-9]{64}\z/D', $value) ? $value : null;
}

function paddleSandboxTime(mixed $value): string
{
    if (!is_string($value) || !preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?Z\z/D', $value)) {
        throw new RuntimeException('Missing Paddle Sandbox resource timestamp.');
    }
    return (new DateTimeImmutable($value))->format('Y-m-d H:i:s.u');
}

function paddleSandboxApply(string $eventId, int $userId, array $subscription, ?array $checkout): string
{
    return transaction(static function () use ($eventId, $userId, $subscription, $checkout): string {
        $account = query('SELECT * FROM paddle_sandbox_accounts WHERE user_id = ? FOR UPDATE', [$userId])->fetch();
        if (!$account
            || !query("SELECT id FROM users WHERE id = ? AND role = 'customer' AND active = TRUE FOR SHARE", [$userId])->fetchColumn()) {
            return 'ignored';
        }
        if (query('SELECT event_id FROM paddle_sandbox_events WHERE event_id = ?', [$eventId])->fetchColumn()) {
            return 'duplicate';
        }
        if ($checkout !== null) {
            if ($account['checkout_ref'] !== $checkout['reference'] || $account['checkout_price'] !== $checkout['price']
                || ($account['checkout_transaction'] !== null ? $account['checkout_transaction'] !== $checkout['id']
                    : $checkout['created_at'] > $account['checkout_expires_at'])
                || ($account['subscription_customer'] !== null && $account['subscription_customer'] !== $subscription['customer_id'])
                || ($account['subscription_id'] !== null && $account['subscription_status'] !== 'canceled')) {
                return 'ignored';
            }
            if (query('SELECT user_id FROM paddle_sandbox_accounts WHERE subscription_customer = ? AND user_id <> ?',
                [$subscription['customer_id'], $userId])->fetchColumn()) {
                return 'ignored';
            }
        } elseif ($account['subscription_id'] !== $subscription['id']
            || $account['subscription_customer'] !== $subscription['customer_id']) {
            return 'ignored';
        }
        $updated = paddleSandboxTime($subscription['updated_at'] ?? null);
        $status = $subscription['status'] ?? null;
        if (!in_array($status, ['active', 'trialing', 'past_due', 'paused', 'canceled'], true)) {
            throw new RuntimeException('Unrecognized Paddle Sandbox subscription status.');
        }
        query('INSERT INTO paddle_sandbox_events (event_id, user_id) VALUES (?, ?)', [$eventId, $userId]);
        if ($checkout === null && $updated <= $account['subscription_updated_at']) {
            return 'stale';
        }
        $selection = $status === 'active' ? paddleCommerceSubscriptionItems($subscription, sandboxCatalog(refresh: true)) : null;
        $plan = $selection['plan_product_id'] ?? null;
        $needsReconciliation = $status === 'active' && ($selection === null || $selection['unmapped']);
        $fingerprint = $selection === null ? null : paddleSandboxItemsFingerprint($selection['items']);
        $baseStorage = $selection['base_storage_gb'] ?? $account['base_storage_gb'];
        $parent = $selection['parent'] ?? $account['plan_offer_id'];
        if ($selection !== null) {
            if ($checkout !== null && isset($selection['items'][$checkout['price']])) {
                $baseStorage = $account['checkout_storage_gb'] ?? $baseStorage;
            } elseif ($fingerprint === $account['change_pending'] && $account['change_storage_gb'] !== null) {
                $baseStorage = $account['change_storage_gb'];
            } elseif ($checkout === null && ((int) $account['plan_offer_id'] === $selection['parent']
                || ($account['plan_offer_id'] === null && (string) $account['plan_product_id'] === $selection['plan_product_id']))) {
                $baseStorage = $account['base_storage_gb'] ?? $baseStorage;
            }
        }
        $cancelEnd = ($subscription['scheduled_change']['action'] ?? null) === 'cancel'
            ? paddleSandboxTime($subscription['scheduled_change']['effective_at'] ?? null) : null;
        $clearCancellation = $checkout !== null || ($account['cancellation_requested_at'] !== null
            && $updated > $account['cancellation_requested_at'] && $cancelEnd !== $account['cancellation_effective_at']);
        query('UPDATE paddle_sandbox_accounts SET subscription_id = ?, subscription_customer = ?,
            subscription_status = ?, subscription_updated_at = ?, plan_product_id = ?, storage_units = ?,
            storage_gb = ?, base_storage_gb = ?, plan_offer_id = ?, catalog_reconciliation = ?,
            change_storage_gb = IF(? = change_pending OR ? IS NULL, NULL, change_storage_gb),
            change_pending = IF(? = change_pending OR ? IS NULL, NULL, change_pending),
            cancellation_requested_at = IF(?, NULL, cancellation_requested_at),
            cancellation_effective_at = IF(?, NULL, cancellation_effective_at)
            WHERE user_id = ?', [$subscription['id'], $subscription['customer_id'], $status, $updated, $plan,
            $selection['storage_units'] ?? 0, $selection['storage_gb'] ?? 0, $baseStorage,
            $parent, (int) $needsReconciliation, $fingerprint, $fingerprint,
            $fingerprint, $fingerprint, (int) $clearCancellation, (int) $clearCancellation, $userId]);
        if ($checkout !== null) {
            if (isset($checkout['discount_transaction'])) {
                discountCampaignSettle('sandbox', $userId, $checkout['discount_transaction'], true);
            }
            query('UPDATE paddle_sandbox_accounts SET checkout_ref = NULL, checkout_price = NULL, checkout_expires_at = NULL,
                checkout_transaction = NULL, checkout_storage_gb = NULL, checkout_country = NULL, checkout_currency = NULL
                WHERE user_id = ?', [$userId]);
        }
        return 'applied';
    });
}

function paddleSandboxReceive(string $body, string $signature, array $settings, ?callable $read = null): string
{
    paddleSandboxVerify($body, $signature, $settings['webhook_secret'], time());
    $read ??= 'paddleSandboxRead';
    $event = json_decode($body, true);
    $eventId = $event['event_id'] ?? null;
    $type = $event['event_type'] ?? null;
    if (!paddleSandboxId($eventId, 'evt') || !is_string($type) || !is_array($event['data'] ?? null)) {
        throw new InputError('Invalid Paddle event.');
    }
    if (query('SELECT event_id FROM paddle_sandbox_events WHERE event_id = ?', [$eventId])->fetchColumn()) {
        return 'duplicate';
    }
    $data = $event['data'];
    require_once __DIR__ . '/paddle-payment-link-records.php';
    if (in_array($type, PADDLE_PAYMENT_LINK_EVENTS, true)) {
        paddleRecordSubscriptionPaymentLink('sandbox', $data);
        return 'recorded';
    }
    $id = $data['id'] ?? null;
    $checkout = null;
    if ($type === 'transaction.completed') {
        $reference = paddleSandboxReference($data);
        if ($reference === null || !paddleSandboxId($id, 'txn')) {
            return 'ignored';
        }
        $account = query("SELECT a.user_id, a.checkout_price, a.checkout_transaction
            FROM paddle_sandbox_accounts a JOIN users u ON u.id = a.user_id
            WHERE a.checkout_ref = ? AND u.active = TRUE AND u.role = 'customer'",
            [$reference])->fetch();
        if (!$account) {
            return 'ignored';
        }
        $paid = $read('transactions', $id, $settings);
        $subscriptionId = $paid['subscription_id'] ?? null;
        $expectedOrigin = $account['checkout_transaction'] === null ? 'web' : 'api';
        if (($paid['status'] ?? null) !== 'completed' || ($paid['origin'] ?? null) !== $expectedOrigin
            || paddleSandboxReference($paid) !== $reference || paddleSandboxPrice($paid) !== $account['checkout_price']
            || !paddleSandboxId($subscriptionId, 'sub') || !paddleSandboxId($paid['customer_id'] ?? null, 'ctm')) {
            return 'ignored';
        }
        $checkout = ['id' => $id, 'reference' => $reference, 'price' => $account['checkout_price'],
            'created_at' => paddleSandboxTime($paid['created_at'] ?? null), 'discount_transaction' => $paid];
    } elseif (in_array($type, PADDLE_SANDBOX_LIFECYCLE, true) && paddleSandboxId($id, 'sub')) {
        $subscriptionId = $id;
        $account = query("SELECT a.user_id FROM paddle_sandbox_accounts a JOIN users u ON u.id = a.user_id
            WHERE a.subscription_id = ? AND u.active = TRUE AND u.role = 'customer'", [$id])->fetch();
        if (!$account) {
            return 'ignored';
        }
    } else {
        return 'ignored';
    }
    $subscription = $read('subscriptions', $subscriptionId, $settings);
    if (($subscription['id'] ?? null) !== $subscriptionId || !paddleSandboxId($subscription['customer_id'] ?? null, 'ctm')
        || ($checkout !== null && (paddleSandboxReference($subscription) !== $checkout['reference']
            || $subscription['customer_id'] !== $paid['customer_id'] || ($subscription['currency_code'] ?? null) !== $paid['currency_code']))) {
        return 'ignored';
    }
    return paddleSandboxApply($eventId, (int) $account['user_id'], $subscription, $checkout);
}
