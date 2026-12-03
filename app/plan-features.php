<?php
declare(strict_types=1);

function commercePlanFeatureSettings(?string $productId): array
{
    return query('SELECT version,storage_gb FROM commerce_plan_feature_versions
        WHERE product_id=CAST(CAST(? AS CHAR) AS UNSIGNED) ORDER BY version DESC LIMIT 1', [$productId])->fetch()
        ?: ['version' => 0, 'storage_gb' => null];
}

function commercePlanIncludedStorage(?string $productId, ?array $offer = null): int
{
    return (int) (commercePlanFeatureSettings($productId)['storage_gb']
        ?? $offer['capacity_gb'] ?? currentProducts()[$productId]['storage_gb'] ?? 0);
}

function commercePricingFeatureGroups(array $plans): array
{
    if ($plans === []) return [];
    $placeholders = implode(',', array_fill(0, count($plans), 'CAST(CAST(? AS CHAR) AS UNSIGNED)'));
    $rows = query("SELECT c.category_key,c.label AS category_label,r.reference_key,r.label,a.product_id
        FROM commerce_plan_feature_references a JOIN commerce_feature_references r ON r.reference_key=a.reference_key
        JOIN commerce_feature_categories c ON c.category_key=r.category_key
        WHERE a.product_id IN ($placeholders) AND r.retired_at IS NULL AND c.retired_at IS NULL
        ORDER BY c.display_order,c.category_key,r.display_order,r.reference_key,a.product_id", $plans);
    $groups = [];
    foreach ($rows as $row) {
        $category = &$groups[$row['category_key']];
        $category['label'] = $row['category_label'];
        $feature = &$category['references'][$row['reference_key']];
        $feature['label'] = $row['label'];
        $feature['plans'][$row['product_id']] = true;
        unset($category, $feature);
    }
    return $groups;
}
