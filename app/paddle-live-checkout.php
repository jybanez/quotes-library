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

function paddleLiveOverlayPolicy(bool $includeSandbox = false): string
{
    return "; script-src 'self' https://cdn.paddle.com; connect-src 'self' https://*.paddle.com"
        . "; frame-src https://buy.paddle.com" . ($includeSandbox ? ' https://sandbox-buy.paddle.com' : '')
        . "; style-src-elem 'self' https://cdn.paddle.com" . ($includeSandbox ? ' https://sandbox-cdn.paddle.com' : '')
        . " 'unsafe-inline'; style-src-attr 'unsafe-inline'";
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

function customerLivePurchasePlans(int $userId): array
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
        $paths[$product] = true;
    }
    return $paths;
}

function paddleLiveCheckoutMatches(array $transaction, array $account, array $catalog): bool
{
    if (($transaction['id'] ?? null) !== $account['checkout_transaction']
        || ($transaction['origin'] ?? null) !== 'api' || ($transaction['collection_mode'] ?? null) !== 'automatic'
        || !is_string($account['checkout_ref']) || paddleLiveReference($transaction) !== $account['checkout_ref']) {
        return false;
    }
    try {
        $selection = paddleLiveSelection($transaction, $catalog);
    } catch (RuntimeException $error) {
        return false;
    }
    return count($selection['items']) === 1 && (int) $selection['parent'] === (int) $account['checkout_offer_id'];
}

function paddleLiveCheckoutCustomer(int $userId, string $email, array $settings): string
{
    $customer = customerLiveBillingCustomer($userId);
    if ($customer !== null) {
        return $customer;
    }

    [$http, $payload] = paddleCommerceRequest('live', '/customers', $settings, ['email' => $email], 5000, 'POST');
    $record = $http === 201 ? ($payload['data'] ?? null) : null;
    if ($http === 409 && ($payload['error']['code'] ?? null) === 'customer_already_exists') {
        [$http, $payload] = paddleCommerceRequest('live', '/customers?email=' . rawurlencode($email), $settings, null, 5000, 'GET');
        $matches = $payload['data'] ?? null;
        $record = $http === 200 && is_array($matches) && count($matches) === 1 ? ($matches[0] ?? null) : null;
    }
    $customer = $record['id'] ?? null;
    if (!is_array($record) || !paddleSandboxId($customer, 'ctm') || !paddleLiveCustomerEmailMatches($record, $email)) {
        throw new InputError('Paddle Live could not verify the billing customer. Please try again.', 503);
    }
    if (query('SELECT 1 FROM paddle_live_customer_bindings WHERE customer_id = ? AND user_id <> ?',
        [$customer, $userId])->fetchColumn()) {
        throw new InputError('This Paddle billing customer is already linked to another Quotes account.', 409);
    }
    return $customer;
}

function paddleLiveCustomerEmailMatches(array $record, string $email): bool
{
    $providerEmail = $record['email'] ?? null;
    return ($record['status'] ?? null) === 'active' && is_string($providerEmail)
        && normalizedEmail($providerEmail) === normalizedEmail($email);
}

function paddleLiveRequireCheckoutCustomer(array $account, array $transaction, string $email, array $settings): void
{
    $customer = $account['checkout_customer_id'];
    if (!paddleSandboxId($customer, 'ctm') || ($transaction['customer_id'] ?? null) !== $customer) {
        throw new InputError('This payment link does not match the Quotes billing customer. Return to Billing.', 409);
    }
    $linked = customerLiveBillingCustomer((int) $account['user_id']);
    if ($linked !== null) {
        if ($linked === $customer) {
            return;
        }
    } else {
        $record = paddleLiveRead('customers', $customer, $settings);
        if (paddleLiveCustomerEmailMatches($record, $email)
            && !query('SELECT 1 FROM paddle_live_customer_bindings WHERE customer_id = ?', [$customer])->fetchColumn()) {
            return;
        }
    }
    throw new InputError('This payment link does not match the Quotes billing customer. Return to Billing.', 409);
}

