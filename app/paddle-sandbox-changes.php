<?php
declare(strict_types=1);

function paddleSandboxAdditionalStorage(array $data): int
{
    $quantity = filter_var(input($data, 'quantity', 3, true), FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1, 'max_range' => PADDLE_SANDBOX_STORAGE_MAX]]);
    if ($quantity === false) {
        throw new InputError('Enter a whole number of Extra Storage units.');
    }
    return $quantity;
}

function paddleSandboxChangeAccount(int $userId, array $settings): array
{
    if (!($settings['enabled'] ?? false)) {
        throw new InputError('Page not found.', 404);
    }
    $account = query("SELECT a.* FROM paddle_sandbox_accounts a JOIN users u ON u.id = a.user_id
        WHERE a.user_id = ? AND u.active = TRUE AND u.role = 'customer'
        AND a.subscription_status = 'active' AND a.plan_product_id IS NOT NULL", [$userId])->fetch();
    if (!$account || !paddleSandboxId($account['subscription_id'], 'sub')) {
        throw new InputError('An active Sandbox subscription is required.', 403);
    }
    if ($account['change_pending']) {
        throw new InputError('A Sandbox change is awaiting Paddle verification. Check Billing before retrying.', 409);
    }
    return $account;
}

function paddleSandboxCurrentChange(array $account, array $current): array
{
    $selection = paddleSandboxSubscriptionItems($current);
    if (($current['customer_id'] ?? null) !== $account['subscription_customer'] || ($current['status'] ?? null) !== 'active'
        || ($current['collection_mode'] ?? null) !== 'automatic'
        || paddleSandboxTime($current['updated_at'] ?? null) !== $account['subscription_updated_at']
        || ($selection['plan_product_id'] ?? null) !== (string) $account['plan_product_id']
        || ($account['plan_offer_id'] !== null && (int) $account['plan_offer_id'] !== $selection['parent'])) {
        throw new InputError('Paddle subscription details changed. Check Billing and try again.', 409);
    }
    if ($selection['unmapped']) {
        throw new InputError('A subscription item needs catalog review before changes can be made.', 409);
    }
    $schedule = $current['scheduled_change'] ?? null;
    if ($schedule !== null && ($schedule['action'] ?? null) !== 'cancel') {
        throw new InputError('A scheduled subscription change prevents this update. Check Billing.', 409);
    }
    return $selection;
}

function paddleSandboxUpgradeOffers(array $account, array $selection): array
{
    $catalog = sandboxCatalog();
    $current = $catalog['offers'][$selection['parent']];
    $capabilities = commercePlanCapabilities($current);
    $included = (int) ($account['base_storage_gb'] ?? $current['capacity_gb']);
    $addons = $selection['items'];
    unset($addons[$current['provider_price']]);
    $available = [];
    foreach ($catalog['plans'] as $plan => $id) {
        $offer = $catalog['offers'][$id];
        if (!empty($offer['is_default_free']) || (string) $plan === (string) $account['plan_product_id'] || $offer['product_status'] !== 'active'
            || $offer['provider_price'] === null || (int) $offer['amount_minor'] <= 0 || $offer['display_plan'] !== null
            || $offer['currency'] !== $current['currency'] || $offer['billing_interval'] === null
            || $offer['billing_interval'] !== $current['billing_interval']
            || (int) $offer['billing_frequency'] !== (int) $current['billing_frequency']) {
            continue;
        }
        $targetCapabilities = commercePlanCapabilities($offer);
        $targetIncluded = commercePlanIncludedStorage((string) $plan, $offer);
        if (array_diff($capabilities, $targetCapabilities) || $targetIncluded < $included
            || ($targetIncluded === $included && !array_diff($targetCapabilities, $capabilities))
            || paddleCommerceStorageSelection($addons, $id, $catalog)['unmapped']) {
            continue;
        }
        $available[$plan] = $offer + ['included_storage_gb' => $targetIncluded];
    }
    return $available;
}

function paddleSandboxChangePreview(int $userId, array $settings, string $change, int $additional,
    ?callable $read = null, ?callable $request = null, ?int $offerId = null, ?string $targetPlan = null): array
{
    sandboxCatalog(refresh: true);
    $account = paddleSandboxChangeAccount($userId, $settings);
    $id = $account['subscription_id'];
    $current = ($read ?? 'paddleSandboxRead')('subscriptions', $id, $settings, 8000);
    $selection = paddleSandboxCurrentChange($account, $current);
    $updated = $account['subscription_updated_at'];
    $items = $selection['items'];
    $parent = $selection['parent'];
    $additionalGB = 0;
    $purchasableOffer = null;
    $offerLabel = null;
    $includedStorage = null;
    $purchaseRule = null;
    $schedule = $current['scheduled_change'] ?? null;
    $upgradePlan = null;
    if ($change === 'upgrade') {
        $target = paddleSandboxUpgradeOffers($account, $selection)[$targetPlan ?? ''] ?? null;
        if ($target === null) {
            throw new InputError('Choose an upgrade currently available for your subscription.', $targetPlan === null ? 422 : 409);
        }
        $upgradePlan = $targetPlan;
        unset($items[sandboxCatalog()['offers'][$parent]['provider_price']]);
        $parent = (int) $target['offer_id'];
        $items[$target['provider_price']] = 1;
        $purchasableOffer = $parent;
        $offerVersion = (int) $target['source_version'];
        $offerLabel = $target['label'];
        $includedStorage = $target['included_storage_gb'];
    } elseif ($change === 'storage' && $additional >= 1) {
        $offers = sandboxStorageOffers($selection['plan_product_id'], $parent);
        $offerId ??= array_key_first($offers);
        $offer = $offers[$offerId] ?? null;
        if ($offer === null) {
            throw new InputError('Choose storage available for your subscription.');
        }
        $price = $offer['provider_price'];
        $newQuantity = ($items[$price] ?? 0) + $additional;
        if ($newQuantity < $offer['minimum'] || $newQuantity > $offer['maximum']) {
            throw new InputError('The subscription quantity is outside the limits for this offer.');
        }
        $items[$price] = $newQuantity;
        $additionalGB = $additional * $offer['gb'];
        $purchasableOffer = $offerId;
        $offerVersion = $offer['version'];
        $purchaseRule = ['min_quantity' => $offer['minimum'], 'max_quantity' => $offer['maximum']];
    } else {
        throw new InputError('Choose an available subscription change.');
    }
    $storage = paddleSandboxStorageSelection($items, $parent, $purchaseRule === null ? [] : [$purchasableOffer => $purchaseRule]);
    if ($storage['unmapped']) {
        throw new InputError('Current add-ons must be eligible for the selected plan.', 409);
    }
    $body = ['items' => [], 'proration_billing_mode' => 'prorated_immediately', 'on_payment_failure' => 'prevent_change'];
    foreach ($items as $price => $quantity) {
        $body['items'][] = ['price_id' => $price, 'quantity' => $quantity];
    }
    [$status, $response] = ($request ?? 'paddleSandboxRequest')("/subscriptions/$id/preview", $settings, $body, 8000, 'PATCH');
    if ($status !== 200) {
        paddleSandboxLogFailure('preview', $status, $response);
        throw new InputError('Paddle Sandbox could not preview this subscription change.', 503);
    }
    $data = $response['data'] ?? [];
    if (($data['scheduled_change'] ?? null) !== $schedule) {
        throw new InputError('Paddle could not preserve the scheduled cancellation. Check Billing.', 409);
    }
    $immediate = $data['immediate_transaction']['details']['totals'] ?? null;
    $renewal = $data['next_transaction']['details']['totals'] ?? $data['recurring_transaction_details']['totals'] ?? [];
    $summary = $data['update_summary'] ?? null;
    $date = $schedule === null ? paddleSandboxTime($data['next_billed_at'] ?? null) : null;
    $amounts = [
        'charge' => $summary === null ? '0' : ($summary['charge']['amount'] ?? null),
        'credit' => $summary === null ? '0' : ($summary['credit']['amount'] ?? null),
        'due' => $immediate === null ? '0' : ($immediate['grand_total'] ?? null),
        'renewal' => $renewal['grand_total'] ?? null,
    ];
    $currency = $current['currency_code'];
    if (array_filter($amounts, static fn($amount): bool => !is_string($amount) || !preg_match('/\A-?\d{1,12}\z/D', $amount))
        || ($renewal['currency_code'] ?? null) !== $currency || ($immediate !== null && ($immediate['currency_code'] ?? null) !== $currency)
        || ($summary !== null && (($summary['charge']['currency_code'] ?? null) !== $currency
            || ($summary['credit']['currency_code'] ?? null) !== $currency))) {
        throw new RuntimeException('Unexpected Paddle Sandbox preview totals.');
    }
    return ['id' => $id, 'updated' => $updated, 'change' => $change, 'additional' => $additional, 'offer' => $offerId,
        'purchase_offer' => $purchasableOffer, 'offer_version' => $offerVersion, 'offer_label' => $offerLabel, 'offer_plan' => $upgradePlan, 'additional_gb' => $additionalGB,
        'included_storage_gb' => $includedStorage, 'purchase_rule' => $purchaseRule,
        'parent_offer' => $parent, 'parent_plan' => $selection['plan_product_id'],
        'storage_gb' => $storage['storage_gb'], 'storage_units' => $storage['storage_units'],
        'body' => $body, 'amounts' => $amounts, 'currency' => $currency, 'date' => $date, 'schedule' => $schedule];
}

function paddleSandboxConfirmChange(int $userId, array $settings, array $preview,
    ?callable $read = null, ?callable $request = null): void
{
    $fresh = paddleSandboxChangePreview($userId, $settings, $preview['change'], $preview['additional'],
        $read, $request, $preview['offer'] ?? null, $preview['offer_plan'] ?? null);
    if ($fresh !== $preview) {
        throw new InputError('The subscription or totals changed. Preview the change again.', 409);
    }
    $fingerprint = paddleSandboxItemsFingerprint(array_column($preview['body']['items'], 'quantity', 'price_id'));
    if (query('UPDATE paddle_sandbox_accounts SET change_pending = ?, change_storage_gb = ?
        WHERE user_id = ? AND subscription_id = ? AND subscription_updated_at = ? AND change_pending IS NULL',
        [$fingerprint, $preview['included_storage_gb'], $userId, $preview['id'], $preview['updated']])->rowCount() !== 1) {
        throw new InputError('The subscription changed. Check Billing before retrying.', 409);
    }
    $id = $preview['id'];
    try {
        $latest = ($read ?? 'paddleSandboxRead')('subscriptions', $id, $settings, 8000);
        if (paddleSandboxTime($latest['updated_at'] ?? null) !== $preview['updated']
            || ($latest['scheduled_change'] ?? null) !== $preview['schedule']) {
            throw new InputError('The subscription schedule changed. Open a new preview.', 409);
        }
    } catch (Throwable $error) {
        query('UPDATE paddle_sandbox_accounts SET change_pending = NULL, change_storage_gb = NULL WHERE user_id = ? AND subscription_id = ? AND change_pending = ?',
            [$userId, $id, $fingerprint]);
        throw $error;
    }
    $result = transaction(static function () use ($preview, $request, $settings, $id, $userId, $fingerprint, $latest): ?array {
        if ($preview['purchase_rule'] !== null) {
            query('SELECT id FROM commerce_products WHERE id=CAST(CAST(? AS CHAR) AS UNSIGNED) FOR SHARE', [$preview['parent_plan']])->fetchColumn();
        }
        $offer = query("SELECT CAST(p.id AS CHAR) AS product_id,p.status AS product_status,o.state,f.capacity_gb FROM commerce_offers o
            JOIN commerce_variants v ON v.id=o.variant_id
            JOIN commerce_variant_fulfillment f ON f.variant_id=v.id
            JOIN commerce_products p ON p.id=v.product_id
            WHERE o.id=? FOR SHARE", [$preview['purchase_offer']])->fetch();
        if (!$offer || $offer['product_status'] !== 'active' || $offer['state'] !== 'published'
            || ($preview['included_storage_gb'] !== null
                && commercePlanIncludedStorage($offer['product_id'], $offer) !== $preview['included_storage_gb'])) {
            return null;
        }
        if ($preview['change'] === 'upgrade') {
            $account = query('SELECT * FROM paddle_sandbox_accounts WHERE user_id=? AND subscription_id=? AND change_pending=? FOR UPDATE',
                [$userId, $id, $fingerprint])->fetch();
            sandboxCatalog(refresh: true);
            try {
                $selection = $account ? paddleSandboxCurrentChange($account, $latest) : null;
            } catch (InputError) {
                return null;
            }
            $target = $selection === null ? null : (paddleSandboxUpgradeOffers($account, $selection)[$preview['offer_plan']] ?? null);
            if ((int) ($target['offer_id'] ?? 0) !== $preview['purchase_offer']) {
                return null;
            }
        }
        if ($preview['purchase_rule'] !== null) {
            sandboxCatalog(refresh: true);
            $available = sandboxStorageOffers($preview['parent_plan'], $preview['parent_offer'])[$preview['purchase_offer']] ?? null;
            if ($available === null || [$available['minimum'], $available['maximum']]
                !== array_values($preview['purchase_rule'])) {
                return null;
            }
            if (!query('SELECT user_id FROM paddle_sandbox_accounts
                WHERE user_id=? AND subscription_id=? AND change_pending=? FOR UPDATE', [$userId, $id, $fingerprint])->fetchColumn()) {
                return null;
            }
            query('INSERT INTO commerce_subscription_addon_history (addon_offer_id,parent_offer_id,min_quantity,max_quantity)
                VALUES (?,?,?,?) AS approved
                ON DUPLICATE KEY UPDATE min_quantity=LEAST(commerce_subscription_addon_history.min_quantity,approved.min_quantity),
                    max_quantity=GREATEST(commerce_subscription_addon_history.max_quantity,approved.max_quantity)',
                [$preview['purchase_offer'], $preview['parent_offer'], $available['minimum'], $available['maximum']]);
        }
        return ($request ?? 'paddleSandboxRequest')("/subscriptions/$id", $settings, $preview['body'], 12000, 'PATCH');
    });
    if ($result === null) {
        query('UPDATE paddle_sandbox_accounts SET change_pending = NULL, change_storage_gb = NULL
            WHERE user_id = ? AND subscription_id = ? AND change_pending = ?', [$userId, $id, $fingerprint]);
        throw new InputError('This offer is no longer available. Open Billing to see current options.', 409);
    }
    [$status, $response] = $result;
    if ($status === 200 && ($response['data']['id'] ?? null) === $id) {
        if (($response['data']['scheduled_change'] ?? null) !== $preview['schedule']) {
            throw new InputError('Paddle changed the schedule unexpectedly. Check Billing before making another change.', 409);
        }
        return;
    }
    paddleSandboxLogFailure('subscription update', $status, $response);
    if (in_array($status, [400, 401, 402, 403, 404, 422], true)) {
        query('UPDATE paddle_sandbox_accounts SET change_pending = NULL, change_storage_gb = NULL
            WHERE user_id = ? AND subscription_id = ? AND change_pending = ?',
            [$userId, $id, $fingerprint]);
        if ($status === 403) {
            throw new InputError('Sandbox subscription changes are temporarily unavailable.', 503);
        }
        throw new InputError('Paddle Sandbox declined this change. Check Billing before starting a new preview.', 422);
    }
    throw new InputError('Paddle Sandbox has not confirmed the result. Check Billing before retrying.', 503);
}

function paddleSandboxStoreQuote(int $userId, array $settings, string $change, int $quantity, ?int $offerId = null,
    ?string $targetPlan = null): array
{
    $quote = paddleSandboxChangePreview($userId, $settings, $change, $quantity, offerId: $offerId, targetPlan: $targetPlan);
    $token = bin2hex(random_bytes(32));
    $_SESSION['paddle_sandbox_quote'] = ['user' => $userId, 'token' => $token, 'expires' => time() + 120, 'quote' => $quote];
    return [$quote, $token];
}

function paddleSandboxStorageOfferInput(array $data): ?int
{
    $id = input($data, 'offer', 18);
    if ($id === '') {
        return null;
    }
    $offer = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($offer === false) {
        throw new InputError('Choose a valid storage offer.');
    }
    return $offer;
}

function paddleSandboxSubmitQuote(int $userId, array $settings, string $change, string $token): void
{
    $pending = $_SESSION['paddle_sandbox_quote'] ?? [];
    if (($pending['user'] ?? null) !== $userId || ($pending['expires'] ?? 0) < time()
        || ($pending['quote']['change'] ?? null) !== $change || !hash_equals($pending['token'], $token)) {
        throw new InputError('This preview expired. Request a new preview before confirming.', 409);
    }
    unset($_SESSION['paddle_sandbox_quote']);
    paddleSandboxConfirmChange($userId, $settings, $pending['quote']);
}

function paddleSandboxQuoteDisplay(array $quote): array
{
    $rows = ['Offer version' => 'v' . $quote['offer_version']];
    foreach (['charge' => 'Prorated charge', 'credit' => 'Prorated credit', 'due' => 'Due today'] as $key => $label) {
        $rows[$label] = commerceMoneyLabel($quote['currency'], abs((int) $quote['amounts'][$key]));
    }
    if ($quote['schedule'] !== null) {
        $rows['Next monthly renewal'] = 'No renewal scheduled';
        $rows['Scheduled cancellation'] = substr(paddleSandboxTime($quote['schedule']['effective_at']), 0, 10) . ' UTC';
    } else {
        $rows['Next monthly renewal'] = commerceMoneyLabel($quote['currency'], $quote['amounts']['renewal']);
        $rows['Renewal date'] = substr($quote['date'], 0, 10) . ' UTC';
    }
    return $rows;
}
