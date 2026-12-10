<?php
declare(strict_types=1);

require_once __DIR__ . '/paddle-sandbox.php';
require_once __DIR__ . '/customer-live-billing.php';

function paddleLiveTime(mixed $date): string
{
    if (!is_string($date) || !preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:\d{2})\z/D', $date)) {
        throw new InvalidArgumentException('Invalid Paddle resource timestamp.');
    }
    $value = new DateTimeImmutable($date);
    if (DateTimeImmutable::getLastErrors() !== false) {
        throw new InvalidArgumentException('Invalid Paddle resource timestamp.');
    }
    return $value->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
}

function paddleLiveReference(array $entity): ?string
{
    $value = $entity['custom_data']['quotes_live_checkout'] ?? null;
    return is_string($value) && preg_match('/\A[a-f0-9]{64}\z/D', $value) ? $value : null;
}

function paddleLiveRead(string $kind, string $id, array $settings): array
{
    [$status, $result] = paddleCommerceRequest('live', '/' . $kind . '/' . $id, $settings, null, 1700, 'GET');
    $resource = $result['data'] ?? null;
    if ($status !== 200 || !is_array($resource) || ($resource['id'] ?? null) !== $id) {
        throw new RuntimeException('Live Paddle resource unavailable.');
    }
    return $resource;
}

function paddleLiveSelection(array $entity, array $catalog): array
{
    $selection = paddleCommerceSubscriptionItems($entity, $catalog);
    if ($selection === null || $selection['unmapped']) {
        throw new RuntimeException('Unmapped live subscription items.');
    }
    $parentId = (int) $selection['parent'];
    $parent = $catalog['offers'][$parentId];
    foreach ($entity['items'] as $item) {
        $id = $catalog['prices'][$item['price']['id']];
        $offer = $catalog['offers'][$id];
        if (empty($offer['verified_at']) || !paddleSandboxId($offer['provider_product'] ?? null, 'pro')
            || $offer['provider_product'] !== ($item['price']['product_id'] ?? null)
            || ($item['price']['billing_cycle']['interval'] ?? null) !== $offer['billing_interval']
            || (int) ($item['price']['billing_cycle']['frequency'] ?? 0) !== (int) $offer['billing_frequency']
            || $offer['currency'] !== $entity['currency_code']
            || ($item['price']['unit_price']['currency_code'] ?? null) !== $offer['currency']
            || (string) ($item['price']['unit_price']['amount'] ?? '') !== (string) $offer['amount_minor']) {
            throw new RuntimeException('Live Paddle item does not match its verified mapping.');
        }
        if ((int) $id !== $parentId) {
            $rule = commerceStoragePurchaseRule($catalog, (string) $parent['product_id'], $parentId, (int) $id);
            if (!commerceStorageOfferAvailable($offer, $parent) || $rule === null
                || $item['quantity'] < $rule['min_quantity'] || $item['quantity'] > $rule['max_quantity']) {
                throw new RuntimeException('Storage item is not eligible for the live plan.');
            }
        }
    }
    return $selection;
}

