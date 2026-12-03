<?php
declare(strict_types=1);

const ADMIN_PLAN_CAPABILITY_LABELS = ['collections' => 'Collections', 'quote-images' => 'Custom quote images',
    'api-keys' => 'API access'];

function adminPlanCapabilitySaveResult(int $version, array $offer): array
{
    $copy = commerceProductCopy($offer);
    $presentation = (int) $offer['presentation_version'];
    $fields = [];
    foreach (array_keys(ADMIN_PRODUCT_COPY_LIMITS) as $field) {
        $fields[$field] = ['value' => $copy[$field], 'revision' => adminCopyRevision($presentation, [$field => $copy[$field]])];
    }
    return ['ok' => true, 'version' => $version, 'copy' => $fields];
}

function adminPlanCapabilityReason(bool $isDefaultFree, bool $sandboxEnabled, ?array $offer, bool $hasDraft): ?string
{
    return match (true) {
        $isDefaultFree => 'Free plan capabilities are read-only.',
        !$sandboxEnabled => 'Edit capabilities on the configured Paddle Sandbox site.',
        ($offer['provider_price'] ?? null) === null => 'Publish a paid plan before editing capabilities.',
        $hasDraft => 'Review the pending product draft before changing capabilities here.',
        default => null,
    };
}

function adminPlanCapabilitiesRequest(array $actor, string $code, string $method, ?array $settings, array $fixtureCodes): never
{
    if ($method !== 'POST') {
        header('Allow: POST');
        throw new InputError('Method not allowed.', 405);
    }
    adminVerifyForm();
    $version = filter_var($_POST['version'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $selected = json_decode(input($_POST, 'capabilities', 128, true), true);
    $known = array_keys(ADMIN_PLAN_CAPABILITY_LABELS);
    if ($version === false || !is_array($selected) || !array_is_list($selected)
        || array_filter($selected, static fn($key) => !in_array($key, $known, true))
        || count(array_unique($selected)) !== count($selected)) {
        throw new InputError('Choose valid capabilities and the current plan version.');
    }
    [$model, $latest, $offer, $source, $pricing] = adminRegionalPricingState($code, $settings, $fixtureCodes);
    if ($latest['kind'] !== 'subscription') {
        throw new InputError('Subscription plan not found.', 404);
    }
    $reason = adminPlanCapabilityReason(commerceUsesDefaultPlan($code), $settings !== null, $offer, false) ?? $model['reason'];
    if ($reason !== null) {
        throw new InputError($reason, 409);
    }
    $offerId = (int) $offer['offer_id'];
    $selected = array_values(array_intersect($known, $selected));
    $current = array_values(array_intersect($known, commercePlanCapabilities($offer)));
    $job = $version === $model['version'] ? null : query('SELECT previous_version,preserve_plan_addons_from,status
        FROM commerce_sandbox_sync WHERE version_id=?', [$model['version']])->fetch();
    $sameOperation = $job && (int) $job['previous_version'] === $version && $job['preserve_plan_addons_from'] !== null;
    if ($sameOperation && $job['status'] === 'published' && $model['draft'] === null
        && (int) $offer['source_version'] === $model['version'] && $selected === $current) {
        reply(adminPlanCapabilitySaveResult($model['version'], $offer));
    }
    $retry = $sameOperation && (int) $job['preserve_plan_addons_from'] === $offerId
        && $job['status'] !== 'published'
        && commercePlanCapabilities(adminEditablePlanTerms($code, $model['version'])) === $selected;
    if (!$retry && $version !== $model['version']) {
        reply(['error' => 'This plan changed. Reload Product Details before saving.', 'reload' => true], 409);
    }
    if (!$retry && $model['draft'] !== null) {
        reply(['error' => adminPlanCapabilityReason(commerceUsesDefaultPlan($code), true, $offer, true), 'reload' => true], 409);
    }
    if ($selected === $current) {
        reply(adminPlanCapabilitySaveResult($version, $offer));
    }
    $terms = ['capabilities' => $selected, 'upgrade_product_id' => $offer['upgrade_product_id']];
    $copy = commerceProductCopy($offer);
    // Keep a retry's original sync fingerprint. Publication carries forward the latest live copy separately.
    $stagedCopy = $retry ? commerceProductCopy(adminProductEditorVersionRecord($code, $model['version'])) : $copy;
    $guard = static function () use ($code, $offerId, $copy): void {
        sandboxCatalog(refresh: true);
        $currentOffer = sandboxPublishedBillingOffers()[$code] ?? null;
        if ((int) ($currentOffer['offer_id'] ?? 0) !== $offerId || commerceProductCopy($currentOffer) !== $copy) {
            throw new InputError('The plan or its copy changed during Save. Retry to check the latest state.', 409);
        }
    };
    adminSaveCatalogProduct($actor, $code, 'subscription', $version, $offer['label'],
        $source['storage_gb'] === null ? null : (int) $source['storage_gb'], $pricing, $settings,
        terms: $terms, copy: $stagedCopy, copyGuard: $guard, preservePlanAddonsFrom: $offerId);
    [$saved, , $published] = adminRegionalPricingState($code, $settings, $fixtureCodes);
    if ($saved['draft'] !== null || $selected !== array_values(array_intersect($known, commercePlanCapabilities($published)))) {
        reply(['error' => 'The published plan changed. Reload Product Details to see the latest state.', 'reload' => true], 409);
    }
    reply(adminPlanCapabilitySaveResult($saved['version'], $published));
}
