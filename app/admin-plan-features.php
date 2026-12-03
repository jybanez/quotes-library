<?php
declare(strict_types=1);

function adminPlanFeaturesState(string $code, bool $sandboxEnabled): array
{
    $base = query('SELECT p.kind,v.storage_gb FROM commerce_products p
        LEFT JOIN commerce_product_versions v ON v.id=(
            SELECT MAX(latest.id) FROM commerce_product_versions latest WHERE latest.product_id=p.id)
        WHERE p.id=CAST(CAST(? AS CHAR) AS UNSIGNED)', [$code])->fetch();
    if (($base['kind'] ?? null) !== 'subscription') {
        throw new InputError('Subscription plan not found.', 404);
    }
    $offer = $sandboxEnabled ? sandboxPlanOffer($code) : null;
    $settings = commercePlanFeatureSettings($code);
    $storage = $settings['storage_gb'] ?? $offer['capacity_gb'] ?? currentProducts()[$code]['storage_gb'] ?? $base['storage_gb'];
    $rows = query('SELECT c.category_key,c.label AS category_label,r.reference_key,r.label,
        (c.retired_at IS NOT NULL OR r.retired_at IS NOT NULL) AS retired,a.reference_key IS NOT NULL AS assigned
        FROM commerce_feature_references r JOIN commerce_feature_categories c ON c.category_key=r.category_key
        LEFT JOIN commerce_plan_feature_references a ON a.reference_key=r.reference_key AND a.product_id=CAST(CAST(? AS CHAR) AS UNSIGNED)
        WHERE (r.retired_at IS NULL AND c.retired_at IS NULL) OR a.reference_key IS NOT NULL
        ORDER BY (c.retired_at IS NOT NULL),c.display_order,c.category_key,
            (r.retired_at IS NOT NULL),r.display_order,r.reference_key', [$code]);
    $groups = $assigned = [];
    foreach ($rows as $row) {
        $key = $row['category_key'];
        $groups[$key] ??= ['key' => $key, 'label' => $row['category_label'], 'references' => []];
        $groups[$key]['references'][] = ['key' => $row['reference_key'], 'label' => $row['label'], 'retired' => (bool) $row['retired']];
        if ($row['assigned']) $assigned[] = $row['reference_key'];
    }
    return ['storage_gb' => (int) $storage, 'version' => (int) $settings['version'], 'groups' => array_values($groups), 'assigned' => $assigned];
}

function adminPlanFeaturesRequest(array $actor, string $code, string $method, bool $sandboxEnabled): never
{
    if (!in_array($method, ['GET', 'POST'], true)) {
        header('Allow: GET, POST');
        throw new InputError('Method not allowed.', 405);
    }
    header('Cache-Control: no-store');
    if ($method === 'GET') {
        reply(transaction(static fn() => adminPlanFeaturesState($code, $sandboxEnabled)));
    }
    adminVerifyForm();
    $version = filter_var($_POST['version'] ?? null, FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 0, 'max_range' => 4294967294]]);
    $storage = filter_var($_POST['storage_gb'] ?? null, FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 0, 'max_range' => 1000000]]);
    $assigned = json_decode(input($_POST, 'assigned', 3500000, true), true);
    if ($version === false || $storage === false) {
        throw new InputError('Enter a whole storage allowance from 0 to 1,000,000 GB.');
    }
    if (!is_array($assigned) || !array_is_list($assigned) || count($assigned) > 65535
        || array_filter($assigned, static fn($key): bool => !is_string($key) || !adminFeatureLibraryKey($key))
        || count(array_unique($assigned)) !== count($assigned)) {
        throw new InputError('Choose each Feature Library reference once.');
    }
    $effective = adminPlanFeaturesState($code, $sandboxEnabled);
    $configured = commercePlanFeatureSettings($code)['storage_gb'];
    $newStorage = $storage === $effective['storage_gb'] ? $configured : $storage;
    $state = transaction(static function () use ($actor, $code, $version, $newStorage, $assigned, $sandboxEnabled): array {
        $write = query('CALL quotes_admin_save_plan_features(?,?,?,?,?,?)',
            [(int) $actor['id'], (int) $actor['access_version'], $code, $version, $newStorage, jsonValue($assigned)]);
        $result = $write->fetchColumn();
        $write->closeCursor();
        match ($result) {
            'saved' => null,
            'stale' => throw new InputError('These plan features changed. Reload the Features tab and try again.', 409),
            'unavailable' => throw new InputError('A selected reference was retired or removed. Reload the Feature Library choices.', 409),
            'forbidden' => throw new InputError('Administrator access is required.', 403),
            'not_found' => throw new InputError('Subscription plan not found.', 404),
            default => throw new InputError('Check the included storage and selected feature references.'),
        };
        return adminPlanFeaturesState($code, $sandboxEnabled);
    });
    reply($state);
}
