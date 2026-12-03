<?php
declare(strict_types=1);

$offer = $published[$productId] ?? null;
$productInfo = $offer ?? $listing ?? $selected;
$copy = commerceProductCopy($productInfo);
$isPlan = $selected['kind'] === 'subscription';
$isHistoricalLicense = !$isPlan && $selected['sub_kind'] === 'license';
$detailsUrl = $path . '&product=' . $productId;
$formatAmount = static fn(string $currency, mixed $minor): string => $currency . ' ' . draftPriceLabel((string) $minor, $currency);
$capabilityLabels = ADMIN_PLAN_CAPABILITY_LABELS;
$termsFor = static fn(int $version): ?array => query('SELECT capabilities FROM commerce_plan_terms WHERE source_version=?',
    [$version])->fetch() ?: null;
$showInfo = static function (mixed $storage, ?array $terms, bool $showCapabilities = false) use ($capabilityLabels): void {
    if ($storage === null && (!$showCapabilities || $terms === null)) {
        return;
    } ?>
    <dl class="admin-settings-list admin-product-facts">
        <?php if ($storage !== null): ?>
            <dt>Storage</dt><dd><?= (int) $storage ?> GB</dd>
        <?php endif ?>
        <?php if ($terms !== null): ?>
            <?php if ($showCapabilities): ?>
                <dt>Plan capabilities</dt><dd><?= e(implode(', ', array_map(
                    static fn(string $capability): string => $capabilityLabels[$capability] ?? $capability,
                    array_intersect(commercePlanCapabilities($terms), array_keys($capabilityLabels)))) ?: 'None') ?></dd>
            <?php endif ?>
        <?php endif ?>
    </dl>
<?php };
$showCopy = static function (array $copy, array $labels): void {
    $fields = array_filter($labels, static fn(string $key): bool => $copy[$key] !== '', ARRAY_FILTER_USE_KEY);
    if ($fields === []) { ?>
        <p>No product copy has been added.</p>
    <?php return; }
    foreach ($fields as $key => $label): ?>
        <h3><?= e($label) ?></h3>
        <p><?= nl2br(e($copy[$key])) ?></p>
    <?php endforeach;
};
$showOverrides = static function (array $overrides): void {
    if (!$overrides) { ?>
        <p>No country-specific price overrides.</p>
        <?php return;
    } ?>
    <div class="report-scroll">
        <table class="admin-table">
            <thead><tr><th scope="col">Country or country group</th><th scope="col">Currency</th><th scope="col">Amount</th></tr></thead>
            <tbody>
            <?php foreach ($overrides as $override):
                $unit = $override['unit_price'];
                $countryNames = array_map(static fn(string $country): string =>
                    Locale::getDisplayRegion('en_' . $country, 'en') . ' (' . $country . ')', $override['country_codes']);
            ?>
                <tr><td><?= e(implode(', ', $countryNames)) ?></td><td><?= e($unit['currency_code']) ?></td>
                    <td><?= e(draftPriceLabel($unit['amount'], $unit['currency_code'])) ?></td></tr>
            <?php endforeach ?>
            </tbody>
        </table>
    </div>
<?php };
$sourceVersion = (int) ($listing['source_version'] ?? 0);
$publishedOverrides = $offer === null ? [] : adminPublishedPriceOverrides((int) $offer['offer_id']);
$publishedMinor = $offer['amount_minor'] ?? $listing['monthly_usd_cents'] ?? null;
$publishedCycle = $offer !== null
    ? ($offer['billing_interval'] === null ? null : ['interval' => $offer['billing_interval'], 'frequency' => (int) $offer['billing_frequency']])
    : ['interval' => 'month', 'frequency' => 1];
$terms = $isPlan ? ($offer ?? $termsFor($sourceVersion ?: (int) $selected['id'])) : null;
?>
<header class="admin-product-title">
    <a href="<?= e($path) ?>">‹ Products</a>
    <section class="intro">
        <div class="admin-product-heading">
            <h1><?= e($productInfo['label']) ?></h1>
            <?php if ($copy['caption'] !== ''): ?><p><?= e($copy['caption']) ?></p><?php endif ?>
        </div>
        <?php if (!$isHistoricalLicense): ?>
            <div class="admin-product-actions">
                <a class="ui-button" data-admin-open href="<?= e($detailsUrl . '&edit=1') ?>">Edit product</a>
                <?php if ($hasDraft && $listing !== null): ?>
                    <a class="ui-button" data-admin-open href="<?= e($detailsUrl . '&edit=1&draft=1') ?>">Review draft</a>
                <?php endif ?>
            </div>
        <?php endif ?>
    </section>
