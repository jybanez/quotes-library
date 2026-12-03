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
$upgrade = ($_GET['upgrade'] ?? null) === '1' && $pricingCustomerId !== null;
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
$plans = array_keys($planLabels);
$visiblePlans = $upgrade ? array_intersect_key($planLabels, $upgradeChoices) : $planLabels;
$storagePath = $purchasePaths['@storage'] ?? null;
$storageOptions = sandboxStoragePricingOffers($pricingCountry);
$comparison = commercePricingFeatureGroups($plans);
$planFeatures = [];
foreach ($comparison as $category) {
    foreach ($category['references'] as $reference) {
        foreach (array_keys($reference['plans']) as $plan) $planFeatures[$plan][] = $reference['label'];
    }
}
?>
<div class="wrap page pricing-page" data-pricing-page
    <?php if (isset($pricingSandbox)): ?>
        data-sandbox-checkout data-client-token="<?= webE($pricingSandbox) ?>"
        data-csrf="<?= webE($authToken) ?>" data-pricing-country="<?= webE($pricingCountry) ?>" data-checkout-on-pricing
    <?php endif ?>>
    <header class="pricing-heading">
        <div>
            <h1 class="page-title"><?= webE(match (true) {
                !$upgrade => 'Pricing',
                !$visiblePlans => 'Subscription upgrades',
                count($visiblePlans) === 1 => 'Upgrade to ' . reset($visiblePlans),
                default => 'Choose an upgrade',
            }) ?></h1>
            <?php if (!$upgrade): ?><p>Compare Quotes Library plans.</p><?php endif ?>
            <?php if ($upgrade && !$upgradeChoices): ?><p>Online upgrades are currently unavailable for your account.</p><?php endif ?>
        </div>
        <?php if ($upgrade): ?>
            <a class="ui-button" href="/pricing/<?= $pricingCountry === '' ? '' : '?country=' . webE($pricingCountry) ?>">View all plans</a>
        <?php elseif ($pricingCustomerId !== null && !commerceUsesDefaultPlan($currentPlan)): ?>
            <a class="ui-button" href="<?= webE($billingPath) ?>">View billing</a>
        <?php endif ?>
    </header>
    <?php if ($sandboxPricing): ?><p><strong>Test mode.</strong> Prices shown are for Paddle Sandbox.</p><?php endif ?>
    <?php if ($countryOptions && (!$upgrade || $upgradeChoices)): ?>
        <form method="get" action="/pricing/" class="pricing-country">
            <?php if ($upgrade): ?><input type="hidden" name="upgrade" value="1"><?php endif ?>
            <label>Pricing country
                <select name="country" class="ui-input">
                    <option value="">Default (USD)</option>
                    <?php foreach ($countryOptions as $country => $label): ?>
                        <option value="<?= webE($country) ?>"<?= $country === $pricingCountry ? ' selected' : '' ?>><?= webE($label) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <button class="ui-button" type="submit">Show prices</button>
            <p><?= $pricingCustomerId !== null && !commerceUsesDefaultPlan($currentPlan)
                ? 'Your upgrade preview uses your subscription’s billing currency.'
                : 'Use the same billing country in checkout to see these prices.' ?></p>
        </form>
    <?php endif ?>
    <?php if ($pricingCustomerId !== null && !commerceUsesDefaultPlan($currentPlan) && $upgradeChoices): ?>
        <link rel="stylesheet" href="/assets/sandbox-upgrade.css?v=1">
        <script type="module" src="/assets/sandbox-upgrade.js?v=4"></script>
    <?php endif ?>
    <div class="pricing-plans<?= $upgrade ? ' pricing-plans--upgrade' : '' ?><?= count($visiblePlans) > 3 ? ' pricing-plans--examples' : '' ?>">
        <?php foreach ($visiblePlans as $plan => $label):
            $displayOnly = isset($displayPlans[$plan]);
            $copy = commerceProductCopy($displayPlans[$plan] ?? $published[$plan] ?? currentProducts()[$plan] ?? null);
            $isCurrent = (string) $plan === $currentPlan;
            $state = match (true) {
                $isCurrent => 'Current plan',
                (string) $plan === $freePlan && $currentPlan !== null => 'Included in your plan',
                default => null,
            };
        ?>
            <section class="pricing-plan pricing-plan--<?= webE((string) $plan) ?><?= $isCurrent ? ' pricing-plan--current' : '' ?>" aria-labelledby="pricing-<?= webE((string) $plan) ?>-title">
                <h2 id="pricing-<?= webE((string) $plan) ?>-title"><?= webE($displayOnly || str_ends_with($label, ' Plan') ? $label : $label . ' Plan') ?></h2>
                <?php $renderCopy($copy, $label); ?>
                <?php if ($displayOnly): ?><p>Display only</p><?php endif ?>
                <?php if (isset($prices[$plan])): ?>
                    <p class="pricing-price"><?= webE($prices[$plan]) ?><?php if ($cadences[$plan] !== ''): ?><span><?= webE($cadences[$plan]) ?></span><?php endif ?></p>
                <?php endif ?>
                <?php if (isset($planFeatures[$plan])): ?>
                <ul class="pricing-features">
                    <?php foreach ($planFeatures[$plan] as $feature): ?><li><?= webE($feature) ?></li><?php endforeach ?>
                </ul>
                <?php endif ?>
                <?php if (!$displayOnly): ?>
                <div class="pricing-plan-end">
                    <p class="pricing-included-storage">
                        <?php if ((string) $plan === $freePlan && $quotas[$plan] === 'None'): ?>No included storage
                        <?php else: ?><strong><?= webE($quotas[$plan]) ?></strong> storage included
                        <?php endif ?>
                    </p>
                    <div class="pricing-plan-actions"<?= isset($pricingSandbox, $purchasePaths[$plan]) ? ' data-checkout-action' : '' ?>>
                        <?php if (!$visitor && isset($prices[$plan])): ?>
                            <button class="ui-button ui-button-primary pricing-plan-action" type="button" data-auth="register"
                                data-auth-price="<?= webE($prices[$plan] . $cadences[$plan]) ?>"<?php if ((string) $plan !== $freePlan): ?>
                                data-auth-title="Sign up for <?= webE($label) ?>"
                                data-pricing-billing="<?= webE($billingPath . '&plan=' . $plan . $countryQuery) ?>"<?php endif ?>>Sign up for <?= webE($label) ?></button>
                        <?php elseif ($state !== null): ?>
                            <div class="pricing-plan-state"><?= webE($state) ?></div>
                        <?php elseif (isset($purchasePaths[$plan])): ?>
                            <?php if (isset($pricingSandbox)): ?>
                                <button class="ui-button ui-button-primary pricing-plan-action" type="button" data-checkout-plan="<?= webE((string) $plan) ?>">Upgrade to <?= webE($label) ?></button>
                                <p class="status" role="status" data-checkout-status></p>
                                <button class="ui-button" type="button" data-checkout-refresh hidden>Refresh Pricing</button>
                            <?php elseif (!commerceUsesDefaultPlan($currentPlan)): ?>
                                <button class="ui-button ui-button-primary pricing-plan-action" type="button" data-sandbox-upgrade="<?= webE((string) $plan) ?>">Upgrade to <?= webE($label) ?></button>
                                <p class="status" role="status" data-sandbox-upgrade-status></p>
                                <button class="ui-button" type="button" data-sandbox-upgrade-refresh hidden>Refresh Pricing</button>
                            <?php else: ?>
                                <a class="ui-button ui-button-primary pricing-plan-action" href="<?= webE($purchasePaths[$plan] . $countryQuery) ?>">Upgrade to <?= webE($label) ?></a>
                            <?php endif ?>
                        <?php endif ?>
                    </div>
                </div>
                <?php endif ?>
            </section>
        <?php endforeach ?>
    </div>
    <?php if (!$upgrade): ?>
    <?php if ($storageOptions): ?>
        <section class="pricing-storage" aria-labelledby="pricing-storage-title">
            <div>
                <h2 id="pricing-storage-title">Extra Storage</h2>
                    <?php foreach ($storageOptions as $offer): ?>
                        <?php $copy = commerceProductCopy($offer); ?>
                        <?php if ($offer['label'] !== 'Extra Storage' || count($storageOptions) > 1): ?>
                            <h3><?= webE($offer['label']) ?></h3>
                        <?php endif ?>
                        <?php $renderCopy($copy, $offer['label']); ?>
                        <p><?= webE($offer['price']) ?> per additional <?= (int) $offer['gb'] ?> GB<?php if ($offer['eligible']): ?>
                            for <?= webE(implode(' and ', array_map(static fn(string|int $plan): string => $planLabels[$plan] ?? sandboxPlanLabels()[$plan], $offer['eligible']))) ?><?php endif ?></p>
                    <?php endforeach ?>
            </div>
            <?php if ($storagePath !== null): ?>
                <a class="ui-button" href="<?= webE($storagePath) ?>">Add Storage</a>
            <?php endif ?>
        </section>
    <?php endif ?>
    <details class="pricing-comparison">
        <summary>Compare all features</summary>
        <table aria-label="Quotes Library features by plan">
            <colgroup>
                <col>
                <?php foreach ($plans as $plan): ?>
                    <col<?= (string) $plan === $currentPlan ? ' class="pricing-comparison-current"' : '' ?>>
                <?php endforeach ?>
            </colgroup>
            <thead>
                <tr>
                    <th scope="col">Feature</th>
                    <?php foreach ($planLabels as $plan => $label): ?>
                        <th scope="col">
                            <?= webE($label) ?>
                            <?php if (isset($prices[$plan])): ?>
                                <small><?= webE($prices[$plan]) ?><?= webE($cadences[$plan] === '/month' ? '/mo' : $cadences[$plan]) ?></small>
                            <?php endif ?>
                            <?php if ((string) $plan === $currentPlan): ?>
                                <small class="pricing-comparison-current-label">Current plan</small>
                            <?php elseif (isset($displayPlans[$plan])): ?>
                                <small>Display only</small>
                            <?php endif ?>
                        </th>
                    <?php endforeach ?>
                </tr>
            </thead>
            <?php foreach ($comparison as $category): ?>
                <tbody>
                    <tr class="pricing-comparison-group"><th scope="rowgroup" colspan="<?= count($plans) + 1 ?>"><?= webE($category['label']) ?></th></tr>
                    <?php foreach ($category['references'] as $feature): ?>
                        <tr>
                            <th scope="row"><?= webE($feature['label']) ?></th>
                            <?php foreach ($plans as $plan): ?>
                                <td>
                                    <?php if (!isset($feature['plans'][$plan])): ?>
                                        <span aria-hidden="true">—</span><span class="sr">Unavailable</span>
                                    <?php else: ?>
                                        <span aria-hidden="true" class="pricing-included">✓</span><span class="sr">Included</span>
                                    <?php endif ?>
                                </td>
                            <?php endforeach ?>
                        </tr>
                    <?php endforeach ?>
                </tbody>
            <?php endforeach ?>
            <tbody>
                <tr class="pricing-comparison-group"><th scope="rowgroup" colspan="<?= count($plans) + 1 ?>">Storage</th></tr>
                <tr>
                    <th scope="row">Included storage</th>
                    <?php foreach ($quotas as $quota): ?><td><?= webE($quota) ?></td><?php endforeach ?>
                </tr>
                <?php foreach ($storageOptions as $offer): ?>
                    <tr>
                        <th scope="row">Extra Storage · <?= (int) $offer['gb'] ?> GB <small><?= webE($offer['price']) ?></small></th>
                        <?php foreach ($plans as $plan): ?>
                            <td><?php if (in_array($plan, $offer['eligible'], true)): ?>Paid add-on
                            <?php else: ?><span aria-hidden="true">—</span><span class="sr">Unavailable</span><?php endif ?></td>
                        <?php endforeach ?>
                    </tr>
                <?php endforeach ?>
            </tbody>
        </table>
    </details>
    <?php endif ?>
</div>
