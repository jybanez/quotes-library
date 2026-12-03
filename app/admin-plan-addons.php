<?php
declare(strict_types=1);

function adminPublishedStorageOffers(array $catalog): array
{
    $published = [];
    foreach ($catalog['offers'] as $id => $offer) {
        if ($offer['state'] === 'published' && $offer['kind'] === 'storage') {
            $published[$offer['product_id']] = $id;
        }
    }
    return $published;
}

function adminAddonQuantityBounds(array $catalog, ?int $offer, ?int $parent, ?array $rule): array
{
    if ($rule !== null) {
        $rule = $catalog['eligibility'][$offer][$parent] ?? $rule;
    }
    return [(int) ($rule['min_quantity'] ?? 1),
        (int) ($rule['max_quantity'] ?? max(array_column($catalog['eligibility'][$offer] ?? [], 'max_quantity') ?: [100]))];
}

function adminPlanAddonCandidates(bool $sandboxEnabled, ?string $code = null): array
{
    $candidates = query("SELECT CAST(p.id AS CHAR) AS product_id,p.status,p.status_version,p.sub_kind,v.id,v.label FROM commerce_products p
        JOIN commerce_product_versions v ON v.id=(
            SELECT MAX(latest.id) FROM commerce_product_versions latest WHERE latest.product_id=p.id)
        WHERE p.kind='addon' AND p.status<>'retired' AND NOT (p.sub_kind <=> 'license') AND (? IS NULL OR p.id=CAST(CAST(? AS CHAR) AS UNSIGNED)) AND (NOT EXISTS (
            SELECT 1 FROM commerce_variants variant JOIN commerce_offers o ON o.variant_id=variant.id
            WHERE variant.product_id=p.id AND o.channel='marketplace'
        ) OR EXISTS (
            SELECT 1 FROM commerce_variants variant JOIN commerce_offers o ON o.variant_id=variant.id
            WHERE variant.product_id=p.id AND o.channel='billing'
        ))
        ORDER BY v.label,p.id", [$code, $code])->fetchAll();
    $privateCodes = $sandboxEnabled ? [] : sandboxCatalogFixtureIds();
    return array_filter($candidates, static fn(array $candidate): bool => !in_array($candidate['product_id'], $privateCodes, true));
}

function adminAddonAssignedPlans(string $addon, bool $sandboxEnabled, array $products): array
{
    if (adminPlanAddonCandidates($sandboxEnabled, $addon) === []) {
        return [];
    }
    $catalog = sandboxCatalog(refresh: true);
    [$current] = adminProductCurrentEntries($sandboxEnabled);
    $privateCodes = $sandboxEnabled ? [] : sandboxCatalogFixtureIds();
    $plans = [];
    foreach ($products as $key => $product) {
        $code = (string) $key;
        if ($product['kind'] === 'subscription' && !in_array($code, $privateCodes, true)
            && isset(commercePlanAddonAssignments($catalog, $code)[$addon])) {
            $plans[$code] = $current[$code]['label'] ?? $product['label'];
        }
    }
    uasort($plans, 'strnatcasecmp');
    return $plans;
}

function adminAddonPlanModel(string $addon, bool $sandboxEnabled): ?array
{
    $candidate = array_values(adminPlanAddonCandidates($sandboxEnabled, $addon))[0] ?? null;
    if ($candidate === null) {
        return null;
    }
    $catalog = sandboxCatalog(refresh: true);
    [$current] = adminProductCurrentEntries($sandboxEnabled);
    $privateCodes = $sandboxEnabled ? [] : sandboxCatalogFixtureIds();
    $offer = adminPublishedStorageOffers($catalog)[$addon] ?? null;
    $cadence = $candidate['sub_kind'] === 'storage'
        ? commerceAssignedAddonCadence($catalog, commerceAddonAssignedPlanIds($catalog, $addon)) : null;
    $plans = query("SELECT CAST(p.id AS CHAR) AS product_id,p.status,p.status_version,v.id,v.label,
        GREATEST(COALESCE(saved.version,0),COALESCE(retirement.version,0)) AS version
        FROM commerce_products p JOIN commerce_product_versions v ON v.id=(
            SELECT MAX(latest.id) FROM commerce_product_versions latest WHERE latest.product_id=p.id)
        LEFT JOIN commerce_plan_addon_versions saved ON saved.product_id=p.id
        LEFT JOIN commerce_plan_addon_retirement_versions retirement ON retirement.product_id=p.id
        WHERE p.kind='subscription' ORDER BY p.id")->fetchAll();
    $choices = $assigned = $rules = [];
    foreach ($plans as $plan) {
        $key = $plan['product_id'];
        if (in_array($key, $privateCodes, true)) {
            continue;
        }
        $rule = commercePlanAddonAssignments($catalog,$key)[$addon] ?? null;
        if ($plan['status'] === 'retired' && $rule === null) {
            continue;
        }
        if ($rule !== null) {
            $assigned[] = $key;
        }
        $parent = $catalog['plans'][$key] ?? null;
        $choices[] = ['key'=>$key,'label'=>$current[$key]['label'] ?? $plan['label'],'status'=>$plan['status'],
            'billing_cycle' => commerceOfferBillingCycle($catalog['offers'][$parent] ?? null),
            'available'=>$sandboxEnabled && $plan['status']!=='retired' && $offer!==null
                && commerceStorageOfferAvailable($catalog['offers'][$offer], $catalog['offers'][$parent] ?? null)
                && commerceAddonCadenceMatchesOffer($cadence, $catalog['offers'][$offer])];
        $rules[$key] = [(int) $plan['version'], ...adminAddonQuantityBounds($catalog,$offer,$parent,$rule)];
    }
    usort($choices, static fn(array $a,array $b): int => strnatcasecmp($a['label'],$b['label']) ?: strcmp($a['key'],$b['key']));
    $revision = hash('sha256',jsonValue([$candidate,$offer,$plans,$rules,$choices,$assigned,$cadence]));
    return [['revision'=>$revision,'plans'=>$choices,'assigned'=>$assigned,'editable'=>true,'cadence'=>$cadence],$rules,$candidate['sub_kind']];
}

function adminSaveAddonPlans(array $actor, string $addon, bool $sandboxEnabled, string $revision, array $selection): array
{
    return adminWithCatalogLock(static fn(): array => transaction(static function () use ($actor,$addon,$sandboxEnabled,$revision,$selection): array {
        if (!query("SELECT 1 FROM users WHERE id=CAST(CAST(? AS CHAR) AS UNSIGNED) AND access_version=? AND active=TRUE AND role='administrator' FOR SHARE",
            [(int) $actor['id'],(int) $actor['access_version']])->fetchColumn()) {
            throw new InputError('Administrator access is required.',403);
        }
        [$model,$rules,$subtype] = adminAddonPlanModel($addon,$sandboxEnabled) ?? [null,[],null];
        if ($model === null || !hash_equals($model['revision'],$revision)) {
            throw new InputError('These plan assignments changed. Reopen the editor and try again.',409);
        }
        $choices = array_column($model['plans'],null,'key');
        $assigned = $model['assigned'];
        foreach ($selection as $plan) {
            if (!isset($choices[$plan]) || ($choices[$plan]['status']==='retired' && !in_array($plan,$assigned,true))) {
                throw new InputError('Choose subscription plans from the catalog.');
            }
        }
        $added = array_diff($selection, $assigned);
        if ($added && $subtype === 'storage') {
            $catalog = sandboxCatalog();
            $hidden = array_diff(commerceAddonAssignedPlanIds($catalog, $addon), $assigned);
            adminRequireCompatibleAddonCadence(commerceAssignedAddonCadence($catalog, array_merge($selection, $hidden)));
        }
        $changes = array_fill_keys(array_diff($assigned, $selection), 0) + array_fill_keys($added, 1);
        ksort($changes, SORT_STRING);
        foreach ($changes as $plan=>$assign) {
            $write = query('CALL quotes_admin_set_addon_plan(?,?,?,?,?,?,?,?)',
                [(int) $actor['id'],(int) $actor['access_version'],$plan,$addon,$rules[$plan][0],$assign,$rules[$plan][1],$rules[$plan][2]]);
            $result = $write->fetchColumn();
            $write->closeCursor();
            match ($result) {
                'saved' => null,
                'stale' => throw new InputError('These plan assignments changed. Reopen the editor and try again.',409),
                'forbidden' => throw new InputError('Administrator access is required.',403),
                default => throw new InputError('Choose subscription plans from the catalog.'),
            };
        }
        return $changes ? adminAddonPlanModel($addon,$sandboxEnabled)[0] : $model;
    }));
}

function adminAddonPlansRequest(array $actor, string $addon, string $method, bool $sandboxEnabled): never
{
    header('Cache-Control: no-store');
    if ($method === 'GET') {
        $data = transaction(static fn(): ?array => adminAddonPlanModel($addon,$sandboxEnabled));
        if ($data === null) {
            if (($sandboxEnabled || !in_array($addon,sandboxCatalogFixtureIds(),true)) && query("SELECT 1 FROM commerce_products
                WHERE id=CAST(CAST(? AS CHAR) AS UNSIGNED) AND kind='addon' AND status='retired'",[$addon])->fetchColumn()) {
                reply(['revision'=>null,'plans'=>[],'assigned'=>[],'editable'=>false]);
            }
            throw new InputError('This add-on is unavailable for editing.',404);
        }
        reply($data[0]);
    }
    if ($method !== 'POST') {
        header('Allow: GET, POST');
        throw new InputError('Method not allowed.',405);
    }
    adminVerifyForm();
    $revision = input($_POST,'revision',64);
    $selected = json_decode(input($_POST,'assigned',3500000,true),true);
    if (!is_array($selected)) {
        throw new InputError('Choose each subscription plan once.');
    }
    $next = adminSaveAddonPlans($actor, $addon, $sandboxEnabled, $revision, adminProductAssignmentIds($selected));
    reply($next);
}

function adminPlanAddonState(string $plan, bool $sandboxEnabled): array
{
    $record = query('SELECT p.kind,GREATEST(COALESCE(saved.version,0),COALESCE(retirement.version,0)) AS version
        FROM commerce_products p LEFT JOIN commerce_plan_addon_versions saved ON saved.product_id=p.id
        LEFT JOIN commerce_plan_addon_retirement_versions retirement ON retirement.product_id=p.id WHERE p.id=CAST(CAST(? AS CHAR) AS UNSIGNED)',
        [$plan])->fetch();
    if (($record['kind'] ?? null) !== 'subscription') {
        throw new InputError('Subscription plan not found.', 404);
    }
    $version = (int) $record['version'];
    $catalog = sandboxCatalog(refresh: true);
    $parent = $catalog['plans'][$plan] ?? null;
    $parentOffer = $catalog['offers'][$parent] ?? null;
    $rules = commercePlanAddonAssignments($catalog, $plan);
    $published = adminPublishedStorageOffers($catalog);
    $addons = $assigned = [];
    foreach (adminPlanAddonCandidates($sandboxEnabled) as $candidate) {
        $code = $candidate['product_id'];
        $id = $published[$code] ?? null;
        $offer = $catalog['offers'][$id] ?? null;
        $rule = $rules[$code] ?? null;
        if ($rule !== null) {
            $assigned[] = $code;
        }
        [$minimum,$maximum] = adminAddonQuantityBounds($catalog,$id,$parent,$rule);
        $cadence = $candidate['sub_kind'] === 'storage'
            ? commerceAssignedAddonCadence($catalog, commerceAddonAssignedPlanIds($catalog, $code)) : null;
        $addons[] = [
            'key' => $code, 'label' => $offer['label'] ?? $candidate['label'], 'status' => $candidate['status'],
            'available' => $sandboxEnabled && $offer !== null && commerceStorageOfferAvailable($offer, $parentOffer)
                && commerceAddonCadenceMatchesOffer($cadence, $offer),
            'minimum' => $minimum,
            'maximum' => $maximum,
            'cadence' => $cadence,
        ];
    }
    return ['version' => $version, 'addons' => $addons, 'assigned' => $assigned];
}

function adminPlanAddonRequest(array $actor, string $plan, string $method, bool $sandboxEnabled): never
{
    if (!in_array($method, ['GET', 'POST'], true)) {
        header('Allow: GET, POST');
        throw new InputError('Method not allowed.', 405);
    }
    header('Cache-Control: no-store');
    if ($method === 'GET') {
        $model = transaction(static fn() => adminPlanAddonState($plan, $sandboxEnabled));
        reply($model);
    }
    adminVerifyForm();
    $version = filter_var($_POST['version'] ?? null, FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 0, 'max_range' => 4294967294]]);
    $assigned = json_decode(input($_POST, 'assigned', 3500000, true), true);
    if ($version === false || !is_array($assigned)) {
        throw new InputError('Choose each subscription add-on once and use the current editor version.');
    }
    $next = adminSavePlanAddons($actor, $plan, $version, adminProductAssignmentIds($assigned), $sandboxEnabled);
    reply($next);
}

function adminSavePlanAddons(array $actor, string $plan, int $version, array $assigned, bool $sandboxEnabled): array
{
    return adminWithCatalogLock(static fn(): array => transaction(static function () use ($actor, $plan, $version, $assigned, $sandboxEnabled): array {
        $current = adminPlanAddonState($plan, $sandboxEnabled);
        if ($current['version'] !== $version) {
            throw new InputError('These add-on rules changed. Reopen the editor and try again.', 409);
        }
        $choices = array_column($current['addons'], null, 'key');
        $rules = [];
        foreach ($assigned as $code) {
            if (!isset($choices[$code])) throw new InputError('Choose add-ons from the subscription catalog.');
            if ($choices[$code]['cadence'] !== null && !in_array($code, $current['assigned'], true)) {
                $catalog = sandboxCatalog();
                $plans = commerceAddonAssignedPlanIds($catalog, $code);
                adminRequireCompatibleAddonCadence(commerceAssignedAddonCadence($catalog, [...$plans, $plan]));
            }
            $rules[] = ['product_id' => (string) $code, 'minimum' => $choices[$code]['minimum'], 'maximum' => $choices[$code]['maximum']];
        }
        if (!$sandboxEnabled) {
            $policy = commercePlanAddonAssignments(sandboxCatalog(),$plan);
            foreach (array_intersect_key($policy, array_fill_keys(sandboxCatalogFixtureIds(), true)) as $code => $rule) {
                $rules[] = ['product_id' => (string) $code, 'minimum' => (int) $rule['min_quantity'], 'maximum' => (int) $rule['max_quantity']];
            }
        }
        $write = query('CALL quotes_admin_save_plan_addons(?,?,?,?,?)',
            [(int) $actor['id'], (int) $actor['access_version'], $plan, $version, jsonValue($rules)]);
        $result = $write->fetchColumn();
        $write->closeCursor();
        match ($result) {
            'saved' => null,
            'stale' => throw new InputError('These add-on rules changed. Reopen the editor and try again.', 409),
            'forbidden' => throw new InputError('Administrator access is required.', 403),
            'not_found' => throw new InputError('Subscription plan not found.', 404),
            default => throw new InputError('Choose add-ons from the subscription catalog.'),
        };
        return adminPlanAddonState($plan, $sandboxEnabled);
    }));
}
