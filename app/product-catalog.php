<?php
declare(strict_types=1);

require_once __DIR__ . '/plan-features.php';
require_once __DIR__ . '/commerce-prices.php';

function currentProducts(bool $refresh = false): array
{
    static $products = null;
    if (!$refresh && $products !== null) {
        return $products;
    }
    return $products = query("SELECT CAST(v.product_id AS CHAR) AS product_id, v.id AS source_version, v.label, v.monthly_usd_cents, v.storage_gb, p.status AS product_status, p.kind, p.is_default_free, c.caption, c.summary, c.details
        FROM commerce_product_versions v JOIN commerce_products p ON p.id=v.product_id
        LEFT JOIN commerce_product_copy c ON c.version_id=v.id
        WHERE v.id IN (SELECT MAX(id) FROM commerce_product_versions WHERE state = 'current' GROUP BY product_id)")
        ->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
}

function sandboxCatalog(bool $refresh = false): array
{
    return paddleCommerceCatalog('sandbox', $refresh);
}

function paddleCommerceCatalog(string $environment, bool $refresh = false): array
{
    static $catalogs = [];
    if (!$refresh && isset($catalogs[$environment])) {
        return $catalogs[$environment];
    }
    $offers = query("SELECT o.id, o.id AS offer_id, CAST(v.product_id AS CHAR) AS product_id, v.source_version, v.label, o.state, o.amount_minor,
        COALESCE(cp.version_id, v.source_version) AS presentation_version, c.caption, c.summary, c.details,
        o.currency, o.billing_interval, o.billing_frequency, f.kind, f.capacity_gb,
        m.provider_product, m.provider_price, m.verified_at, d.offer_id AS display_plan,
        t.product_id IS NOT NULL AS fixture, p.status AS product_status, p.sub_kind, p.is_default_free, pt.capabilities, CAST(pt.upgrade_product_id AS CHAR) AS upgrade_product_id
        FROM commerce_offers o JOIN commerce_variants v ON v.id=o.variant_id
        JOIN commerce_products p ON p.id=v.product_id
        JOIN commerce_variant_fulfillment f ON f.variant_id=v.id
        LEFT JOIN commerce_offer_mappings m ON m.offer_id=o.id AND m.provider='paddle' AND m.environment=?
        LEFT JOIN commerce_sandbox_display_plans d ON d.offer_id=o.id
        LEFT JOIN commerce_sandbox_catalog_fixtures t ON t.product_id=v.product_id
        LEFT JOIN commerce_plan_terms pt ON pt.source_version=v.source_version
        LEFT JOIN commerce_offer_presentation cp ON cp.offer_id=o.id AND cp.environment=?
        LEFT JOIN commerce_product_copy c ON c.version_id=COALESCE(cp.version_id, v.source_version)
        WHERE o.channel='billing' AND (m.offer_id IS NOT NULL OR p.is_default_free
            OR (?='sandbox' AND d.offer_id IS NOT NULL))
        ORDER BY o.id", [$environment, $environment, $environment])
        ->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
    $relations = query("SELECT addon_offer_id, parent_offer_id, min_quantity, max_quantity
        FROM commerce_addon_eligibility WHERE attachment_scope='subscription'")->fetchAll();
    foreach (query('SELECT offer_id,country,currency,amount_minor FROM commerce_offer_country_prices') as $regional) {
        if (isset($offers[$regional['offer_id']])) {
            $offers[$regional['offer_id']]['country_prices'][$regional['country']] = [
                'currency_code' => $regional['currency'], 'amount' => (string) $regional['amount_minor'],
            ];
        }
    }
    $catalog = ['offers' => $offers, 'prices' => [], 'plans' => [], 'eligibility' => [], 'addon_history' => [],
        'addon_policy' => [], 'addon_overrides' => []];
    foreach ($offers as $id => $offer) {
        if ($offer['provider_price'] !== null) {
            $catalog['prices'][$offer['provider_price']] = $id;
        }
        if ($offer['kind'] === 'plan' && $offer['state'] === 'published') {
            $catalog['plans'][$offer['product_id']] = $id;
        }
    }
    foreach ($relations as $relation) {
        if (isset($offers[$relation['addon_offer_id']], $offers[$relation['parent_offer_id']])) {
            $catalog['eligibility'][$relation['addon_offer_id']][$relation['parent_offer_id']] = $relation;
        }
    }
    foreach (query('SELECT addon_offer_id,parent_offer_id,min_quantity,max_quantity FROM commerce_subscription_addon_history') as $relation) {
        if (isset($offers[$relation['addon_offer_id']], $offers[$relation['parent_offer_id']])) {
            $catalog['addon_history'][$relation['addon_offer_id']][$relation['parent_offer_id']] = $relation;
        }
    }
    foreach (query('SELECT product_id FROM commerce_plan_addon_versions WHERE inherits_legacy=FALSE') as $version) {
        $catalog['addon_policy'][$version['product_id']] = [];
    }
    foreach (query('SELECT plan_product_id,addon_product_id,min_quantity,max_quantity,excluded FROM commerce_plan_addon_rules') as $rule) {
        $policy = isset($catalog['addon_policy'][$rule['plan_product_id']]) ? 'addon_policy' : 'addon_overrides';
        $catalog[$policy][$rule['plan_product_id']][$rule['addon_product_id']] = $rule;
    }
    return $catalogs[$environment] = $catalog;
}

function commerceProductId(string $value): bool
{
    return preg_match('/\A[1-9][0-9]{0,19}\z/D', $value) === 1
        && (strlen($value) < 20 || strcmp($value, '18446744073709551615') <= 0);
}

function commerceProductOrderRanks(string $kind): array
{
    return array_flip(query('SELECT CAST(p.id AS CHAR) FROM commerce_products p
        LEFT JOIN commerce_product_order saved ON saved.product_id=p.id
        WHERE p.kind=? ORDER BY COALESCE(saved.position, p.id)', [$kind])->fetchAll(PDO::FETCH_COLUMN));
}

function commerceUsesDefaultPlan(?string $productId): bool
{
    return $productId === null || $productId === commerceDefaultPlanId();
}
function commerceDefaultPlanId(): ?string
{
    $id = query('SELECT CAST(id AS CHAR) FROM commerce_products WHERE is_default_free')->fetchColumn();
    return $id === false ? null : $id;
}

function commercePlanDetailProducts(): array
{
    $plans = [];
    $free = commerceDefaultPlanId();
    if ($free !== null) $plans['free'] = $free;

    // The first version identifies the original tier even when its catalog label is edited.
    foreach (query("SELECT CAST(p.id AS CHAR) AS product_id, LOWER(TRIM(v.label)) AS tier
        FROM commerce_products p JOIN commerce_product_versions v
            ON v.id = (SELECT MIN(first_version.id) FROM commerce_product_versions first_version WHERE first_version.product_id = p.id)
        WHERE p.kind = 'subscription' AND NOT p.is_default_free AND LOWER(TRIM(v.label)) IN ('plus', 'pro')
        ORDER BY p.id") as $plan) {
        $plans[$plan['tier']] ??= $plan['product_id'];
    }
    return $plans;
}

function commerceProductCopy(?array $record): array
{
    return ['caption' => $record['caption'] ?? '', 'summary' => $record['summary'] ?? '', 'details' => $record['details'] ?? ''];
}

function sandboxPublishedBillingOffers(bool $visibleOnly = false): array
{
    $published = [];
    foreach (sandboxCatalog()['offers'] as $offer) {
        if ((!$visibleOnly || $offer['product_status'] === 'active') && in_array($offer['kind'], ['plan', 'storage'], true) && $offer['state'] === 'published' && ($offer['provider_price'] !== null
            || ($offer['kind'] === 'plan' && !empty($offer['is_default_free'])))) {
            $published[$offer['product_id']] = $offer;
        }
    }
    return $published;
}

function sandboxCatalogFixtureIds(): array
{
    static $codes;
    return $codes ??= query('SELECT CAST(product_id AS CHAR) FROM commerce_sandbox_catalog_fixtures')->fetchAll(PDO::FETCH_COLUMN);
}

function sandboxDisplayPlanOffers(bool $visibleOnly = false): array
{
    $plans = [];
    foreach (sandboxCatalog()['offers'] as $offer) {
        if ((!$visibleOnly || $offer['product_status'] === 'active') && $offer['display_plan'] !== null && $offer['state'] === 'published') {
            $plans[$offer['product_id']] = $offer;
        }
    }
    return $plans;
}

function sandboxPublishedFixtureOffers(bool $visibleOnly = false): array
{
    $offers = [];
    foreach (sandboxCatalog()['offers'] as $offer) {
        if ($offer['fixture'] && (!$visibleOnly || $offer['product_status'] === 'active')
            && $offer['state'] === 'published' && $offer['kind'] === 'instruction'
            && $offer['currency'] === 'USD' && $offer['amount_minor'] > 0 && $offer['billing_interval'] === null
            && $offer['billing_frequency'] === null && $offer['provider_price'] !== null && $offer['verified_at'] !== null) {
            $offers[$offer['product_id']] = $offer;
        }
    }
    return $offers;
}

function sandboxStoragePricingOffers(string $country = ''): array
{
    $catalog = sandboxCatalog();
    $eligible = [];
    foreach (array_keys(sandboxPlanOffers()) as $planKey) {
        $plan = (string) $planKey;
        foreach (array_keys(sandboxStorageOffers($plan, $catalog['plans'][$plan])) as $offerId) {
            $eligible[$offerId][] = $plan;
        }
    }
    $offers = [];
    foreach (sandboxPublishedBillingOffers(visibleOnly: true) as $offer) {
        if ($offer['kind'] !== 'storage') continue;
        $id = (int) $offer['offer_id'];
        $offers[$id] = sandboxStorageOfferDetails($id, $offer, $country) + ['eligible' => $eligible[$id] ?? []];
    }
    return $offers;
}

function sandboxPlanOffers(bool $sellableOnly = true): array
{
    $catalog = sandboxCatalog();
    $offers = [];
    foreach ($catalog['plans'] as $plan => $id) {
        $offer = $catalog['offers'][$id];
        if ($offer['provider_price'] !== null && (!$sellableOnly || $offer['product_status'] === 'active')) {
            $offers[$plan] = ['id' => $offer['provider_price'], 'cents' => (int) $offer['amount_minor']];
        }
    }
    return $offers;
}

function sandboxPlanLabels(): array
{
    $catalog = sandboxCatalog();
    $labels = [];
    foreach ($catalog['plans'] as $plan => $id) {
        $labels[$plan] = $catalog['offers'][$id]['label'];
    }
    return $labels;
}

function sandboxPlanOffer(?string $plan, ?int $id = null): ?array
{
    if ($plan === null) return null;
    $catalog = sandboxCatalog();
    $offer = $catalog['offers'][$id ?? $catalog['plans'][$plan] ?? null] ?? null;
    return ($offer['kind'] ?? null) === 'plan' && $offer['product_id'] === $plan ? $offer : null;
}

function commercePlanCapabilities(?array $offer): array
{
    $capabilities = json_decode($offer['capabilities'] ?? '[]', true) ?: [];
    return array_values(array_diff($capabilities, ['storage-addons']));
}

function sandboxStorageOffers(?string $plan, ?int $parent = null): array
{
    if ($plan === null) return [];
    $catalog = sandboxCatalog();
    $parent ??= $catalog['plans'][$plan] ?? null;
    $parentOffer = $catalog['offers'][$parent] ?? null;
    $offers = [];
    foreach ($catalog['offers'] as $id => $offer) {
        if (!commerceStorageOfferAvailable($offer, $parentOffer) || $parentOffer['product_id'] !== $plan) {
            continue;
        }
        $rule = commerceStoragePurchaseRule($catalog, $plan, (int) $parent, (int) $id);
        if ($rule === null) {
            continue;
        }
        if ($offer['sub_kind'] === 'storage') {
            $cadence = commerceAssignedAddonCadence($catalog, commerceAddonAssignedPlanIds($catalog, $offer['product_id']));
            if (!commerceAddonCadenceMatchesOffer($cadence, $offer)) {
                continue;
            }
        }
        $offers[$id] = sandboxStorageOfferDetails($id, $offer) + [
            'minimum' => (int) $rule['min_quantity'], 'maximum' => (int) $rule['max_quantity'],
        ];
    }
    return $offers;
}

function commercePlanAddonAssignments(array $catalog, string $plan): array
{
    if (isset($catalog['addon_policy'][$plan])) {
        return $catalog['addon_policy'][$plan];
    }
    $parent = $catalog['plans'][$plan] ?? null;
    $rules = [];
    foreach ($catalog['offers'] as $id => $offer) {
        if (isset($catalog['eligibility'][$id][$parent])) {
            $rules[$offer['product_id']] = $catalog['eligibility'][$id][$parent];
        }
    }
    foreach ($catalog['addon_overrides'][$plan] ?? [] as $code => $rule) {
        if ($rule['excluded']) {
            unset($rules[$code]);
        } else {
            $rules[$code] ??= $rule;
        }
    }
    return $rules;
}

function commerceAddonAssignedPlanIds(array $catalog, string $addon): array
{
    $plans = array_keys($catalog['plans'] + $catalog['addon_policy'] + $catalog['addon_overrides']);
    return array_values(array_filter(array_map('strval', $plans), static fn(string $plan): bool => isset(commercePlanAddonAssignments($catalog, $plan)[$addon])));
}

function commerceOfferBillingCycle(?array $offer): ?array
{
    $interval = $offer['billing_interval'] ?? null;
    $frequency = (int) ($offer['billing_frequency'] ?? 0);
    return in_array($interval, ['day', 'week', 'month', 'year'], true) && $frequency > 0
        ? ['interval' => $interval, 'frequency' => $frequency] : null;
}

function commerceAddonCadenceMatchesOffer(?array $cadence, array $offer): bool
{
    return !in_array($cadence['state'] ?? null, ['conflict', 'unavailable'], true)
        && (empty($cadence['cycle']) || $cadence['cycle'] === commerceOfferBillingCycle($offer));
}

function commerceAssignedAddonCadence(array $catalog, array $plans): array
{
    $cycles = [];
    $missing = [];
    foreach ($plans as $plan) {
        $offer = $catalog['offers'][$catalog['plans'][$plan] ?? null] ?? null;
        $cycle = commerceOfferBillingCycle($offer);
        $label = $offer['label'] ?? $plan;
        if ($cycle === null) {
            $missing[] = $label;
        } else {
            $cycles[$cycle['frequency'] . ':' . $cycle['interval']][] = $label;
        }
    }
    if ($missing) {
        return ['cycle' => null, 'state' => 'unavailable',
            'message' => 'Published billing terms are unavailable for ' . implode(', ', $missing) . '. Update the plan assignments or publish its billing terms.'];
    }
    if (count($cycles) > 1) {
        return ['cycle' => null, 'state' => 'conflict', 'message' => 'Assigned plans have different billing cadences: '
            . implode(' / ', array_map(static fn(array $labels): string => implode(', ', $labels), $cycles)) . '. Assign plans with matching cadence.'];
    }
    if ($cycles === []) {
        return ['cycle' => null, 'state' => 'unassigned', 'message' => ''];
    }
    [$frequency, $interval] = explode(':', array_key_first($cycles), 2);
    return ['cycle' => ['interval' => $interval, 'frequency' => (int) $frequency], 'state' => 'inherited',
        'message' => 'Billing cadence inherited from ' . implode(', ', reset($cycles)) . '.'];
}

function commerceStorageOfferAvailable(array $offer, ?array $parent): bool
{
    return ($parent['kind'] ?? null) === 'plan' && $parent['provider_price'] !== null
        && $offer['kind'] === 'storage' && ($offer['sub_kind'] ?? null) !== 'license'
        && $offer['state'] === 'published' && $offer['product_status'] === 'active'
        && $offer['provider_price'] !== null && $offer['currency'] === $parent['currency']
        && $offer['billing_interval'] !== null && $offer['billing_interval'] === $parent['billing_interval']
        && (int) $offer['billing_frequency'] === (int) $parent['billing_frequency'];
}

function commerceStoragePurchaseRule(array $catalog, string $plan, int $parent, int $addon): ?array
{
    $legacy = $catalog['eligibility'][$addon][$parent] ?? null;
    $code = $catalog['offers'][$addon]['product_id'];
    $policy = $catalog['addon_policy'][$plan] ?? null;
    if ($policy === null) {
        $override = $catalog['addon_overrides'][$plan][$code] ?? null;
        return !empty($override['excluded']) ? null : ($legacy ?? $override);
    }
    $assigned = $policy[$code] ?? null;
    return $assigned === null ? null : ($legacy ?? $assigned);
}

function sandboxStorageOfferDetails(int $id, array $offer, string $country = ''): array
{
    $price = commerceOfferUnitPrice($offer, $country);
    return ['id' => $id, 'version' => (int) $offer['source_version'],
        'product_id' => $offer['product_id'], 'label' => $offer['label'], 'gb' => (int) $offer['capacity_gb'],
        'price' => commerceMoneyLabel($price['currency_code'], $price['amount']) . '/month',
        'provider_price' => $offer['provider_price']] + commerceProductCopy($offer);
}
