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
$settings = paddleSandboxSettings();
$sandboxPricing = $settings !== null && paddleSandboxRequestOriginMatches($settings);
$pricingCountry = $sandboxPricing ? commercePricingCountry($_GET['country'] ?? null) : '';
$countryQuery = $pricingCountry === '' ? '' : '&country=' . rawurlencode($pricingCountry);
$purchasePaths = $pricingCustomerId === null ? [] : customerSandboxPurchasePaths($currentPlan, $pricingCustomerId);
$upgradeChoices = array_diff_key($purchasePaths, ['@storage' => true]);
$upgrade = $pricingDetail === null && ($_GET['upgrade'] ?? null) === '1' && $pricingCustomerId !== null;
$published = $sandboxPricing ? sandboxPublishedBillingOffers(visibleOnly: true) : [];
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
$planLabels = $sandboxPricing
    ? array_intersect_key(sandboxPlanLabels(), $published)
    : array_map(static fn(array $product): string => $product['label'],
        array_filter(currentProducts(), static fn(array $product): bool => $product['product_status'] === 'active'
            && $product['kind'] === 'subscription'));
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
$detailPlans = commercePlanDetailProducts();
$detailPaths = array_flip($detailPlans);
$plans = array_keys($planLabels);
$visiblePlans = $upgrade ? array_intersect_key($planLabels, $upgradeChoices) : $planLabels;
$storagePath = $purchasePaths['@storage'] ?? null;
$storageOptions = $pricingDetail === null ? sandboxStoragePricingOffers($pricingCountry) : [];
$comparison = $pricingDetail === null ? commercePricingFeatureGroups($plans) : [];
$planFeatures = [];
foreach ($comparison as $featureGroup) {
    foreach ($featureGroup['references'] as $reference) {
        foreach (array_keys($reference['plans']) as $plan) $planFeatures[$plan][] = $reference['label'];
    }
}
