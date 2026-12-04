<?php
declare(strict_types=1);

require_once __DIR__ . '/admin-product-pricing.php';

function adminCreateCatalogDraft(array $actor, string $token, string $kind, string $label, ?int $gb, array $pricing): array
{
    if (preg_match('/\A[0-9a-f]{32}\z/D', $token) !== 1) {
        throw new InputError('Reopen New Product to get a fresh create token.', 422);
    }
    $cents = $pricing['billing_cycle'] === ['interval' => 'month', 'frequency' => 1]
        ? (int) $pricing['unit_price']['amount'] : null;
    return transaction(static function () use ($actor, $token, $kind, $label, $cents, $gb, $pricing): array {
        $change = query('CALL quotes_admin_create_product(?, ?, ?, ?, ?, ?, ?, ?)', [
            (int) $actor['id'], (int) $actor['access_version'], $token, $kind, $label, $cents, $gb, jsonValue($pricing),
        ]);
        $saved = $change->fetch();
        $change->closeCursor();
        if (($saved['result'] ?? null) !== 'saved') {
            throw match ($saved['result'] ?? null) {
                'stale' => new InputError('This create token was already used for a different product. Reopen New Product.', 409),
                'invalid' => new InputError('Reopen New Product to get a fresh create token.', 422),
                default => new InputError('Administrator access is required.', 403),
            };
        }
        $productId = $saved['product_id'];
        $version = query('SELECT MIN(id) FROM commerce_product_versions WHERE product_id=CAST(CAST(? AS CHAR) AS UNSIGNED)',
            [$productId])->fetchColumn();
        return [$productId, (int) $version];
    });
}
function adminSaveProductDraft(array $actor, string $code, string $kind, int $expected, string $label,
    ?int $gb, array $pricing): void
{
    $cents = $pricing['billing_cycle'] === ['interval' => 'month', 'frequency' => 1]
        ? (int) $pricing['unit_price']['amount'] : null;
    $change = query('CALL quotes_admin_save_product_pricing(?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [(int) $actor['id'], (int) $actor['access_version'], $code, $kind, $expected, $label, $cents, $gb, jsonValue($pricing)]);
    $result = $change->fetchColumn();
    $change->closeCursor();
    if ($result !== 'saved') {
        throw new InputError($result === 'stale' ? 'This product changed. Reopen the latest version.'
            : 'Administrator access is required.', $result === 'stale' ? 409 : 403);
    }
}

function adminSandboxSupported(string $code, string $kind, ?int $gb, array $pricing): bool
{
    if (in_array($code, sandboxCatalogFixtureIds(), true)) {
        return false;
    }
    return ($kind === 'addon' ? $gb > 0 : $kind === 'subscription' && !commerceUsesDefaultPlan($code))
        && $pricing['billing_cycle'] === ['interval' => 'month', 'frequency' => 1]
        && $pricing['unit_price']['currency_code'] === 'USD' && (int) $pricing['unit_price']['amount'] > 0
        && !array_filter($pricing['unit_price_overrides'], static fn(array $row): bool => (int) $row['unit_price']['amount'] === 0);
}

function adminAddonHasOfferHistory(string $code): bool
{
    return (bool) query("SELECT 1 FROM commerce_offers o JOIN commerce_variants v ON v.id=o.variant_id
        WHERE v.product_id=CAST(CAST(? AS CHAR) AS UNSIGNED) AND o.channel='billing' LIMIT 1", [$code])->fetchColumn();
}

function adminSaveProductStatus(array $actor, string $code, int $version, string $previous, string $status): void
{
    $statement = query('CALL quotes_admin_save_product_status(?,?,?,?,?,?)',
        [(int) $actor['id'], (int) $actor['access_version'], $code, $version, $previous, $status]);
    $result = $statement->fetchColumn();
    $statement->closeCursor();
    if ($result === 'retired_license') {
        throw new InputError('Retired License add-ons cannot be reactivated.', 409);
    }
    if ($result !== 'saved') {
        throw new InputError($result === 'forbidden' ? 'Administrator access is required.'
            : 'The product changed. Reopen the editor before saving status.', $result === 'forbidden' ? 403 : 409);
    }
}

function adminEditablePlanTerms(string $code, int $version): ?array
{
    $terms = query('SELECT capabilities, CAST(upgrade_product_id AS CHAR) AS upgrade_product_id FROM commerce_plan_terms WHERE source_version=?', [$version])->fetch();
    return $terms ?: sandboxPlanOffer($code);
}

function adminCatalogCopyWrite(string $operation, array $arguments): void
{
    $sql = match ($operation) {
        'save' => 'CALL quotes_admin_save_product_copy(?,?,?,?,?,?)',
        'publish' => 'CALL quotes_admin_publish_product_copy(?,?,?,?)',
    };
    $write = query($sql, $arguments);
    $result = $write->fetchColumn();
    $write->closeCursor();
    if ($result !== 'saved') {
        throw new InputError($result === 'forbidden' ? 'Administrator access is required.'
            : 'Product copy changed. Reopen the editor before publishing.', $result === 'forbidden' ? 403 : 409);
    }
}

function adminCatalogTermsMatch(?array $terms, ?array $saved): bool
{
    return $terms === null || ($terms['capabilities'] === commercePlanCapabilities($saved)
        && $terms['upgrade_product_id'] === ($saved['upgrade_product_id'] ?? null));
}

function adminCatalogCommercialMatch(array $version, string $label, ?int $gb, array $pricing, ?array $offer = null): bool
{
    return $label === $version['label'] && $pricing == adminProductEditorPricing($version, $offer)
        && $gb === ($version['storage_gb'] === null ? null : (int) $version['storage_gb']);
}

function adminPublishLocalCatalogVersion(array $actor, string $code, int $version): void
{
    $admin = [(int) $actor['id'], (int) $actor['access_version']];
    $statement = commerceUsesDefaultPlan($code)
        ? query('CALL quotes_admin_publish_free_plan(?,?,?)', [...$admin, $version])
        : query('CALL quotes_admin_sandbox_display_plan(?,?,?,?,?)', [...$admin, $code, $version, 'publish']);
    $result = $statement->fetchColumn();
    $statement->closeCursor();
    if ($result !== 'published') {
        throw new InputError(match ($result) {
            'forbidden' => 'Administrator access is required.',
            'invalid' => 'Review the price and storage requirements for this display-only plan.',
            default => 'This product changed. Reopen the latest version before saving.',
        }, match ($result) { 'forbidden' => 403, 'invalid' => 422, default => 409 });
    }
}

function adminWithCatalogLock(callable $operation): mixed
{
    if ((int) query("SELECT GET_LOCK('quotes_sandbox_catalog_save', 0)")->fetchColumn() !== 1) {
        throw new InputError('Another catalog save is running. Try again in a moment.', 409);
    }
    try {
        return $operation();
    } finally {
        query("SELECT RELEASE_LOCK('quotes_sandbox_catalog_save')");
    }
}

function adminSaveCatalogProduct(array $actor, string $code, string $kind, int $expected, string $label,
    ?int $gb, array $pricing, ?array $settings, ?callable $request = null, ?array $terms = null,
    ?string $status = null, ?string $previousStatus = null, bool $publish = true, ?array $copy = null,
    bool $automatic = false, ?callable $copyGuard = null, ?int $preservePlanAddonsFrom = null, ?string $addonSubtype = null): string
{
    return adminWithCatalogLock(static function () use ($actor, $code, $kind, $expected, $label, $gb, $pricing, $settings,
        $request, $terms, $status, $previousStatus, $publish, $copy, $automatic, $copyGuard, $preservePlanAddonsFrom, $addonSubtype): string {
        if ($copyGuard !== null) {
            $copyGuard();
        }
        $product = query('SELECT v.*, p.status AS product_status, p.kind, p.sub_kind, c.caption, c.summary, c.details
            FROM commerce_product_versions v JOIN commerce_products p ON p.id=v.product_id
            LEFT JOIN commerce_product_copy c ON c.version_id=v.id
            WHERE v.product_id=CAST(CAST(? AS CHAR) AS UNSIGNED) ORDER BY v.id DESC LIMIT 1', [$code])->fetch();
        $latest = (int) ($product['id'] ?? 0);
        if ($addonSubtype === 'license' || ($product['sub_kind'] ?? null) === 'license') {
            throw new InputError('License add-ons are available for history only.', 409);
        }
        $subtypeChanged = $addonSubtype !== null && $addonSubtype !== ($product['sub_kind'] ?? null);
        if ($subtypeChanged && $product && adminAddonHasOfferHistory($code)) {
            throw new InputError('Add-ons with billing history keep their original type.', 409);
        }
        $cadence = null;
        if ($kind === 'addon') {
            $subtype = $addonSubtype ?? $product['sub_kind'] ?? null;
            if ($subtype === 'storage') {
                sandboxCatalog(refresh: true);
                $cadence = adminAddonCadenceModel($code, $subtype, $pricing['billing_cycle']);
                $pricing['billing_cycle'] = $cadence['cycle'] ?? $pricing['billing_cycle'] ?? ADDON_DEFAULT_BILLING_CYCLE;
            }
        }
        $supported = $publish && $settings !== null && adminSandboxSupported($code, $kind, $gb, $pricing)
            && ($kind !== 'subscription' || $terms !== null || isset(sandboxPlanOffers(sellableOnly: false)[$code]));
        $actualStatus = $product['product_status'] ?? 'inactive';
        if ($status !== null && $actualStatus !== $previousStatus && $actualStatus !== $status) {
            throw new InputError('The product status changed. Reopen the editor before saving.', 409);
        }
        $previousStatus = $actualStatus;
        $published = $status !== null || $copy !== null
            ? (sandboxPublishedBillingOffers() + sandboxPublishedFixtureOffers() + sandboxDisplayPlanOffers())[$code] ?? null
            : null;
        $sameDraft = $product && $expected === $latest && $kind === $product['kind'] && !$subtypeChanged
            && adminCatalogCommercialMatch($product, $label, $gb, $pricing)
            && ($copy === null || $copy === commerceProductCopy($product))
            && adminCatalogTermsMatch($terms, $terms === null ? null : adminEditablePlanTerms($code, $latest));
        $commercialMatch = false;
        if ($publish && $copy !== null && ($settings !== null || $automatic) && $published !== null && $kind === $product['kind']) {
            $source = query('SELECT * FROM commerce_product_versions WHERE id=?', [$published['source_version']])->fetch();
            $commercialMatch = $source && adminCatalogCommercialMatch($source, $label, $gb, $pricing,
                $automatic ? $published : null)
                && adminCatalogTermsMatch($terms, $published);
        }
        $local = $automatic && (commerceUsesDefaultPlan($code) || ($published['display_plan'] ?? null) !== null);
        $copyOnly = $commercialMatch && !($automatic && commerceUsesDefaultPlan($code));
        $alreadyPublished = $copy === null
            ? (int) ($published['source_version'] ?? 0) === $latest
            : $commercialMatch && $copy === commerceProductCopy($published);
        if ($status !== null && !$subtypeChanged && (($sameDraft && (!$publish || $alreadyPublished))
            || ($automatic && $expected === $latest && $alreadyPublished))) {
            transaction(static fn() => adminSaveProductStatus($actor, $code, $latest, $previousStatus, $status));
            sandboxCatalog(refresh: true);
            if ($automatic && commerceUsesDefaultPlan($code)) currentProducts(refresh: true);
            return 'Product status saved.';
        }
        if ($publish && $cadence !== null) {
            adminRequireCompatibleAddonCadence($cadence);
        }
        if ($automatic && $local && !$copyOnly) {
            $monthly = $pricing['billing_cycle'] === ['interval' => 'month', 'frequency' => 1];
            $amount = (int) $pricing['unit_price']['amount'];
            if (commerceUsesDefaultPlan($code) && ($kind !== 'subscription' || $amount !== 0 || $pricing['unit_price_overrides']
                || (!$monthly && $pricing['billing_cycle'] !== null))) {
                throw new InputError('Free requires a zero USD price with no regional overrides.');
            }
            if (!commerceUsesDefaultPlan($code) && (!$monthly || $amount <= 0 || $gb !== 0 || $pricing['unit_price_overrides'])) {
                throw new InputError('A display-only plan requires a positive monthly USD price, zero storage and no regional overrides.');
            }
        }
        if ($automatic && !$local && !$copyOnly && !$supported) {
            if ($settings === null) {
                throw new InputError('The payment provider is unavailable here. Open the configured Sandbox site and retry.', 503);
            }
            throw new InputError('Use positive monthly pricing. Recurring add-ons require a storage allowance, and any country price must be positive.');
        }
        if (!$automatic && $publish && $copy !== null && !$copyOnly && !$supported) {
            throw new InputError('This configuration cannot be published to Paddle Sandbox. Save it as a draft.');
        }
        $supported = $supported && !$local;
        $job = query('SELECT * FROM commerce_sandbox_sync WHERE product_id=CAST(CAST(? AS CHAR) AS UNSIGNED) ORDER BY version_id DESC LIMIT 1', [$code])->fetch();
        $fingerprint = [$code, $kind, $label, $gb, $pricing];
        if ($terms !== null) {
            $fingerprint[] = $terms;
        }
        if ($copy !== null && implode('', $copy) !== '') {
            $fingerprint[] = $copy;
        }
        $hash = hash('sha256', jsonValue($fingerprint));
        $matches = !$subtypeChanged && $job && $latest === (int) $job['version_id'] && $job['content_hash'] === $hash
            && in_array($expected, [$latest, (int) $job['previous_version']], true);
        if ($supported && $matches && (!$copyOnly || $job['status'] === 'published')) {
            if ($automatic && $job['status'] === 'published' && $expected !== $latest && $actualStatus !== $status) {
                throw new InputError('The product status changed. Reopen the editor before saving.', 409);
            }
            if ($status !== null && (!$automatic || $job['status'] === 'published')) {
                transaction(static fn() => adminSaveProductStatus($actor, $code, $latest, $previousStatus, $status));
            }
            if ($job['status'] === 'published') {
                return 'Sandbox offer already published.';
            }
        } else {
            if ($expected !== $latest) {
                throw new InputError('This product changed. Reopen the latest version before saving.', 409);
            }
            if ($job && $latest === (int) $job['version_id'] && $job['status'] !== 'published'
                && (($job['product_attempted'] && $job['provider_product'] === null)
                    || ($job['price_attempted'] && $job['provider_price'] === null))) {
                throw new InputError('Retry the existing Sandbox sync before editing. Its Paddle create outcome is unresolved.', 409);
            }
            $job = transaction(static function () use ($actor, $code, $kind, $expected, $label, $gb, $pricing,
                $supported, $hash, $terms, $status, $previousStatus, $copy, $copyOnly, $sameDraft, $published, $automatic,
                $local, $preservePlanAddonsFrom, $addonSubtype, $subtypeChanged): ?array {
                $version = $expected;
                $reuseCopyDraft = $copyOnly && $sameDraft
                    && query('SELECT 1 FROM commerce_product_copy WHERE version_id=?', [$version])->fetchColumn() !== false;
                if (!$reuseCopyDraft) {
                    adminSaveProductDraft($actor, $code, $kind, $expected, $label, $gb, $pricing);
                    $version = (int) query('SELECT MAX(id) FROM commerce_product_versions WHERE product_id=CAST(CAST(? AS CHAR) AS UNSIGNED)', [$code])->fetchColumn();
                    if ($subtypeChanged) {
                        $write = query('CALL quotes_admin_save_addon_subtype(?,?,?,?,?)',
                            [(int) $actor['id'], (int) $actor['access_version'], $code, $version, $addonSubtype]);
                        $result = $write->fetchColumn();
                        $write->closeCursor();
                        if ($result !== 'saved') {
                            throw new InputError('The add-on type could not be saved. Reopen the editor and try again.', 409);
                        }
                    }
                    if ($copy !== null) {
                        adminCatalogCopyWrite('save', [(int) $actor['id'], (int) $actor['access_version'], $version,
                            $copy['caption'], $copy['summary'], $copy['details']]);
                    }
                }
                if ($status !== null && (!$automatic || !$supported || $copyOnly)) {
                    adminSaveProductStatus($actor, $code, $version, $previousStatus, $status);
                }
                if (!$reuseCopyDraft && $terms !== null && $kind === 'subscription') {
                    $write = query('CALL quotes_admin_save_plan_terms(?,?,?,?,?)', [(int) $actor['id'],
                        (int) $actor['access_version'], $version, jsonValue($terms['capabilities']), $terms['upgrade_product_id']]);
                    $result = $write->fetchColumn();
                    $write->closeCursor();
                    if ($result !== 'saved') {
                        throw new InputError('Could not save plan access. Check the upgrade target and reopen the editor.');
                    }
                }
                if ($copyOnly) {
                    adminCatalogCopyWrite('publish', [(int) $actor['id'], (int) $actor['access_version'], (int) $published['offer_id'], $version]);
                    return null;
                }
                if ($local) {
                    adminPublishLocalCatalogVersion($actor, $code, $version);
                    return null;
                }
                if (!$supported) {
                    return null;
                }
                query('INSERT INTO commerce_sandbox_sync
                    (version_id,product_id,previous_version,content_hash,product_key,price_key,preserve_plan_addons_from)
                    VALUES (?,?,?,?,?,?,?)', [$version, $code, $expected, $hash, bin2hex(random_bytes(16)), bin2hex(random_bytes(16)),
                        $preservePlanAddonsFrom]);
                return query('SELECT * FROM commerce_sandbox_sync WHERE version_id=?', [$version])->fetch();
            });
            if ($job === null) {
                sandboxCatalog(refresh: true);
                if ($copyOnly) {
                    return 'Product copy published to Pricing.';
                }
                if ($local) {
                    if (commerceUsesDefaultPlan($code)) currentProducts(refresh: true);
                    return 'Product saved and published.';
                }
                return $publish ? 'Product draft saved. This configuration is unavailable for Sandbox checkout.'
                    : 'Product draft saved.';
            }
        }

        $version = (int) $job['version_id'];
        $finalize = $automatic && $status !== null
            ? static fn() => adminSaveProductStatus($actor, $code, $version, $previousStatus, $status)
            : null;
        query("UPDATE commerce_sandbox_sync SET status='pending',error_message=NULL WHERE version_id=?", [$version]);
        try {
            adminSyncCatalogOffer($actor, $job, $kind, $label, $pricing, $settings,
                $request ?? 'paddleSandboxRequest', $finalize);
        } catch (InputError $error) {
            query("UPDATE commerce_sandbox_sync SET status=IF((product_attempted AND provider_product IS NULL)
                OR (price_attempted AND provider_price IS NULL),'pending','failed'),error_message=? WHERE version_id=?",
                [$error->getMessage(), $version]);
            throw $error;
        }
        return 'Offer saved and published to Paddle Sandbox.';
    });
}

function adminSyncCatalogOffer(array $actor, array $job, string $kind, string $label, array $pricing,
    array $settings, callable $request, ?callable $finalize = null): void
{
    $version = (int) $job['version_id'];
    $current = null;
    $catalog = sandboxCatalog();
    foreach ($catalog['offers'] as $id => $offer) {
        if ($offer['product_id'] === (string) $job['product_id'] && $offer['state'] === 'published') {
            $current = $offer;
            $current['max_quantity'] = max(array_column($catalog['eligibility'][$id] ?? [], 'max_quantity') ?: [100]);
            break;
        }
    }

    $productId = $job['provider_product'];
    $product = null;
    $taxCategory = 'saas';
    if (isset($current['provider_price']) && ($productId === null || $job['product_attempted'])) {
        $previousId = $current['provider_product'] ?? null;
        if ($previousId === null) {
            $oldPrice = adminCatalogPaddleRead('/prices/' . $current['provider_price'], 'price.read', $settings, $request);
            $previousId = $oldPrice['product_id'] ?? null;
        }
        if (!paddleSandboxId($previousId, 'pro')) {
            throw new InputError('The current Paddle price has no verified product. Check its mapping.', 503);
        }
        $previous = adminCatalogPaddleRead('/products/' . $previousId, 'product.read', $settings, $request);
        if (($previous['id'] ?? null) !== $previousId || ($previous['status'] ?? null) !== 'active') {
            throw new InputError('The current Paddle Sandbox product is missing or inactive.', 503);
        }
        $taxCategory = $previous['tax_category'] ?? $taxCategory;
        // A Paddle product is shared by its historical prices. A rename must leave that product intact.
        if ($productId === null && !$job['product_attempted'] && ($previous['name'] ?? null) === $label) {
            $productId = $previousId;
            $product = $previous;
        }
    }
    $requiresProductMarker = $productId === null || (bool) $job['product_attempted'] || $current === null;
    if ($productId === null) {
        $productId = adminCatalogResource($job, 'product', [], [
            'name' => $label, 'description' => 'Quotes Library Sandbox catalog product',
            'tax_category' => $taxCategory,
        ], $settings, $request);
    }
    $product ??= adminCatalogPaddleRead('/products/' . $productId, 'product.read', $settings, $request, $version);
    if (($product['id'] ?? null) !== $productId || ($product['status'] ?? null) !== 'active') {
        throw new InputError('The mapped Paddle Sandbox product is missing or inactive.', 503);
    }
    if (($product['name'] ?? null) !== $label) {
        throw new InputError('The Paddle Sandbox product name did not match the saved name. Review the tagged product.', 503);
    }
    if ($requiresProductMarker
        && (($product['custom_data']['quotes_catalog_sync'] ?? null) !== $job['product_key']
            || ($product['type'] ?? null) !== 'standard' || ($product['tax_category'] ?? null) !== $taxCategory)) {
        throw new InputError('The Paddle Sandbox product did not match the expected sync marker, type or tax category. Review the tagged product.', 503);
    }
    query('UPDATE commerce_sandbox_sync SET provider_product=? WHERE version_id=?', [$productId, $version]);

    $cycle = $pricing['billing_cycle'];
    $amount = $pricing['unit_price']['amount'];
    $overrides = $pricing['unit_price_overrides'];
    $maximum = $kind === 'addon' ? ($current['max_quantity'] ?? 100) : 1;
    $payload = [
        'product_id' => $productId, 'name' => $label, 'description' => 'Quotes Library Sandbox catalog price',
        'billing_cycle' => $cycle,
        'unit_price' => ['amount' => $amount, 'currency_code' => 'USD'],
        'quantity' => ['minimum' => 1, 'maximum' => $maximum],
    ];
    if ($overrides) $payload['unit_price_overrides'] = $overrides;
    $priceId = $job['provider_price'] ?? adminCatalogResource($job, 'price', ['product_id' => $productId], $payload, $settings, $request);
    $price = adminCatalogPaddleRead('/prices/' . $priceId, 'price.read', $settings, $request, $version);
    $mismatches = array_keys(array_filter([
        'identity' => ($price['id'] ?? null) !== $priceId || ($price['product_id'] ?? null) !== $productId,
        'sync marker' => ($price['custom_data']['quotes_catalog_sync'] ?? null) !== $job['price_key'],
        'status or type' => ($price['status'] ?? null) !== 'active' || ($price['type'] ?? null) !== 'standard',
        'name' => ($price['name'] ?? null) !== $label,
        'amount or currency' => ($price['unit_price']['amount'] ?? null) !== $amount
            || ($price['unit_price']['currency_code'] ?? null) !== 'USD',
        'cadence' => !array_key_exists('billing_cycle', $price) || ($cycle === null ? $price['billing_cycle'] !== null
            : (($price['billing_cycle']['interval'] ?? null) !== 'month' || ($price['billing_cycle']['frequency'] ?? null) !== 1)),
        'quantity' => ($price['quantity']['minimum'] ?? null) !== 1 || ($price['quantity']['maximum'] ?? null) !== $maximum,
        'country prices' => adminCountryPriceMap($price['unit_price_overrides'] ?? []) !== adminCountryPriceMap($overrides),
        'trial or allowances' => !empty($price['trial_period']) || !empty($price['allowances']),
    ]));
    if ($mismatches) {
        throw new InputError('Paddle Sandbox price verification failed for ' . implode(', ', $mismatches)
            . '. Review the tagged price.', 503);
    }

    query('UPDATE commerce_sandbox_sync SET provider_price=? WHERE version_id=?', [$priceId, $version]);
    transaction(static function () use ($actor, $job, $version, $productId, $priceId, $overrides, $finalize): void {
        $admin = [(int) $actor['id'], (int) $actor['access_version']];
        $statement = query('CALL quotes_admin_publish_sandbox_offer(?,?,?,?,?,?)',
            [...$admin, $job['product_id'], $version, $productId, $priceId]);
        $result = $statement->fetchColumn();
        $statement->closeCursor();
        if ($result !== 'published') {
            throw new InputError($result === 'forbidden' ? 'Administrator access is required.' :
                'This version is stale. Reopen the catalog to review its current offer.', $result === 'forbidden' ? 403 : 409);
        }
        if ($overrides) {
            $regional = query('CALL quotes_admin_publish_sandbox_country_prices(?,?,?)', [...$admin, $version]);
            $regionResult = $regional->fetchColumn();
            $regional->closeCursor();
            if ($regionResult !== 'published') {
                throw new InputError('Could not publish verified country prices. Retry Save.', 409);
            }
        }
        if ($job['preserve_plan_addons_from'] !== null) {
            $rules = query('CALL quotes_admin_preserve_plan_publication_data(?,?,?)', [...$admin, $version]);
            $result = $rules->fetchColumn();
            $rules->closeCursor();
            if ($result !== 'saved') {
                throw new InputError('Could not preserve the plan copy and add-on rules. Retry Save.', 409);
            }
        }
        $finalize?->__invoke();
    });
    sandboxCatalog(refresh: true);
}

function adminCatalogResource(array $job, string $kind, array $filter, array $body, array $settings, callable $request): string
{
    $resource = '/' . $kind . 's';
    $key = $job[$kind . '_key'];
    $attempted = $kind . '_attempted';
    $prefix = $kind === 'price' ? 'pri' : 'pro';
    $version = (int) $job['version_id'];
    if ($job[$attempted]) {
        $id = adminCatalogFindPaddleResource($resource, $kind, $filter, $key, $prefix, $settings, $request, $version);
        if ($id === null) {
            throw new InputError("Paddle Sandbox $kind creation is still pending. Retry the same draft to check for the tagged resource.", 503);
        }
        return $id;
    }

    // Persist the attempt before sending. A crash or a lost response leaves a lookup-only retry.
    query("UPDATE commerce_sandbox_sync SET $attempted=TRUE WHERE version_id=?", [$version]);
    $body['custom_data'] = ['quotes_catalog_sync' => $key];
    $response = $request($resource, $settings, $body, 8000);
    [$status, $payload] = $response;
    $id = $payload['data']['id'] ?? null;
    if (adminCatalogCreateRejected($response)) {
        // Record the authoritative rejection and make this stage retryable in one write.
        query("UPDATE commerce_sandbox_sync SET $attempted=FALSE,
            provider_diagnostics=JSON_SET(COALESCE(provider_diagnostics,JSON_OBJECT()),?,CAST(? AS JSON))
            WHERE version_id=?", ["\$.{$kind}_create", jsonValue(adminCatalogDiagnostic('rejected', $response)), $version]);
        throw adminCatalogPaddleError($status, $payload, "$kind.write");
    }
    $confirmed = $status === 201 && paddleSandboxId($id, $prefix)
        && ($payload['data']['custom_data']['quotes_catalog_sync'] ?? null) === $key;
    adminCatalogRecordDiagnostic($version, $kind, 'create', $confirmed ? 'received' : 'uncertain', $response);
    if (!$confirmed) {
        throw new InputError("Paddle Sandbox $kind creation is unresolved. Retry the same draft to check for the tagged resource.", 503);
    }
    return $id;
}

function adminCatalogCreateRejected(array $response): bool
{
    [$status, $payload] = $response;
    $detail = adminCatalogDiagnostic('rejected', $response);
    $definitive = [
        400 => ['bad_request', 'invalid_field', 'invalid_json', 'request_error'],
        401 => ['authentication_malformed', 'authentication_missing', 'invalid_access_token', 'invalid_token'],
        403 => ['forbidden', 'not_available_in_sandbox', 'product_tax_category_not_approved'],
        404 => ['not_found', 'entity_not_found'],
        422 => ['invalid_field', 'validation_error'],
    ];
    return !isset($payload['data']) && $detail['request_id'] !== null
        && ($payload['error']['type'] ?? null) === 'request_error'
        && in_array($detail['error_code'], $definitive[$status] ?? [], true);
}

function adminCatalogDiagnostic(string $outcome, array $response): array
{
    [$status, $payload] = $response;
    $requestId = $payload['meta']['request_id'] ?? null;
    $code = $payload['error']['code'] ?? null;
    $transport = $response[2] ?? null;
    return [
        'outcome' => $outcome,
        'http_status' => $status,
        'request_id' => is_string($requestId) && preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/iD', $requestId)
            ? $requestId : null,
        'error_code' => is_string($code) && preg_match('/\A[a-z][a-z0-9_]{0,63}\z/D', $code)
            && !str_starts_with($code, 'pdl_') ? $code : null,
        'transport_code' => is_int($transport) && $transport > 0 && $transport < 1000 ? $transport : null,
    ];
}

function adminCatalogRecordDiagnostic(?int $version, string $kind, string $operation, string $outcome, array $response): void
{
    if ($version !== null) {
        query('UPDATE commerce_sandbox_sync
            SET provider_diagnostics=JSON_SET(COALESCE(provider_diagnostics,JSON_OBJECT()),?,CAST(? AS JSON))
            WHERE version_id=?', ["\$.{$kind}_$operation", jsonValue(adminCatalogDiagnostic($outcome, $response)), $version]);
    }
}

function adminCatalogFindPaddleResource(string $resource, string $kind, array $filter, string $key,
    string $prefix, array $settings, callable $request, ?int $version = null): ?string
{
    $matches = [];
    $cursors = [];
    $cursor = null;
    for ($page = 0; $page < 25; $page++) {
        $params = $filter + ['status' => 'active,archived', 'per_page' => 100];
        if ($cursor !== null) {
            $params['after'] = $cursor;
        }
        $response = $request($resource . '?' . http_build_query($params), $settings, null, 5000);
        [$status, $payload] = $response;
        if ($status !== 200) {
            adminCatalogRecordDiagnostic($version, $kind, 'lookup', 'incomplete', $response);
            throw adminCatalogPaddleError($status, $payload, "$kind.read");
        }
        $rows = $payload['data'] ?? null;
        $pagination = $payload['meta']['pagination'] ?? null;
        if (!is_array($rows) || !array_is_list($rows) || !is_bool($pagination['has_more'] ?? null)) {
            break;
        }
        foreach ($rows as $row) {
            if (!is_array($row) || !paddleSandboxId($row['id'] ?? null, $prefix)) {
                break 2;
            }
            if (($row['custom_data']['quotes_catalog_sync'] ?? null) === $key) {
                $matches[$row['id']] = true;
            }
        }
        if (count($matches) > 1) {
            adminCatalogRecordDiagnostic($version, $kind, 'lookup', 'conflicting', $response);
            throw new InputError("Multiple tagged Paddle Sandbox $kind resources were found. Review them before retrying.", 503);
        }
        if (!$pagination['has_more']) {
            adminCatalogRecordDiagnostic($version, $kind, 'lookup', $matches ? 'matched' : 'absent', $response);
            return array_key_first($matches);
        }
        $nextUrl = $pagination['next'] ?? null;
        if (!is_string($nextUrl)) {
            break;
        }
        parse_str((string) parse_url($nextUrl, PHP_URL_QUERY), $next);
        $cursor = $next['after'] ?? null;
        if (!paddleSandboxId($cursor, $prefix) || isset($cursors[$cursor])) {
            break;
        }
        $cursors[$cursor] = true;
    }
    adminCatalogRecordDiagnostic($version, $kind, 'lookup', 'incomplete', $response);
    throw new InputError("Paddle Sandbox $kind reconciliation did not finish. Retry the same draft.", 503);
}

function adminCatalogPaddleRead(string $path, string $permission, array $settings, callable $request, ?int $version = null): array
{
    $response = $request($path, $settings, null, 5000);
    [$status, $payload] = $response;
    $kind = explode('.', $permission, 2)[0];
    $received = $status === 200 && is_array($payload['data'] ?? null);
    adminCatalogRecordDiagnostic($version, $kind, 'read', $received ? 'received' : 'unavailable', $response);
    if (!$received) {
        throw adminCatalogPaddleError($status, $payload, $permission);
    }
    return $payload['data'];
}


function adminCatalogPaddleError(int $status, array $payload, string $permission): InputError
{
    $code = adminCatalogDiagnostic('error', [$status, $payload])['error_code'];
    $reason = $code === null ? '' : " ($code)";
    if ($status === 401 || $status === 403) {
        return new InputError("Paddle Sandbox returned HTTP $status$reason. Check the Sandbox key and $permission permission.", 503);
    }
    return new InputError($status === 0 ? 'Paddle Sandbox did not respond. Retry the same draft.'
        : "Paddle Sandbox returned HTTP $status$reason during catalog sync. Review the price or product and retry.", 503);
}