</header>

<div class="admin-product-splitter" data-admin-product-splitter></div>
<template data-admin-product-summary>
<section class="admin-product-summary" tabindex="0" aria-label="Product overview">
<section class="panel" aria-labelledby="product-information">
    <h2 id="product-information">Product information</h2>
    <dl class="admin-settings-list admin-product-facts">
        <dt>Product ID</dt><dd><?= e($productId) ?></dd>
        <dt>Product type</dt><dd><?= e($kinds[$selected['kind']]) ?></dd>
        <dt>Status</dt><dd><?= e($statuses[$selected['product_status']]) ?></dd>
    </dl>
    <?php $showInfo($isPlan ? null : ($productInfo['capacity_gb'] ?? $productInfo['storage_gb'] ?? null), $terms); ?>
    <?php if ($isPlan):
        $activeCapabilities = commercePlanCapabilities($terms);
        $capabilityReason = adminPlanCapabilityReason($isDefaultFree, $sandboxEnabled, $offer, $hasDraft);
    ?>
        <section class="admin-plan-capabilities" aria-labelledby="plan-capabilities-title"
            data-admin-plan-capabilities="<?= e($detailsUrl . '&capabilities=1') ?>"
            data-plan-version="<?= (int) $selected['id'] ?>" <?= $capabilityReason !== null ? 'data-readonly' : '' ?>>
            <h3 id="plan-capabilities-title">Plan capabilities</h3>
            <?php if ($capabilityReason !== null): ?><p><?= e($capabilityReason) ?></p><?php endif ?>
            <ul>
                <?php foreach ($capabilityLabels as $key => $label):
                    $enabled = in_array($key, $activeCapabilities, true);
                ?>
                    <li class="admin-plan-capability-card" data-capability="<?= e($key) ?>"
                        data-label="<?= e($label) ?>" data-enabled="<?= $enabled ? 'true' : 'false' ?>">
                        <span><?= e($label) ?></span>
                        <span data-capability-control><span><?= $enabled ? 'On' : 'Off' ?></span></span>
                    </li>
                <?php endforeach ?>
            </ul>
            <?php if ($capabilityReason === null): ?>
                <p class="form-error" data-capabilities-error role="alert"></p>
                <button class="ui-button" type="button" data-retry-capabilities hidden>Retry</button>
                <p data-capabilities-status role="status"></p>
            <?php endif ?>
        </section>
    <?php endif ?>
</section>
<?php if ($hasDraft): ?>
<section class="panel" aria-labelledby="product-draft">
    <h2 id="product-draft">Latest draft</h2>
    <?php if (($job = $sync[$selected['id']] ?? null) !== null): ?>
        <p><?= e($job['status'] === 'pending' ? 'Sandbox sync pending.' : 'Sandbox sync needs attention.') ?>
            <?php if ($job['error_message']): ?><?= e($job['error_message']) ?><?php endif ?></p>
    <?php endif ?>
    <dl class="admin-settings-list admin-product-facts">
        <dt>Product name</dt><dd><?= e($selected['label']) ?></dd>
        <dt>Default price</dt><dd><?= $draftPricing['unit_price']['amount'] === null ? '—' : e($formatAmount('USD', $draftPricing['unit_price']['amount'])) ?></dd>
        <dt>Billing cadence</dt><dd><?= e(draftBillingCycleLabel($draftPricing['billing_cycle'])) ?></dd>
    </dl>
    <?php if ($productInfo !== $selected): ?>
        <?php $showInfo($isPlan ? null : $selected['storage_gb'], $isPlan ? $termsFor((int) $selected['id']) : null, true); ?>
    <?php endif ?>
</section>
<?php endif ?>
</section>
</template>

