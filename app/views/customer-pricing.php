<div class="wrap page pricing-page" data-pricing-page
    <?php require __DIR__ . '/pricing-checkout-attributes.php'; ?>>
    <header class="pricing-heading">
        <div>
            <h1 class="page-title"><?= webE(match (true) {
                !$upgrade => 'Pricing',
                !$visiblePlans => 'Subscription upgrades',
                count($visiblePlans) === 1 => 'Upgrade to ' . reset($visiblePlans),
                default => 'Choose an upgrade',
            }) ?></h1>
            <?php if (!$upgrade): ?>
                <p>Compare Quotes Library plans.</p>
                <p><a href="/pricing/?claim=1" data-complimentary-claim>Claim complimentary access</a></p>
            <?php endif ?>
            <?php if ($upgrade && !$upgradeChoices): ?><p>Online upgrades are currently unavailable for your account.</p><?php endif ?>
        </div>
        <?php if ($upgrade): ?>
            <a class="ui-button" href="/pricing/<?= $pricingCountry === '' ? '' : '?country=' . webE($pricingCountry) ?>">View all plans</a>
        <?php elseif ($pricingCustomerId !== null && !commerceUsesDefaultPlan($currentPlan)): ?>
            <a class="ui-button" href="<?= webE($billingPath) ?>">View billing</a>
        <?php endif ?>
    </header>
    <?php if (isset($_GET['offer'])): ?>
        <?php if ($pricingOffer === null): ?>
            <p role="status">This discount is no longer available.</p>
        <?php else: ?>
            <?php
            $discountLabel = $pricingOffer['kind'] === 'percentage' ? $pricingOffer['amount'] . '%'
                : commerceMoneyLabel($pricingOffer['currency'], $pricingOffer['amount']);
            $discountTerm = !$pricingOffer['recurring'] ? 'Applies to the first bill.'
                : ($pricingOffer['recurring_intervals'] === null ? 'Applies to every renewal.'
                    : 'Applies for ' . (int) $pricingOffer['recurring_intervals'] . ' billing intervals.');
            ?>
            <section class="customer-card">
                <h2><?= webE($pricingOffer['label']) ?></h2>
                <p>Get <?= webE($discountLabel) ?> off <?= webE(implode(', ', array_column($pricingOffer['eligible_plans'], 'label'))) ?>. <?= webE($discountTerm) ?></p>
                <?php if ($pricingOffer['expires_at'] !== null): ?><p>Claim by <?= webE(complimentaryAccessEndLabel($pricingOffer['expires_at'])) ?>.</p><?php endif ?>
            </section>
        <?php endif ?>
    <?php endif ?>
    <?php if (isset($pricingSandbox) || isset($pricingLive)): ?>
        <label>Member discount code (optional) <input class="ui-input" data-member-discount maxlength="32" autocomplete="off"
            <?php if ($pricingOffer !== null): ?>data-offer-plans="<?= webE(implode(',', array_keys($pricingOffer['eligible_plans']))) ?>"<?php endif ?>
            value="<?= webE($pricingOffer['code'] ?? '') ?>"></label>
    <?php endif ?>
    <?php if ($sandboxPricing): ?><p><strong>Test mode.</strong> Prices shown are for Paddle Sandbox.</p><?php endif ?>
    <?php if ($countryOptions && (!$upgrade || $upgradeChoices)): ?>
        <form method="get" action="/pricing/" class="pricing-country">
            <?php if (isset($pricingOfferNotice)): ?><input type="hidden" name="offer" value="<?= (int) $pricingOfferNotice ?>"><?php endif ?>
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
        <script type="module" src="/assets/sandbox-upgrade.js?v=0.21.345-navbar"></script>
    <?php endif ?>
    <div class="pricing-plans<?= $upgrade ? ' pricing-plans--upgrade' : '' ?><?= count($visiblePlans) > 3 ? ' pricing-plans--examples' : '' ?>">
        <?php foreach ($visiblePlans as $plan => $label):
            $displayOnly = isset($displayPlans[$plan]);
            $copy = commerceProductCopy($displayPlans[$plan] ?? $published[$plan] ?? currentProducts()[$plan] ?? null);
            $isCurrent = (string) $plan === $currentPlan;
            $state = $pricingPlanState((string) $plan);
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
                    <?php if (!$upgrade && isset($detailPaths[$plan])): ?>
                        <a class="pricing-plan-details-link" href="/pricing/<?= webE($detailPaths[$plan]) ?>/<?= $pricingCountry === '' ? '' : '?country=' . webE($pricingCountry) ?>">Explore <?= webE($label) ?></a>
                    <?php endif ?>
                    <?php require __DIR__ . '/pricing-plan-actions.php'; ?>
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
                    <?php foreach ($plans as $plan): ?><td><?= webE($quotas[$plan]) ?></td><?php endforeach ?>
                </tr>
                <?php foreach ($storageOptions as $offer): ?>
                    <tr>
                        <th scope="row">Extra Storage · <?= (int) $offer['gb'] ?> GB <small><?= webE($offer['price']) ?></small></th>
                        <?php foreach ($plans as $plan): ?>
                            <td><?php if (in_array((string) $plan, $offer['eligible'], true)): ?>Paid add-on
                            <?php else: ?><span aria-hidden="true">—</span><span class="sr">Unavailable</span><?php endif ?></td>
                        <?php endforeach ?>
                    </tr>
                <?php endforeach ?>
            </tbody>
        </table>
    </details>
    <?php endif ?>
</div>
