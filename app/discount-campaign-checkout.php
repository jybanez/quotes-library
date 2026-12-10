<?php
declare(strict_types=1);

function discountCampaignReference(array $transaction): ?string
{
    $ref = $transaction['custom_data']['quotes_discount'] ?? null;
    return is_string($ref) && preg_match('/\A[a-f0-9]{64}\z/D', $ref) ? $ref : null;
}

function discountCampaignReserve(string $environment, int $userId, string $code, string $offerId, string $price,
    string $currency, string $customer, array $settings, callable $request): array
{
    if (!preg_match('/\A[A-Z0-9]{1,32}\z/D', $code) || !paddleSandboxId($customer, 'ctm')) {
        throw new InputError('This discount is unavailable for this checkout.');
    }
    return transaction(static function () use ($environment, $userId, $code, $offerId, $price, $currency, $customer, $settings, $request): array {
        $campaign = query("SELECT c.*, m.discount_id, m.verified_version
            FROM discount_campaigns c JOIN discount_campaign_mappings m ON m.campaign_id=c.id AND m.environment=?
            WHERE c.code=? AND c.campaign_type='paddle' AND c.eligibility<>'anyone' AND NOT c.archived
            AND c.starts_at<=UTC_TIMESTAMP() AND (c.expires_at IS NULL OR c.expires_at>UTC_TIMESTAMP())
            FOR UPDATE", [$environment,$code])->fetch();
        if (!$campaign || (int) $campaign['verified_version'] !== (int) $campaign['version']
            || !in_array((int) $offerId,json_decode($campaign['offer_ids'],true,flags:JSON_THROW_ON_ERROR),true)
            || ($campaign['currency'] !== null && $campaign['currency'] !== $currency)
            || ($campaign['eligibility'] === 'selected'
                && !in_array($userId,json_decode($campaign['member_ids'],true,flags:JSON_THROW_ON_ERROR),true))) {
            throw new InputError('This discount is unavailable for this checkout.');
        }
        $accountTable = $environment === 'live' ? 'paddle_live_accounts' : 'paddle_sandbox_accounts';
        if ($campaign['eligibility'] === 'first_paid'
            && query("SELECT subscription_id FROM $accountTable WHERE user_id=? AND subscription_id IS NOT NULL",[$userId])->fetchColumn()) {
            throw new InputError('This discount is unavailable for this checkout.');
        }
        [$status, $payload] = $request($environment, '/discounts/' . $campaign['discount_id'], $settings, null, 8000, 'GET', 3000);
        $record = $payload['data'] ?? null;
        if ($status !== 200 || !is_array($record) || ($record['id'] ?? null) !== $campaign['discount_id']
            || !discountCampaignMatchesProvider($record, discountCampaignProviderFields($campaign,$environment))) {
            throw new InputError('The Paddle discount could not be verified for this checkout.',503);
        }
        $key = [$campaign['id'],$environment,$userId];
        $prior = query('SELECT * FROM discount_campaign_redemptions WHERE campaign_id=? AND environment=? AND user_id=? FOR UPDATE', $key)->fetch();
        if (($prior['state'] ?? null) === 'redeemed') {
            throw new InputError('You have already used this discount.',409);
        }
        if (($prior['state'] ?? null) === 'reserved') {
            if ($prior['transaction_id'] === null || $prior['discount_id'] !== $campaign['discount_id']
                || $prior['provider_price'] !== $price || $prior['provider_customer'] !== $customer) {
                throw new InputError('A checkout is already reserved for this discount. Check Billing before trying again.',409);
            }
            return $prior;
        }
        if ($campaign['usage_limit'] !== null
            && (int) query("SELECT COUNT(*) FROM discount_campaign_redemptions WHERE campaign_id=? AND environment=?
                AND state IN ('reserved','redeemed')", [$campaign['id'],$environment])->fetchColumn() >= (int) $campaign['usage_limit']) {
            throw new InputError('This discount is unavailable for this checkout.');
        }
        $ref = bin2hex(random_bytes(32));
        query("INSERT INTO discount_campaign_redemptions
            (campaign_id,environment,user_id,reference,discount_id,provider_price,provider_customer,state)
            VALUES (?,?,?,?,?,?,?,'reserved') ON DUPLICATE KEY UPDATE reference=VALUES(reference),
            discount_id=VALUES(discount_id),provider_price=VALUES(provider_price),provider_customer=VALUES(provider_customer),
            transaction_id=NULL,state='reserved'", [...$key,$ref,$campaign['discount_id'],$price,$customer]);
        return ['reference'=>$ref,'discount_id'=>$campaign['discount_id'],'transaction_id'=>null];
    });
}

function discountCampaignBind(string $environment,int $userId,?array $reserved,array $draft): void
{
    if ($reserved === null) {
        return;
    }
    if (discountCampaignReference($draft) !== $reserved['reference'] || ($draft['discount_id'] ?? null) !== $reserved['discount_id']
        || !paddleSandboxId($draft['id'] ?? null,'txn')) {
        throw new RuntimeException('Paddle did not confirm the discount on the member checkout.');
    }
    if (query("UPDATE discount_campaign_redemptions SET transaction_id=?
        WHERE environment=? AND user_id=? AND reference=? AND state='reserved' AND transaction_id IS NULL",
        [$draft['id'],$environment,$userId,$reserved['reference']])->rowCount() !== 1) {
        throw new RuntimeException('Discount reservation changed before checkout could be bound.');
    }
}

function discountCampaignSettle(string $environment,int $userId,array $transaction, bool $paid): void
{
    $ref = discountCampaignReference($transaction);
    if ($ref === null) {
        $discount = $transaction['discount_id'] ?? null;
        if ($paid && paddleSandboxId($discount, 'dsc')) {
            $campaign = query("SELECT m.campaign_id FROM discount_campaign_mappings m
                JOIN discount_campaigns c ON c.id=m.campaign_id
                WHERE m.environment=? AND m.discount_id=? AND c.eligibility='anyone'", [$environment, $discount])->fetchColumn();
            if ($campaign !== false) {
                discountCampaignRecordClaim($environment, (int) $campaign, $userId, $transaction);
            }
        }
        return;
    }
    $row = query("SELECT campaign_id,discount_id,provider_customer FROM discount_campaign_redemptions
        WHERE environment=? AND user_id=? AND reference=? AND transaction_id=? AND state='reserved' FOR UPDATE",
        [$environment,$userId,$ref,$transaction['id']])->fetch();
    if (!$row || ($transaction['customer_id'] ?? null) !== $row['provider_customer']) {
        return;
    }
    $state = $paid && ($transaction['discount_id'] ?? null) === $row['discount_id'] ? 'redeemed' : 'released';
    query('UPDATE discount_campaign_redemptions SET state=? WHERE reference=?',[$state,$ref]);
    if ($state === 'redeemed') {
        discountCampaignRecordClaim($environment, (int) $row['campaign_id'], $userId, $transaction);
    }
}

/** Called from fulfillment after verifying the completed, account-bound initial checkout. */
function discountCampaignRecordClaim(string $environment, int $campaign, int $userId, array $transaction): void
{
    if (($transaction['status'] ?? null) !== 'completed' || !paddleSandboxId($transaction['id'] ?? null, 'txn')) {
        return;
    }
    $redeemedAt = isset($transaction['updated_at']) ? paddleSandboxTime($transaction['updated_at']) : null;
    query('INSERT INTO discount_campaign_claims (environment,transaction_id,campaign_id,user_id,redeemed_at)
        VALUES (?,?,?,?,COALESCE(?,UTC_TIMESTAMP(6))) ON DUPLICATE KEY UPDATE redeemed_at=discount_campaign_claims.redeemed_at',
        [$environment, $transaction['id'], $campaign, $userId, $redeemedAt]);
}

function discountCampaignProviderFields(array $campaign,string $environment): array
{
    if ($campaign['eligibility'] === 'selected' && !json_decode($campaign['member_ids'], true, flags: JSON_THROW_ON_ERROR)) {
        throw new InputError('Choose selected members on the campaign details page first.', 409);
    }
    $catalog = paddleCommerceCatalog($environment,refresh:true)['offers'];
    $prices = [];
    foreach (json_decode($campaign['offer_ids'],true,flags:JSON_THROW_ON_ERROR) as $id) {
        $offer = $catalog[$id] ?? null;
        $currency = $campaign['currency'];
        if (!$offer || $offer['state'] !== 'published' || $offer['product_status'] !== 'active'
            || !paddleSandboxId($offer['provider_price'] ?? null,'pri') || empty($offer['verified_at'])
            || ($currency !== null && $offer['currency'] !== $currency
                && !in_array($currency,array_column($offer['country_prices'] ?? [],'currency_code'),true))) {
            throw new InputError('One or more offers lack a verified price or matching currency in this environment.',409);
        }
        $prices[] = $offer['provider_price'];
    }
    if (!$prices) {
        throw new InputError('The campaign needs at least one verified offer.');
    }
    $public = $campaign['eligibility'] === 'anyone';
    return [
        'description'=>$campaign['label'],'type'=>$campaign['kind'],'amount'=>$campaign['amount'],
        'currency_code'=>$campaign['currency'],'enabled_for_checkout'=>$public,'code'=>$public ? $campaign['code'] : null,
        'restrict_to'=>array_values(array_unique($prices)),'recur'=>(bool) $campaign['recurring'],
        'maximum_recurring_intervals'=>$campaign['recurring_intervals'] === null ? null : (int)$campaign['recurring_intervals'],
        'usage_limit'=>$campaign['usage_limit'] === null ? null : (int)$campaign['usage_limit'],
        'expires_at'=>$campaign['expires_at'] === null ? null : str_replace(' ','T',$campaign['expires_at']).'Z',
    ];
}

function discountCampaignMatchesProvider(array $record,array $expected): bool
{
    $prices = $record['restrict_to'] ?? [];
    $wanted = $expected['restrict_to'];
    if (!is_array($prices)) {
        return false;
    }
    sort($prices);
    sort($wanted);
    $expires = $record['expires_at'] ?? null;
    return ($record['status'] ?? null) === 'active' && ($record['enabled_for_checkout'] ?? null) === $expected['enabled_for_checkout']
        && strtoupper((string) ($record['code'] ?? '')) === ($expected['code'] ?? '')
        && ($record['type'] ?? null) === $expected['type'] && is_numeric($record['amount'] ?? null)
        && (float) $record['amount'] === (float) $expected['amount']
        && ($record['currency_code'] ?? null) === $expected['currency_code'] && $prices === $wanted
        && ($record['recur'] ?? null) === $expected['recur']
        && ($record['maximum_recurring_intervals'] ?? null) === $expected['maximum_recurring_intervals']
        && ($record['usage_limit'] ?? null) === $expected['usage_limit']
        && ($expires === null ? null : strtotime($expires)) === ($expected['expires_at'] === null ? null : strtotime($expected['expires_at']));
}

/**
 * Reconcile a reservation only after a trusted Paddle read confirms a terminal, unpaid cancellation.
 * A missing local transaction ID can mean Paddle accepted the create before the request timed out.
 */
function discountCampaignReconcileCanceled(string $environment, string $reference, array $transaction, bool $apply): void
{
    if (!in_array($environment, ['sandbox', 'live'], true) || discountCampaignReference($transaction) !== $reference
        || !paddleSandboxId($transaction['id'] ?? null, 'txn') || ($transaction['status'] ?? null) !== 'canceled'
        || ($transaction['origin'] ?? null) !== 'api' || ($transaction['collection_mode'] ?? null) !== 'automatic'
        || !paddleCheckoutIsUnpaid($transaction)) {
        throw new InputError('Paddle did not confirm a canceled, unpaid API checkout for this reservation.', 409);
    }
    transaction(static function () use ($environment, $reference, $transaction, $apply): void {
        $reservation = query("SELECT transaction_id, discount_id, provider_price, provider_customer
            FROM discount_campaign_redemptions WHERE environment=? AND reference=? AND state='reserved' FOR UPDATE",
            [$environment, $reference])->fetch();
        if (!$reservation || ($reservation['transaction_id'] !== null && $reservation['transaction_id'] !== $transaction['id'])
            || $reservation['discount_id'] !== ($transaction['discount_id'] ?? null)
            || $reservation['provider_price'] !== paddleSandboxPrice($transaction)
            || $reservation['provider_customer'] !== ($transaction['customer_id'] ?? null)) {
            throw new InputError('The Paddle transaction does not match the outstanding reservation.', 409);
        }
        if ($apply) {
            query("UPDATE discount_campaign_redemptions SET state='released', transaction_id=?
                WHERE environment=? AND reference=? AND state='reserved'",
                [$transaction['id'], $environment, $reference]);
        }
    });
}