<template data-admin-product-tab="details" data-label="Details">
<div class="admin-product-tab-copy" <?php if (!$isHistoricalLicense): ?>data-admin-product-copy="<?= e($detailsUrl . '&copy=1') ?>"<?php endif ?>>
    <?php $copyVersion = (int) ($productInfo['presentation_version'] ?? $productInfo['source_version'] ?? $productInfo['id']);
    foreach (['summary' => 'Summary', 'details' => 'Details'] as $field => $label):
        $empty = 'No ' . ($field === 'summary' ? 'summary' : 'details') . ' added yet.';
    ?>
        <section class="admin-product-copy-field" aria-labelledby="product-copy-<?= e($field) ?>"
            data-copy-field="<?= e($field) ?>" data-copy-label="<?= e($label) ?>" data-copy-empty="<?= e($empty) ?>"
            data-copy-limit="<?= ADMIN_PRODUCT_COPY_LIMITS[$field] ?>"
            data-copy-revision="<?= e(adminCopyRevision($copyVersion, [$field => $copy[$field]])) ?>">
            <h2 id="product-copy-<?= e($field) ?>"><?= e($label) ?></h2>
            <p data-copy-display <?= $copy[$field] === '' ? 'data-empty' : '' ?>
                class="admin-product-copy-value"><?= e($copy[$field] === '' ? $empty : $copy[$field]) ?></p>
            <div data-copy-editor></div>
        </section>
    <?php endforeach; ?>
    <?php if ($hasDraft && $productInfo !== $selected && ($draftCopy = commerceProductCopy($selected)) !== $copy): ?>
        <section class="admin-product-copy-field" aria-labelledby="product-draft-copy">
            <h2 id="product-draft-copy">Latest draft copy</h2>
            <?php $showCopy($draftCopy, ['caption' => 'Caption', 'summary' => 'Summary', 'details' => 'Details']); ?>
        </section>
    <?php endif ?>
</div>
</template>

<?php if ($isPlan): ?>
<template data-admin-product-tab="features" data-label="Features">
    <section data-admin-product-features="<?= e($detailsUrl . '&features=1') ?>">
        <div class="admin-product-feature-header">
            <h2>Included storage</h2>
            <button class="ui-button" type="button" data-edit-features hidden>Edit features</button>
        </div>
        <p data-feature-storage hidden></p>
        <p data-feature-status role="status">Loading plan features…</p>
        <button class="ui-button" type="button" data-retry-features hidden>Retry</button>
        <div data-feature-assignments hidden>
            <h2>Assigned features</h2>
            <p data-feature-empty>No features are assigned to this plan.</p>
            <ul class="admin-product-relations" data-feature-items hidden></ul>
        </div>
    </section>
</template>

<template data-admin-product-tab="addons" data-label="Add-ons">
    <section data-admin-plan-addons="<?= e($detailsUrl . '&addons=1') ?>">
        <div class="admin-product-feature-header">
            <h2>Eligible add-ons</h2>
            <button class="ui-button" type="button" data-edit-plan-addons hidden>Edit add-ons</button>
        </div>
        <p data-plan-addon-status role="status">Loading add-ons…</p>
        <button class="ui-button" type="button" data-retry-plan-addons hidden>Retry</button>
        <p data-empty-plan-addons hidden>No add-ons are eligible for this plan.</p>
        <ul class="admin-product-relations" data-plan-addon-items hidden></ul>
    </section>
</template>
<?php else: ?>
<template data-admin-product-tab="subscription-plans" data-label="Subscription Plans">
    <section aria-labelledby="product-assigned-plans"
        <?php if (!$isHistoricalLicense): ?>data-admin-addon-plans="<?= e($detailsUrl . '&subscription_plans=1') ?>"<?php endif ?>>
        <div class="admin-product-feature-header">
            <h2 id="product-assigned-plans">Assigned subscription plans</h2>
            <?php if (!$isHistoricalLicense): ?>
                <button class="ui-button" type="button" data-edit-addon-plans <?= $selected['product_status'] === 'retired' ? 'hidden' : '' ?>>
                    Edit Subscription Plans
                </button>
            <?php endif ?>
        </div>
        <p data-addon-plans-status role="status" tabindex="-1"></p>
        <?php $assignedPlans = adminAddonAssignedPlans($productId, $sandboxEnabled, $products); ?>
        <p data-addon-plans-empty <?= $assignedPlans ? 'hidden' : '' ?>>No subscription plans are assigned to this add-on.</p>
        <ul class="admin-product-relations" data-addon-plans-items <?= !$assignedPlans ? 'hidden' : '' ?>>
            <?php foreach ($assignedPlans as $planLabel): ?>
                <li><strong><?= e($planLabel) ?></strong></li>
            <?php endforeach ?>
        </ul>
    </section>