function paddleLiveBindCheckout(int $userId, int $offerId, string $reference, array $checkout, ?array $catalog = null, ?array $discount = null): void
{
    $catalog ??= paddleCommerceCatalog('live', refresh: true);
    $id = $checkout['id'] ?? null;
    $customer = $checkout['customer_id'] ?? null;
    $offer = $catalog['offers'][$offerId] ?? [];
    if (!paddleSandboxId($id, 'txn') || !paddleSandboxId($customer, 'ctm') || paddleLiveReference($checkout) !== $reference
        || ($checkout['origin'] ?? null) !== 'api' || ($checkout['collection_mode'] ?? null) !== 'automatic'
        || !in_array($checkout['status'] ?? null, ['draft', 'ready'], true)
        || ($offer['state'] ?? null) !== 'published' || ($offer['product_status'] ?? null) !== 'active') {
        throw new RuntimeException('Live checkout is not eligible for binding.');
    }
    $selection = paddleLiveSelection($checkout, $catalog);
    if (count($selection['items']) !== 1 || (int) $selection['parent'] !== $offerId) {
        throw new RuntimeException('Live checkout does not match the requested offer.');
    }
    transaction(static function () use ($userId, $offerId, $reference, $id, $customer, $checkout, $discount): void {
        if (!query("SELECT id FROM users WHERE id = ? AND role = 'customer' AND active = TRUE FOR SHARE",
            [$userId])->fetchColumn()) {
            throw new RuntimeException('Live checkout requires an active customer account.');
        }
        $prior = query('SELECT checkout_transaction, checkout_ref, checkout_offer_id,
            checkout_customer_id, subscription_id, subscription_status
            FROM paddle_live_accounts WHERE user_id = ? FOR UPDATE', [$userId])->fetch();
        if ($prior && ($prior['checkout_transaction'] !== null
            || ($prior['subscription_id'] !== null && $prior['subscription_status'] !== 'canceled'))) {
            if ($prior['checkout_transaction'] === $id && $prior['checkout_ref'] === $reference
                && (int) $prior['checkout_offer_id'] === $offerId && $prior['checkout_customer_id'] === $customer) {
                return;
            }
            throw new RuntimeException('This account already has a live checkout or subscription.');
        }
        discountCampaignBind('live', $userId, $discount, $checkout);
        if ($prior) {
            query('UPDATE paddle_live_accounts SET checkout_transaction = ?, checkout_ref = ?, checkout_offer_id = ?,
                checkout_customer_id = ? WHERE user_id = ?', [$id, $reference, $offerId, $customer, $userId]);
        } else {
            query('INSERT INTO paddle_live_accounts (user_id, checkout_transaction, checkout_ref, checkout_offer_id, checkout_customer_id)
                VALUES (?, ?, ?, ?, ?)', [$userId, $id, $reference, $offerId, $customer]);
        }
    });
}

function paddleLiveEventApplied(string $eventId): bool
{
    return (bool) query('SELECT event_id FROM paddle_live_applied_events WHERE event_id = ?', [$eventId])->fetchColumn();
}

function paddleLiveApply(string $eventId, string $eventType, string $occurred, array $binding, array $subscription,
    ?array $checkout, array $catalog, ?string $verifiedEmail = null): string
{
    return transaction(static function () use ($eventId, $eventType, $occurred, $binding, $subscription, $checkout, $catalog, $verifiedEmail): string {
        $email = query("SELECT email FROM users WHERE id = ? AND role = 'customer' AND active = TRUE FOR SHARE",
            [$binding['user_id']])->fetchColumn();
        $account = query('SELECT * FROM paddle_live_accounts WHERE user_id = ? FOR UPDATE', [$binding['user_id']])->fetch();
        if (paddleLiveEventApplied($eventId)) {
            return 'duplicate';
        }
        if ($email === false || !$account) {
            throw new RuntimeException('Live Paddle account binding is unavailable.');
        }

        $customer = $subscription['customer_id'] ?? null;
        $subscriptionId = $subscription['id'] ?? null;
        if (!paddleSandboxId($subscriptionId, 'sub') || !paddleSandboxId($customer, 'ctm')) {
            throw new RuntimeException('Invalid provider subscription identity.');
        }
        if ($checkout !== null) {
            if ($account['checkout_transaction'] !== $checkout['id']
                || $account['checkout_ref'] !== paddleLiveReference($checkout)
                || $account['checkout_ref'] !== paddleLiveReference($subscription)
                || $account['checkout_customer_id'] !== $customer
                || $checkout['customer_id'] !== $customer
                || ($account['subscription_customer'] !== null && $account['subscription_customer'] !== $customer)
                || ($account['subscription_id'] !== null && $account['subscription_status'] !== 'canceled')) {
                throw new RuntimeException('Live checkout identity changed or does not match the binding.');
            }
            $linked = customerLiveBillingCustomer((int) $account['user_id']);
            if ($linked !== null ? $linked !== $customer : ($verifiedEmail === null || normalizedEmail($email) !== normalizedEmail($verifiedEmail))) {
                throw new RuntimeException('Live payment customer does not match the Quotes account.');
            }
            if ($linked === null) {
                query('INSERT INTO paddle_live_customer_bindings (user_id, customer_id) VALUES (?, ?)', [$account['user_id'], $customer]);
            }
            $paid = paddleLiveSelection($checkout, $catalog);
            if (count($paid['items']) !== 1 || (int) $paid['parent'] !== (int) $account['checkout_offer_id']
                || $checkout['currency_code'] !== ($subscription['currency_code'] ?? null)) {
                throw new RuntimeException('Live checkout price does not match the bound offer.');
            }
        } elseif ($account['subscription_id'] !== $subscriptionId || $account['subscription_customer'] !== $customer) {
            throw new RuntimeException('Live subscription or customer does not match the account.');
        }

        $updated = paddleLiveTime($subscription['updated_at'] ?? null);
        $status = $subscription['status'] ?? null;
        if (!in_array($status, ['active', 'trialing', 'past_due', 'paused', 'canceled'], true)) {
            throw new RuntimeException('Unrecognized live subscription status.');
        }
        $stale = $checkout === null && $updated <= $account['subscription_updated_at'];
        if (!$stale) {
            $selection = $status === 'active' ? paddleLiveSelection($subscription, $catalog) : null;
            if ($checkout !== null && $selection !== null && (int) $selection['parent'] !== (int) $account['checkout_offer_id']) {
                throw new RuntimeException('Live subscription price does not match the initial checkout.');
            }
            query('UPDATE paddle_live_accounts SET subscription_id = ?, subscription_customer = ?,
                subscription_status = ?, subscription_updated_at = ?, last_event_occurred_at = ?,
                plan_offer_id = ?, base_storage_gb = ?, additional_storage_gb = ?
                WHERE user_id = ?', [$subscriptionId, $customer, $status, $updated,
                max($occurred, $account['last_event_occurred_at'] ?? $occurred), $selection['parent'] ?? null,
                $selection['base_storage_gb'] ?? 0, $selection['storage_gb'] ?? 0, $account['user_id']]);
            if ($checkout !== null) {
                discountCampaignSettle('live', (int) $account['user_id'], $checkout, true);
                query('UPDATE paddle_live_accounts SET checkout_transaction = NULL, checkout_ref = NULL,
                    checkout_offer_id = NULL, checkout_customer_id = NULL WHERE user_id = ?', [$account['user_id']]);
            }
        }
        query('INSERT INTO paddle_live_applied_events (event_id, event_type, occurred_at, outcome, user_id)
            VALUES (?, ?, ?, ?, ?)', [$eventId, $eventType, $occurred, $stale ? 'stale' : 'applied', $account['user_id']]);
        return $stale ? 'stale' : 'applied';
    });
}

function paddleLiveFulfill(string $eventId, string $kind, string $occurred, array $data,
    callable $read, ?callable $catalog = null): string
{
    if (paddleLiveEventApplied($eventId)) {
        return 'duplicate';
    }
    $catalog ??= static fn(): array => paddleCommerceCatalog('live', refresh: true);
    $id = $data['id'] ?? null;
    $checkout = null;
    if ($kind === 'transaction.completed') {
        if (!paddleSandboxId($id, 'txn')) {
            throw new InputError('Invalid live Paddle transaction.');
        }
        $binding = query('SELECT user_id FROM paddle_live_accounts WHERE checkout_transaction = ?', [$id])->fetch();
        if (!$binding && paddleLiveReference($data) === null) {
            return 'ignored';
        }
        $checkout = $read('transactions', $id);
        if (($checkout['id'] ?? null) !== $id || ($checkout['status'] ?? null) !== 'completed'
            || !paddleSandboxId($checkout['customer_id'] ?? null, 'ctm')
            || !paddleSandboxId($checkout['subscription_id'] ?? null, 'sub')) {
            throw new RuntimeException('Live checkout is not a completed subscription payment.');
        }
        if (!$binding) {
            $existing = query('SELECT user_id FROM paddle_live_accounts WHERE subscription_id = ? AND subscription_customer = ?',
                [$checkout['subscription_id'], $checkout['customer_id']])->fetchColumn();
            // Renewal transactions carry a copied reference. The subscription event owns subsequent changes.
            if ($existing && in_array($checkout['origin'] ?? null, ['subscription_recurring', 'subscription_update', 'subscription_payment_method_change'], true)) {
                return 'ignored';
            }
            if (paddleLiveEventApplied($eventId)) {
                return 'duplicate';
            }
            throw new RuntimeException('Live checkout transaction is not bound yet.');
        }
        if (($checkout['origin'] ?? null) !== 'api' || ($checkout['collection_mode'] ?? null) !== 'automatic') {
            throw new RuntimeException('Unexpected live checkout origin.');
        }
        $id = $checkout['subscription_id'];
    } else {
        if (!paddleSandboxId($id, 'sub')) {
            throw new InputError('Invalid live Paddle subscription.');
        }
        $binding = query('SELECT user_id FROM paddle_live_accounts WHERE subscription_id = ?', [$id])->fetch();
        if (!$binding && paddleLiveReference($data) === null) {
            return 'ignored';
        }
    }
    $subscription = $read('subscriptions', $id);
    if (!$binding) {
        $binding = query('SELECT user_id FROM paddle_live_accounts WHERE subscription_id = ?', [$id])->fetch();
        if (!$binding) {
            if (paddleLiveReference($data) !== null || paddleLiveReference($subscription) !== null) {
                throw new RuntimeException('Live subscription is waiting for checkout binding.');
            }
            return 'ignored';
        }
    }
    if (($subscription['id'] ?? null) !== $id) {
        throw new RuntimeException('Incorrect live Paddle subscription readback.');
    }
    $verifiedEmail = null;
    if ($checkout !== null && customerLiveBillingCustomer((int) $binding['user_id']) === null) {
        $customer = $read('customers', $checkout['customer_id']);
        if (($customer['id'] ?? null) !== $checkout['customer_id'] || ($customer['status'] ?? null) !== 'active'
            || !is_string($customer['email'] ?? null)) {
            throw new RuntimeException('Could not verify the initial Live customer.');
        }
        $verifiedEmail = $customer['email'];
    }
    return paddleLiveApply($eventId, $kind, $occurred, $binding, $subscription, $checkout, $catalog(), $verifiedEmail);
}

function paddleLiveEntitlement(int $userId): ?array
{
    $record = query("SELECT a.plan_offer_id, CAST(v.product_id AS CHAR) AS plan_product_id,
        a.base_storage_gb, a.additional_storage_gb
        FROM paddle_live_accounts a JOIN commerce_offers o ON o.id=a.plan_offer_id
        JOIN commerce_variants v ON v.id=o.variant_id JOIN users u ON u.id=a.user_id
        WHERE a.user_id=? AND a.subscription_status='active' AND u.role='customer' AND u.active = TRUE", [$userId])->fetch();
    return $record ?: null;
}
