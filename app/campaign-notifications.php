<?php
declare(strict_types=1);

function customerCampaignOffers(int $userId, ?int $campaignId = null, bool $onlyUnnotified = false): array
{
    $checkout = billingCheckoutSettings(paddleSandboxSettings());
    $mode = $checkout['mode'];
    $params = [$mode, $userId];
    $target = '';
    if ($campaignId !== null) {
        $target = ' AND c.id=?';
        $params[] = $campaignId;
    }
    if ($onlyUnnotified) {
        $target .= ' AND NOT EXISTS (SELECT 1 FROM customer_notifications n WHERE n.recipient_id=? AND n.campaign_id=c.id)';
        $params[] = $userId;
    }
    $campaigns = query("SELECT c.*, m.verified_version, m.provider_state
        FROM discount_campaigns c
        LEFT JOIN discount_campaign_mappings m ON m.campaign_id=c.id AND m.environment=?
        WHERE NOT c.archived AND c.starts_at<=UTC_TIMESTAMP()
          AND (c.expires_at IS NULL OR c.expires_at>UTC_TIMESTAMP())
          AND (c.eligibility='first_paid' OR (c.eligibility='selected' AND JSON_CONTAINS(c.member_ids, CAST(? AS JSON))))
        $target", $params)->fetchAll();
    if (!$campaigns || !commerceUsesDefaultPlan(customerBasePlan($userId))) {
        return [];
    }
    $catalog = [];
    if ($checkout['enabled'] && $mode === 'live') {
        $catalog = paddleLivePlanOffers();
    } elseif ($checkout['enabled'] && paddleSandboxSettings() !== null) {
        foreach (array_keys(sandboxPlanOffers()) as $plan) {
            $catalog[$plan] = sandboxPlanOffer((string) $plan);
        }
        $catalog = array_filter($catalog);
    }
    $canClaim = complimentaryCurrentAccess($userId) === null && !complimentaryHasPaidHistory($userId, activeOnly: true);
    $hasPaidHistory = complimentaryHasPaidHistory($userId);
    $billingAccounts = $mode === 'live' ? 'paddle_live_accounts' : 'paddle_sandbox_accounts';
    $hasModePaidHistory = $hasPaidHistory && (bool) query("SELECT 1 FROM $billingAccounts
        WHERE user_id=? AND subscription_id IS NOT NULL", [$userId])->fetchColumn();
    $offers = [];
    foreach ($campaigns as $campaign) {
        if ($campaign['campaign_type'] === 'complimentary') {
            if (!$canClaim || ($campaign['eligibility'] === 'first_paid' && $hasPaidHistory)
                || !complimentaryCampaignPlans($campaign, complimentaryPlans())) {
                continue;
            }
            $used = query('SELECT COUNT(*) AS total, COALESCE(SUM(user_id=?),0) AS mine
                FROM complimentary_access_claims WHERE campaign_id=?', [$userId, $campaign['id']])->fetch();
        } else {
            if (($campaign['eligibility'] === 'first_paid' && $hasModePaidHistory)
                || $campaign['provider_state'] !== 'active' || (int) $campaign['verified_version'] !== (int) $campaign['version']) {
                continue;
            }
            $eligible = json_decode($campaign['offer_ids'], true, flags: JSON_THROW_ON_ERROR);
            $campaign['eligible_plans'] = array_filter($catalog,
                static fn(array $offer): bool => in_array((int) $offer['offer_id'], $eligible, true));
            if (!$campaign['eligible_plans']) {
                continue;
            }
            $used = query("SELECT COUNT(*) AS total, COALESCE(SUM(user_id=? AND state='redeemed'),0) AS mine
                FROM discount_campaign_redemptions WHERE campaign_id=? AND environment=? AND state IN ('reserved','redeemed')",
                [$userId, $campaign['id'], $mode])->fetch();
        }
        if (!(int) $used['mine'] && ($campaign['usage_limit'] === null || (int) $used['total'] < (int) $campaign['usage_limit'])) {
            $offers[] = $campaign;
        }
    }
    return $offers;
}

function syncCustomerCampaignNotifications(int $userId): void
{
    // The serving checkout can receive code before schema migrations are applied.
    if (!query("SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE()
        AND table_name='customer_notifications' AND column_name='campaign_id'")->fetchColumn()) {
        return;
    }
    foreach (customerCampaignOffers($userId, onlyUnnotified: true) as $campaign) {
        $kind = $campaign['campaign_type'] === 'complimentary' ? 'complimentary_campaign' : 'discount_campaign';
        query('INSERT INTO customer_notifications (recipient_id, campaign_id, kind, source_id)
            VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE read_at=customer_notifications.read_at',
            [$userId, $campaign['id'], $kind, $campaign['id']]);
    }
}