</template>
<?php endif ?>

<template data-admin-product-tab="pricing" data-label="Pricing">
    <section class="admin-product-pricing-section" aria-labelledby="product-published-offer">
        <h2 id="product-published-offer">Published offer</h2>
        <?php if ($publishedMinor === null): ?>
            <p>No offer is published for this product.</p>
        <?php else: ?>
            <dl class="admin-settings-list admin-product-facts">
                <dt>Default price</dt><dd><?= e($formatAmount($offer['currency'] ?? 'USD', $publishedMinor)) ?></dd>
                <dt>Billing cadence</dt><dd><?= e(draftBillingCycleLabel($publishedCycle)) ?></dd>
                <?php if ($offer !== null): ?>
                    <dt>Environment</dt><dd><?= $offer['provider_price'] === null && $offer['kind'] === 'plan' ? 'Local catalog' : 'Paddle Sandbox' ?><?= $offer['display_plan'] !== null || $offer['kind'] === 'instruction' ? ' · Display only' : '' ?></dd>
                <?php endif ?>
            </dl>
        <?php endif ?>
    </section>
    <section class="admin-product-pricing-section" aria-labelledby="product-published-prices"
        <?php if (!$isHistoricalLicense): ?>data-admin-country-pricing="<?= e($detailsUrl . '&pricing=1') ?>"<?php endif ?>>
        <div class="admin-product-feature-header">
            <h2 id="product-published-prices">Published country prices</h2>
            <?php if (!$isHistoricalLicense): ?>
                <button class="ui-button" type="button" data-edit-country-prices="published">Edit country prices</button>
            <?php endif ?>
        </div>
        <p class="form-error" role="alert" data-country-price-error hidden></p>
        <?php $showOverrides($publishedOverrides); ?>
        <template data-country-price-form>
            <form class="office-form admin-country-price-editor">
                <?php require __DIR__ . '/admin-price-overrides-fields.php'; ?>
            </form>
        </template>
    </section>
    <?php if ($hasDraft): ?>
        <section class="admin-product-pricing-section" aria-labelledby="product-draft-prices">
            <div class="admin-product-feature-header">
                <h2 id="product-draft-prices">Draft country prices</h2>
                <?php if (!$isHistoricalLicense): ?>
                    <button class="ui-button" type="button" data-edit-country-prices="draft">Review draft prices</button>
                <?php endif ?>
            </div>
            <p class="form-error" role="alert" data-country-price-error hidden></p>
            <?php if (($draftJob = $sync[$selected['id']] ?? null) !== null): ?>
                <p><?= $draftJob['status'] === 'pending' ? 'Sandbox sync pending.' : 'Sandbox sync needs attention.' ?>
                    <?= e($draftJob['error_message'] ?? '') ?></p>
            <?php endif ?>
            <?php $showOverrides($draftPricing['unit_price_overrides']); ?>
        </section>
    <?php endif ?>
</template>

<template data-admin-product-tab="history" data-label="Version History">
    <div class="report-scroll">
        <table class="admin-table">
            <thead><tr><th scope="col">Version</th><th scope="col">Product name</th><th scope="col">Saved</th><th scope="col">Publication</th></tr></thead>
            <tbody>
            <?php foreach ($history as $version):
                $id = (int) $version['id'];
                $job = $sync[$id] ?? null;
                $publication = match (true) {
                    $id === (int) ($listing['presentation_version'] ?? $sourceVersion), $id === $sourceVersion => 'Published',
                    ($job['status'] ?? null) === 'pending' => 'Sandbox sync pending',
                    ($job['status'] ?? null) === 'failed' => 'Sandbox sync needs attention',
                    $version['state'] === 'current', ($job['status'] ?? null) === 'published' => 'Previously published',
                    default => 'Saved version',
                };
            ?>
                <tr><th scope="row"><?= $id ?></th><td><?= e($version['label']) ?></td>
                    <td><?= e($version['created_at']) ?></td><td><?= e($publication) ?>
                        <?php if ($job['error_message'] ?? null): ?><p><?= e($job['error_message']) ?></p><?php endif ?>
                    </td></tr>
            <?php endforeach ?>
            </tbody>
        </table>
    </div>
</template>
