<?php
declare(strict_types=1);

/** These are Quotes catalog reads. This module never makes a Paddle request. */
function complimentaryPlans(): array
{
    $plans = [];
    foreach (['sandbox', 'live'] as $environment) {
        $catalog = paddleCommerceCatalog($environment);
        foreach ($catalog['plans'] as $productId => $offerId) {
            $offer = $catalog['offers'][$offerId];
            if ($offer['product_status'] === 'active' && empty($offer['is_default_free']) && empty($offer['fixture'])) {
                $plans[$productId] ??= $offer;
            }
        }
    }
    return $plans;
}

function complimentaryCampaignPlans(array $campaign, array $plans): array
{
    $offerIds = json_decode($campaign['offer_ids'], true, flags: JSON_THROW_ON_ERROR);
    if (!$offerIds) {
        $planId = (string) ($campaign['access_plan_id'] ?? '');
        return isset($plans[$planId]) ? [$planId => $plans[$planId]] : [];
    }
    $placeholders = implode(',', array_fill(0, count($offerIds), '?'));
    $productIds = query("SELECT v.product_id FROM commerce_offers o JOIN commerce_variants v ON v.id=o.variant_id
        WHERE o.id IN ($placeholders)", $offerIds)->fetchAll(PDO::FETCH_COLUMN);
    return array_intersect_key($plans, array_flip($productIds));
}

function complimentaryCurrentAccess(int $userId): ?array
{
    $row = query("SELECT CAST(g.plan_product_id AS CHAR) AS plan_id, g.ends_at
        FROM complimentary_access_claims g JOIN users u ON u.id=g.user_id
        WHERE g.user_id=? AND g.ends_at>UTC_TIMESTAMP() AND u.role='customer' AND u.active
        ORDER BY g.ends_at DESC LIMIT 1", [$userId])->fetch();
    return $row ?: null;
}

function complimentaryAccessEndLabel(string $date): string
{
    return (new DateTimeImmutable($date, new DateTimeZone('UTC')))->format('j F Y, H:i') . ' UTC';
}

function complimentaryHasPaidHistory(int $userId, bool $activeOnly = false): bool
{
    foreach (['paddle_live_accounts', 'paddle_sandbox_accounts'] as $table) {
        $status = $activeOnly ? " AND subscription_status IN ('active','trialing','past_due','paused')" : '';
        if (query("SELECT 1 FROM $table WHERE user_id=? AND subscription_id IS NOT NULL" . $status, [$userId])->fetchColumn()) {
            return true;
        }
    }
    return false;
}

function complimentaryClaim(int $userId, string $code, ?string $chosenPlan = null, bool $preview = false): array
{
    $code = strtoupper(trim($code));
    if (!preg_match('/\A[A-Z0-9]{1,32}\z/D', $code)) {
        throw new InputError('This complimentary offer is unavailable.');
    }
    $lock = 'quotes-complimentary-' . $userId;
    if ((int) query('SELECT GET_LOCK(?, 2)', [$lock])->fetchColumn() !== 1) {
        throw new InputError('A claim is already being processed. Try again shortly.', 409);
    }
    try {
        return transaction(static function () use ($userId, $code, $chosenPlan, $preview): array {
            if (!query("SELECT 1 FROM users WHERE id=? AND role='customer' AND active FOR SHARE", [$userId])->fetchColumn()) {
                throw new InputError('Sign in with an active customer account to claim access.', 403);
            }
            $campaign = query("SELECT *, starts_at<=UTC_TIMESTAMP() AND (expires_at IS NULL OR expires_at>UTC_TIMESTAMP()) AS in_window
                FROM discount_campaigns WHERE code=? AND campaign_type='complimentary' FOR UPDATE", [$code])->fetch();
            if (!$campaign) {
                throw new InputError('This complimentary offer is unavailable.');
            }
            $campaignId = (int) $campaign['id'];
            $prior = query('SELECT CAST(plan_product_id AS CHAR) AS plan_id, ends_at, ends_at>UTC_TIMESTAMP() AS active
                FROM complimentary_access_claims WHERE campaign_id=? AND user_id=?', [$campaignId, $userId])->fetch();
            if ($prior) {
                if (!$prior['active']) {
                    throw new InputError('This complimentary offer was already claimed.', 409);
                }
                return ['plan_id' => $prior['plan_id'], 'ends_at' => $prior['ends_at'], 'already_claimed' => true];
            }
            if ($campaign['archived'] || !$campaign['in_window']
                || ($campaign['eligibility'] === 'selected'
                    && !in_array($userId, json_decode($campaign['member_ids'], true, flags: JSON_THROW_ON_ERROR), true))
                || ($campaign['eligibility'] === 'first_paid' && complimentaryHasPaidHistory($userId))) {
                throw new InputError('This complimentary offer is unavailable.');
            }
            $plans = complimentaryCampaignPlans($campaign, complimentaryPlans());
            if (!$plans) {
                throw new InputError('This complimentary offer is unavailable.');
            }
            if (!commerceUsesDefaultPlan(customerBasePlan($userId)) || complimentaryHasPaidHistory($userId, activeOnly: true)
                || complimentaryCurrentAccess($userId) !== null) {
                throw new InputError('This account already has subscription or complimentary access.', 409);
            }
            if ($campaign['usage_limit'] !== null && (int) query('SELECT COUNT(*) FROM complimentary_access_claims WHERE campaign_id=?',
                [$campaignId])->fetchColumn() >= (int) $campaign['usage_limit']) {
                throw new InputError('This complimentary offer is unavailable.');
            }
            if ($preview || ($chosenPlan === null && count($plans) > 1)) {
                return ['choices' => array_map(static fn(array $plan): string => $plan['label'], $plans),
                    'months' => (int) $campaign['access_months']];
            }
            if ($chosenPlan !== null && !isset($plans[$chosenPlan])) {
                throw new InputError('That plan is no longer available. Enter your campaign code again.', 409);
            }
            $planId = $chosenPlan ?? (string) array_key_first($plans);
            query('INSERT INTO complimentary_access_claims (campaign_id, user_id, plan_product_id, claimed_at, ends_at)
                VALUES (?,?,?,UTC_TIMESTAMP(),DATE_ADD(UTC_TIMESTAMP(), INTERVAL ? MONTH))',
                [$campaignId, $userId, $planId, (int) $campaign['access_months']]);
            $end = query('SELECT ends_at FROM complimentary_access_claims WHERE campaign_id=? AND user_id=?',
                [$campaignId, $userId])->fetchColumn();
            return ['plan_id' => $planId, 'ends_at' => $end, 'already_claimed' => false];
        });
    } finally {
        query('SELECT RELEASE_LOCK(?)', [$lock]);
    }
}