function paddleLiveRecoverCheckout(array $account, int $offerId, string $email, array $settings): ?string
{
    $id = $account['checkout_transaction'];
    $path = '/transactions/' . $id;
    $catalog = paddleCommerceCatalog('live');
    [$http, $payload] = paddleCommerceRequest('live', $path, $settings, null, 5000, 'GET');
    $transaction = $payload['data'] ?? null;
    if ($http !== 200 || !is_array($transaction) || !paddleLiveCheckoutMatches($transaction, $account, $catalog)) {
        throw new InputError('Paddle Live could not verify your previous checkout. Try again.', 503);
    }
    $status = $transaction['status'] ?? null;
    if (!in_array($status, ['draft', 'ready', 'canceled'], true) || !paddleCheckoutIsUnpaid($transaction)) {
        throw new InputError('A Live payment may still be processing. Check Billing before trying again.', 409);
    }
    $assigned = $transaction['customer_id'] ?? null;
    if ($account['checkout_customer_id'] !== null) {
        paddleLiveRequireCheckoutCustomer($account, $transaction, $email, $settings);
    }
    if ($status !== 'canceled') {
        if ($account['checkout_customer_id'] !== null && (int) $account['checkout_offer_id'] === $offerId) {
            return $id;
        }
        // Paddle owns the race between payment and cancellation.
        [$http, $payload] = paddleCommerceRequest('live', $path, $settings, ['status' => 'canceled'], 8000, 'PATCH');
        $canceled = $payload['data'] ?? null;
        if ($http !== 200 || !is_array($canceled) || ($canceled['status'] ?? null) !== 'canceled'
            || !paddleLiveCheckoutMatches($canceled, $account, $catalog) || !paddleCheckoutIsUnpaid($canceled)
            || ($canceled['customer_id'] ?? null) !== $assigned) {
            throw new InputError('Paddle Live could not confirm the previous checkout was canceled. Check Billing before trying again.', 409);
        }
    }
    // Preserve a subscription or binding committed by fulfillment after the read.
    $cleared = query("UPDATE paddle_live_accounts SET checkout_transaction = NULL, checkout_ref = NULL,
        checkout_offer_id = NULL, checkout_customer_id = NULL
        WHERE user_id = ? AND checkout_transaction = ? AND checkout_ref = ? AND checkout_offer_id = ?
          AND (subscription_id IS NULL OR subscription_status = 'canceled')",
        [$account['user_id'], $id, $account['checkout_ref'], $account['checkout_offer_id']])->rowCount();
    if ($cleared !== 1) {
        throw new InputError('Billing changed while checkout was being prepared. Reload Billing and try again.', 409);
    }
    return null;
}

function paddleLiveIssueCheckout(int $userId, string $productId): array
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
        $email = query("SELECT email FROM users WHERE id = ? AND role = 'customer' AND active = TRUE", [$userId])->fetchColumn();
        if ($email === false) {
            throw new InputError('Sign in with a customer account to continue.', 403);
        }
        $account = query('SELECT user_id, checkout_transaction, checkout_ref, checkout_offer_id,
            checkout_customer_id, subscription_id, subscription_status
            FROM paddle_live_accounts WHERE user_id = ?', [$userId])->fetch();
        if (($account['subscription_id'] ?? null) !== null && $account['subscription_status'] !== 'canceled') {
            throw new InputError('This account already has a live subscription.', 409);
        }
        if (($account['checkout_transaction'] ?? null) !== null) {
            $pending = paddleLiveRecoverCheckout($account, $offerId, $email, $settings);
            if ($pending !== null) {
                return ['transactionId' => $pending];
            }
        }

        $customer = paddleLiveCheckoutCustomer($userId, $email, $settings);
        $reference = bin2hex(random_bytes(32));
        $body = ['items' => [['price_id' => $offer['provider_price'], 'quantity' => 1]],
            'currency_code' => 'USD', 'collection_mode' => 'automatic', 'customer_id' => $customer,
            'custom_data' => ['quotes_live_checkout' => $reference]];
        [$status, $result] = paddleCommerceRequest('live', '/transactions', $settings, $body, 3500, 'POST');
        $checkout = $result['data'] ?? null;
        if ($status !== 201 || !is_array($checkout)) {
            throw new RuntimeException('Paddle did not confirm a new live checkout transaction.');
        }
        if (($checkout['status'] ?? null) !== 'draft' || ($checkout['customer_id'] ?? null) !== $customer
            || !paddleCheckoutIsUnpaid($checkout)) {
            throw new RuntimeException('The provider did not return the expected checkout draft.');
        }
        paddleLiveBindCheckout($userId, $offerId, $reference, $checkout);
        return ['transactionId' => $checkout['id']];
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
