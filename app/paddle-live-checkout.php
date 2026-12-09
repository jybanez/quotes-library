<?php
declare(strict_types=1);

require_once __DIR__ . '/paddle-live-webhook.php';
require_once __DIR__ . '/paddle-live-fulfillment.php';
require_once __DIR__ . '/customer-live-billing.php';

function paddleLiveCheckoutSettings(): ?array
{
    $origin = databaseConfig()['paddle_live_checkout_origin'] ?? 'https://quotes.wizaya.com';
    if (!preg_match('#\\Ahttps://[a-z0-9.-]+(?::[0-9]{1,5})?\\z#D', $origin)
        || strtolower($_SERVER['HTTPS'] ?? '') !== 'on' || 'https://' . strtolower($_SERVER['HTTP_HOST'] ?? '') !== $origin) {
        return null;
    }
    $saved = json_decode(managedServerCredential('paddle_live') ?? '{}', true, flags: JSON_THROW_ON_ERROR);
    return paddleLiveCheckoutCredentials($saved);
}

function paddleLiveCheckoutCredentials(array $saved): ?array
{
    $key = $saved['api_key'] ?? null;
    $token = $saved['client_token'] ?? null;
    $secret = $saved['webhook_secret'] ?? null;
    if (!is_string($key) || !str_starts_with($key, 'pdl_live_apikey_')
        || !is_string($token) || !preg_match('/\\Alive_[a-zA-Z0-9_]+\\z/D', $token)
        || !is_string($secret) || strlen($secret) < 16) {
        return null;
    }
    return ['api_key' => $key, 'client_token' => $token];
}

function paddleLiveNewCheckoutSettings(): ?array
{
    $checkout = billingCheckoutSettings(null);
    return $checkout['gateway'] === 'paddle' && $checkout['mode'] === 'live' && $checkout['enabled']
        ? paddleLiveCheckoutSettings() : null;
}

function paddleLivePlanOffers(): array
{
    $catalog = paddleCommerceCatalog('live');
    $plans = [];
    foreach ($catalog['plans'] as $product => $offerId) {
        $offer = $catalog['offers'][$offerId];
        if ($offer['product_status'] === 'active' && empty($offer['fixture']) && !empty($offer['verified_at'])
            && paddleSandboxId($offer['provider_price'], 'pri') && paddleSandboxId($offer['provider_product'], 'pro')
            && $offer['currency'] === 'USD' && (int) $offer['amount_minor'] > 0
            && $offer['billing_interval'] === 'month' && (int) $offer['billing_frequency'] === 1) {
            $plans[$product] = $offer;
        }
    }
    return $plans;
}

function paddleLiveStoragePricingOffers(): array
{
    $catalog = paddleCommerceCatalog('live');
    $plans = paddleLivePlanOffers();
    $offers = [];
    foreach ($catalog['offers'] as $id => $offer) {
        if ($offer['kind'] !== 'storage' || empty($offer['verified_at'])
            || !paddleSandboxId($offer['provider_product'], 'pro') || !paddleSandboxId($offer['provider_price'], 'pri')) {
            continue;
        }
        $eligible = [];
        foreach ($plans as $plan => $parent) {
            if (commerceStorageOfferAvailable($offer, $parent)
                && commerceStoragePurchaseRule($catalog, (string) $plan, (int) $parent['offer_id'], (int) $id) !== null) {
                $eligible[] = $plan;
            }
        }
        if ($eligible !== []) {
            $offers[$id] = sandboxStorageOfferDetails((int) $id, $offer) + ['eligible' => $eligible];
        }
    }
    return $offers;
}

function customerLivePurchasePaths(int $userId): array
{
    if (paddleLiveNewCheckoutSettings() === null) {
        return [];
    }
    $account = query('SELECT subscription_id, subscription_status FROM paddle_live_accounts WHERE user_id = ?', [$userId])->fetch();
    if (($account['subscription_id'] ?? null) !== null && $account['subscription_status'] !== 'canceled') {
        return [];
    }
    $paths = [];
    foreach (array_keys(paddleLivePlanOffers()) as $product) {
        $paths[$product] = '/billing/checkout/?plan=' . rawurlencode((string) $product);
    }
    return $paths;
}

function paddleLiveIssueCheckout(int $userId, string $productId): string
{
    $settings = paddleLiveNewCheckoutSettings();
    if ($settings === null) {
        throw new InputError('Live checkout is unavailable.', 404);
    }
    $offer = paddleLivePlanOffers()[$productId] ?? null;
    if ($offer === null) {
        throw new InputError('This plan is unavailable for checkout.', 404);
    }
    $offerId = (int) $offer['offer_id'];
    $lock = 'quotes-live-checkout-' . $userId;
    if ((int) query('SELECT GET_LOCK(?, 2)', [$lock])->fetchColumn() !== 1) {
        throw new InputError('Checkout is already being prepared. Try again shortly.', 409);
    }
    try {
        if (!query("SELECT 1 FROM users WHERE id = ? AND role = 'customer' AND active = TRUE", [$userId])->fetchColumn()) {
            throw new InputError('Sign in with a customer account to continue.', 403);
        }
        $account = query('SELECT checkout_transaction, checkout_offer_id, subscription_id, subscription_status
            FROM paddle_live_accounts WHERE user_id = ?', [$userId])->fetch();
        if (($account['subscription_id'] ?? null) !== null && $account['subscription_status'] !== 'canceled') {
            throw new InputError('This account already has a live subscription.', 409);
        }
        $pending = $account['checkout_transaction'] ?? null;
        if ($pending !== null) {
            if ((int) $account['checkout_offer_id'] !== $offerId) {
                throw new InputError('This account already has a pending checkout for another plan.', 409);
            }
            return '/billing/pay/?_ptxn=' . $pending;
        }

        $reference = bin2hex(random_bytes(32));
        $body = ['items' => [['price_id' => $offer['provider_price'], 'quantity' => 1]],
            'currency_code' => 'USD', 'collection_mode' => 'automatic',
            'custom_data' => ['quotes_live_checkout' => $reference]];
        $customer = customerLiveBillingCustomer($userId);
        if ($customer !== null) {
            $body['customer_id'] = $customer;
        }
        [$status, $result] = paddleCommerceRequest('live', '/transactions', $settings, $body, 3500, 'POST');
        $checkout = $result['data'] ?? null;
        if ($status !== 201 || !is_array($checkout)) {
            throw new RuntimeException('Paddle did not confirm a new live checkout transaction.');
        }
        if (($checkout['status'] ?? null) !== 'draft' || ($checkout['customer_id'] ?? null) !== $customer
            || ($checkout['subscription_id'] ?? null) !== null) {
            throw new RuntimeException('The provider did not return the expected checkout draft.');
        }
        paddleLiveBindCheckout($userId, $offerId, $reference, $checkout);
        return '/billing/pay/?_ptxn=' . $checkout['id'];
    } finally {
        query('SELECT RELEASE_LOCK(?)', [$lock]);
    }
}

function paddleLiveBillingStatus(int $userId): ?string
{
    $account = query('SELECT subscription_status, checkout_transaction FROM paddle_live_accounts WHERE user_id = ?',
        [$userId])->fetch();
    if (!empty($account['checkout_transaction'])) {
        return 'Checkout pending';
    }
    return match ($account['subscription_status'] ?? null) {
        'active' => 'Active',
        'past_due' => 'Past due',
        'paused' => 'Paused',
        'canceled' => 'Canceled',
        'trialing' => 'Trialing',
        default => null,
    };
}
