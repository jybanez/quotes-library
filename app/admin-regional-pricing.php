<?php
declare(strict_types=1);

function adminRegionalPricingState(string $code, ?array $settings, array $fixtureCodes): array
{
    $latest = query('SELECT v.*,p.kind,p.sub_kind,p.status AS product_status FROM commerce_products p
        JOIN commerce_product_versions v ON v.product_id=p.id WHERE p.id=CAST(CAST(? AS CHAR) AS UNSIGNED) ORDER BY v.id DESC LIMIT 1', [$code])->fetch();
    if (!$latest || !in_array($latest['kind'], ['subscription','addon'], true)
        || ($settings === null && in_array($code, $fixtureCodes, true))) {
        throw new InputError('Product not found.', 404);
    }
    sandboxCatalog(refresh: true);
    $offer = (sandboxPublishedBillingOffers() + sandboxDisplayPlanOffers() + sandboxPublishedFixtureOffers())[$code] ?? null;
    $source = $offer ? adminProductEditorVersionRecord($code, (int) $offer['source_version']) : null;
    $pricing = $offer ? [
        'unit_price' => ['currency_code' => $offer['currency'], 'amount' => (string) $offer['amount_minor']],
        'billing_cycle' => $offer['billing_interval'] === null ? null
            : ['interval' => $offer['billing_interval'], 'frequency' => (int) $offer['billing_frequency']],
        'unit_price_overrides' => adminPublishedPriceOverrides((int) $offer['offer_id']),
    ] : null;
    $reason = match (true) {
        $latest['sub_kind'] === 'license' => 'This License is available for history only.',
        commerceUsesDefaultPlan($code) => 'Free must use the zero USD price.',
        $settings === null => 'Country prices are editable on the configured Paddle Sandbox site.',
        !$offer || !$source => 'Publish a supported paid offer before editing country prices.',
        $offer['display_plan'] !== null || $offer['kind'] === 'instruction' => 'Display-only offers do not support country prices.',
        !adminSandboxSupported($code, $latest['kind'], $source['storage_gb'] === null ? null : (int) $source['storage_gb'], $pricing)
            => 'Country prices require a supported paid monthly subscription or storage add-on.',
        default => null,
    };
    $sync = query('SELECT status,error_message FROM commerce_sandbox_sync WHERE version_id=? AND status<>\'published\'',
        [(int) $latest['id']])->fetch() ?: null;
    $version = (int) $latest['id'];
    $format = static fn(?array $price): ?array => $price === null ? null : [
        'default_price' => $price['unit_price'], 'billing_cycle' => $price['billing_cycle'], 'overrides' => $price['unit_price_overrides'],
    ];
    $draft = adminProductHasDraft($latest, $offer, $sync) ? productDraftPricing($latest) : null;
    $model = ['version' => $version, 'published' => $format($pricing), 'draft' => $format($draft),
        'sync' => $sync, 'editable' => $reason === null, 'reason' => $reason];
    return [$model, $latest, $offer, $source, $pricing];
}

function adminRegionalPricingRequest(array $actor, string $code, string $method, ?array $settings, array $fixtureCodes): never
{
    if (!in_array($method, ['GET','POST'], true)) {
        header('Allow: GET, POST');
        throw new InputError('Method not allowed.', 405);
    }
    header('Cache-Control: no-store');
    if ($method === 'POST') adminVerifyForm();
    [$model, $latest, $offer, $source, $pricing] = adminRegionalPricingState($code, $settings, $fixtureCodes);
    if ($method === 'GET') reply($model);
    if (!$model['editable']) throw new InputError($model['reason']);
    $version = filter_var($_POST['version'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($version === false) throw new InputError('Reopen the Pricing editor before saving.', 409);
    $parsed = adminDraftPricing([
        'charge_type' => 'recurring', 'billing_interval' => $pricing['billing_cycle']['interval'],
        'billing_frequency' => $pricing['billing_cycle']['frequency'],
        'usd_price' => draftPriceLabel($pricing['unit_price']['amount']), 'overrides' => $_POST['overrides'] ?? [],
    ]);
    if (array_filter($parsed['unit_price_overrides'], static fn(array $row): bool => $row['unit_price']['amount'] === '0')) {
        throw new InputError('Enter a positive amount for each country price.');
    }
    if ($version === $model['version'] && adminCountryPriceMap($parsed['unit_price_overrides']) === adminCountryPriceMap($pricing['unit_price_overrides'])) {
        reply($model);
    }
    $terms = $latest['kind'] === 'subscription'
        ? ['capabilities' => commercePlanCapabilities($offer), 'upgrade_product_id' => $offer['upgrade_product_id']] : null;
    $copy = commerceProductCopy($offer);
    $copyGuard = static function () use ($code, $offer, $copy): void {
        if (commerceProductCopy(adminProductEditorVersionRecord($code, (int) $offer['presentation_version'])) !== $copy) {
            throw new InputError('Product copy changed. Retry saving country prices.', 409);
        }
    };
    adminSaveCatalogProduct($actor, $code, $latest['kind'], $version, $offer['label'],
        $source['storage_gb'] === null ? null : (int) $source['storage_gb'], $parsed, $settings, terms: $terms,
        status: $latest['product_status'], previousStatus: $latest['product_status'], copy: $copy, automatic: true, copyGuard: $copyGuard);
    reply(adminRegionalPricingState($code, $settings, $fixtureCodes)[0]);
}
