<?php
declare(strict_types=1);

require_once __DIR__ . '/paddle-live-checkout.php';
require_once __DIR__ . '/paddle-payment-link-records.php';

function paddlePaymentLinkTransactionId(string $queryString): string
{
    if (!preg_match('/\A_ptxn=(txn_[a-z0-9]{26})\z/D', $queryString, $match)) {
        throw new InputError('This payment link is invalid.', 400);
    }
    return $match[1];
}

function paddlePaymentLinkOpen(array $user, string $id, ?string $legacyEnvironment = null): array
{
    $userId = (int) $user['id'];
    $rows = query("SELECT 'sandbox' AS environment, user_id, 'draft' AS kind FROM paddle_sandbox_accounts WHERE checkout_transaction = ?
        UNION ALL SELECT 'live', user_id, 'draft' FROM paddle_live_accounts WHERE checkout_transaction = ?
        UNION ALL SELECT environment, user_id, 'subscription' FROM paddle_payment_link_transactions WHERE transaction_id = ?",
        [$id, $id, $id])->fetchAll();
    $binding = $rows[0] ?? null;
    if (count($rows) !== 1 || (int) $binding['user_id'] !== $userId
        || ($legacyEnvironment !== null && $binding['environment'] !== $legacyEnvironment)) {
        throw new InputError('This payment link is unavailable for your account.', 404);
    }
    $environment = $binding['environment'];
    $settings = $environment === 'live' ? paddleLiveCheckoutSettings() : paddleSandboxSettings();
    if ($settings === null || ($environment === 'sandbox' && !paddleSandboxRequestOriginMatches($settings))) {
        throw new InputError('This payment link is currently unavailable. Return to Billing.', 503);
    }
    [$http, $result] = paddleCommerceRequest($environment, '/transactions/' . $id, $settings, null, 5000, 'GET');
    $payment = $result['data'] ?? null;
    if ($http === 404 || ($http === 200 && ($payment['id'] ?? null) !== $id)) {
        throw new InputError('This payment link is unavailable for your account.', 404);
    }
    if ($http !== 200 || !is_array($payment)) {
        throw new InputError('Paddle could not verify this payment link. Return to Billing.', 503);
    }
    if ($binding['kind'] === 'subscription') {
        paddleVerifySubscriptionPaymentLink($environment, $userId, $id, $payment);
    } else {
        paddleVerifyDraftPaymentLink($environment, $user, $id, $payment, $settings);
    }
    return ['environment' => $environment, 'token' => $settings['client_token'],
        'allow_logout' => $environment === 'sandbox' && ($payment['customer_id'] ?? null) === null];
}

function paddleVerifyDraftPaymentLink(string $environment, array $user, string $id, array $payment, array $settings): void
{
    if (!in_array($payment['status'] ?? null, ['draft', 'ready'], true) || !paddleCheckoutIsUnpaid($payment)) {
        throw new InputError('This payment link is no longer ready for payment. Return to Billing.', 409);
    }
    $userId = (int) $user['id'];
    if ($environment === 'live') {
        $account = query("SELECT a.user_id, a.checkout_transaction, a.checkout_ref, a.checkout_offer_id, a.checkout_customer_id
            FROM paddle_live_accounts a
            JOIN commerce_offer_mappings m ON m.offer_id = a.checkout_offer_id
            JOIN commerce_offers o ON o.id = m.offer_id
            JOIN commerce_variants v ON v.id = o.variant_id
            JOIN commerce_variant_fulfillment f ON f.variant_id = v.id
            JOIN commerce_products p ON p.id = v.product_id
            WHERE a.user_id = ? AND a.checkout_transaction = ? AND a.checkout_ref IS NOT NULL
              AND m.provider = 'paddle' AND m.environment = 'live' AND m.verified_at IS NOT NULL
              AND o.channel = 'billing' AND o.state = 'published' AND p.status = 'active' AND f.kind = 'plan'",
            [$userId, $id])->fetch();
        if (!$account || !paddleLiveCheckoutMatches($payment, $account, paddleCommerceCatalog('live'))) {
            throw new InputError('This payment link is unavailable for your account.', 404);
        }
        paddleLiveRequireCheckoutCustomer($account, $payment, $user['email'], $settings);
        return;
    }

    $account = query('SELECT checkout_transaction, checkout_ref, checkout_price, checkout_currency, subscription_customer
        FROM paddle_sandbox_accounts WHERE user_id = ? AND checkout_transaction = ?', [$userId, $id])->fetch();
    if (!$account || !paddleSandboxMatchesCheckout($payment, $account)
        || ($payment['currency_code'] ?? null) !== ($account['checkout_currency'] ?? 'USD')) {
        throw new InputError('This payment link is unavailable for your account.', 404);
    }
    $customer = $payment['customer_id'] ?? null;
    if ($account['subscription_customer'] === null && $customer !== null) {
        if (!paddleSandboxId($customer, 'ctm')) {
            throw new InputError('This payment link is unavailable for your account.', 404);
        }
        [$http, $data] = paddleCommerceRequest('sandbox', '/customers/' . $customer, $settings, null, 5000, 'GET');
        $record = $data['data'] ?? null;
        if ($http !== 200 || !is_array($record)) {
            throw new InputError('Paddle could not verify this payment link. Return to Billing.', 503);
        }
        if (($record['id'] ?? null) !== $customer || !paddleLiveCustomerEmailMatches($record, $user['email'])) {
            throw new InputError('This payment link is unavailable for your account.', 404);
        }
    }
}

function paddleVerifySubscriptionPaymentLink(string $environment, int $userId, string $id, array $payment): void
{
    $accounts = match ($environment) {
        'sandbox' => 'paddle_sandbox_accounts',
        'live' => 'paddle_live_accounts',
    };
    $binding = query("SELECT l.subscription_id, l.customer_id FROM paddle_payment_link_transactions l
        JOIN $accounts a ON a.user_id = l.user_id AND a.subscription_id = l.subscription_id
            AND a.subscription_customer = l.customer_id
        WHERE l.transaction_id = ? AND l.environment = ? AND l.user_id = ?", [$id, $environment, $userId])->fetch();
    if (!$binding || ($payment['subscription_id'] ?? null) !== $binding['subscription_id']
        || ($payment['customer_id'] ?? null) !== $binding['customer_id']) {
        throw new InputError('This payment link is unavailable for your account.', 404);
    }
    if (!paddleSubscriptionPaymentLinkOpen($payment) || !paddleCheckoutHasNoPendingPayment($payment)) {
        throw new InputError('This payment link is no longer ready for payment. Return to Billing.', 409);
    }
}
