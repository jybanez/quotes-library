<?php
$pricingCustomerId = ($visitor['role'] ?? null) === 'customer' ? (int) $visitor['id'] : null;
$currentPlan = $pricingCustomerId === null ? null : customerPlan($pricingCustomerId);
$billingPath = '/dashboard/?section=billing';
$renderCopy = static function (array $copy, string $label): void { ?>
    <?php if ($copy['caption'] !== ''): ?><p class="pricing-plan-caption"><?= webE($copy['caption']) ?></p><?php endif ?>
    <?php if ($copy['summary'] !== ''): ?><p class="pricing-copy-summary"><?= webE($copy['summary']) ?></p><?php endif ?>
    <?php if ($copy['details'] !== ''): ?>
        <details class="pricing-copy-details">
            <summary>Details<span class="sr"> about <?= webE($label) ?></span></summary>
            <p><?= webE($copy['details']) ?></p>
        </details>
    <?php endif ?>
<?php };
$sandboxPricing = $pricingCatalog['sandbox'];
$published = $pricingCatalog['offers'];
$planLabels = $pricingCatalog['labels'];
$pricingCountry = $sandboxPricing ? commercePricingCountry($_GET['country'] ?? null) : '';
$countryQuery = $pricingCountry === '' ? '' : '&country=' . rawurlencode($pricingCountry);
$purchasePaths = $pricingCustomerId === null ? [] : customerSandboxPurchasePaths($currentPlan, $pricingCustomerId);
$livePurchasePlans = $pricingCustomerId === null ? [] : customerLivePurchasePlans($pricingCustomerId);
$upgradeChoices = $livePurchasePlans + array_diff_key($purchasePaths, ['@storage' => true]);
$upgrade = $pricingDetail === null && ($_GET['upgrade'] ?? null) === '1' && $pricingCustomerId !== null;
$countryOptions = [];
foreach ($published as $offer) {
    foreach (array_keys($offer['country_prices'] ?? []) as $country) {
        $countryOptions[$country] = Locale::getDisplayRegion('en_' . $country, 'en');
    }
}
if ($pricingCountry !== '' && !isset($countryOptions[$pricingCountry])) {
    $countryOptions[$pricingCountry] = Locale::getDisplayRegion('en_' . $pricingCountry, 'en');
}
asort($countryOptions, SORT_NATURAL | SORT_FLAG_CASE);
$freePlan = commerceDefaultPlanId();
$prices = $monthlyPrices;
if ($freePlan !== null) {
    $prices[$freePlan] = 'US$0';
}
$quotas = $cadences = [];
foreach ($planLabels as $plan => $label) {
    $offer = $published[$plan] ?? null;
    $gb = commercePlanIncludedStorage((string) $plan, $offer);
    $quotas[$plan] = $gb > 0 ? $gb . ' GB' : 'None';
    $frequency = (int) ($offer['billing_frequency'] ?? 1);
    $interval = $offer['billing_interval'] ?? 'month';
    $cadences[$plan] = (string) $plan === $freePlan ? '' : ($frequency === 1 ? '/' . $interval : ' every ' . $frequency . ' ' . $interval . 's');
    if ($offer !== null) {
        $price = commerceOfferUnitPrice($offer, $pricingCountry);
        $prices[$plan] = commerceMoneyLabel($price['currency_code'], $price['amount']);
    }
}
$displayPlans = $sandboxPricing && !$upgrade ? sandboxDisplayPlanOffers(visibleOnly: true) : [];
foreach ($displayPlans as $plan => $offer) {
    $planLabels[$plan] = $offer['label'];
    $prices[$plan] = 'US$' . number_format((int) $offer['amount_minor'] / 100, 2);
    $gb = commercePlanIncludedStorage((string) $plan, $offer);
    $quotas[$plan] = $gb > 0 ? $gb . ' GB' : '—';
    $cadences[$plan] = '/' . $offer['billing_interval'];
}
$subscriptionOrder = commerceProductOrderRanks('subscription');
uksort($planLabels, static fn($left, $right) =>
    ($subscriptionOrder[$left] ?? PHP_INT_MAX) <=> ($subscriptionOrder[$right] ?? PHP_INT_MAX));
$detailPaths = array_flip($detailPlans);
$plans = array_keys($planLabels);
$visiblePlans = $upgrade ? array_intersect_key($planLabels, $upgradeChoices) : $planLabels;
$livePricing = billingCheckoutSettings(paddleSandboxConfiguration())['mode'] === 'live';
$storagePath = $livePricing ? null : ($purchasePaths['@storage'] ?? null);
$storageOptions = match (true) {
    $pricingDetail !== null => [],
    $livePricing => paddleLiveStoragePricingOffers(),
    default => sandboxStoragePricingOffers($pricingCountry),
};
if ($storageOptions !== []) {
    $addonOrder = commerceProductOrderRanks('addon');
    uasort($storageOptions, static fn(array $left, array $right) =>
        ($addonOrder[$left['product_id']] ?? PHP_INT_MAX) <=> ($addonOrder[$right['product_id']] ?? PHP_INT_MAX));
}
$comparison = $pricingDetail === null || $currentPlan !== null ? commercePricingFeatureGroups($plans) : [];
$planFeatures = [];
foreach ($comparison as $featureGroup) {
    foreach ($featureGroup['references'] as $referenceKey => $reference) {
        foreach (array_keys($reference['plans']) as $plan) $planFeatures[$plan][$referenceKey] = $reference['label'];
    }
}
$pricingPlanState = static function (?string $plan) use ($currentPlan, $planFeatures, $purchasePaths): ?string {
    if ($plan === null || $currentPlan === null) {
        return null;
    }
    if ($plan === $currentPlan) {
        return 'Current plan';
    }
    $features = $planFeatures[$plan] ?? [];
    if ($features !== [] && !isset($purchasePaths[$plan])
        && array_diff_key($features, $planFeatures[$currentPlan] ?? []) === []) {
        return 'Included in your plan';
    }
    return null;
};
