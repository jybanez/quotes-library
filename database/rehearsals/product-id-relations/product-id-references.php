<?php
declare(strict_types=1);

// Historical manifest from the retired relational migration rehearsal.
return [
    'commerce_product_versions' => ['product_code' => 'product_id'],
    'commerce_variants' => ['product_code' => 'product_id'],
    'commerce_sandbox_sync' => ['product_code' => 'product_id'],
    'commerce_plan_feature_references' => ['product_code' => 'product_id'],
    'commerce_plan_feature_versions' => ['product_code' => 'product_id'],
    'commerce_plan_addon_versions' => ['product_code' => 'product_id'],
    'commerce_plan_addon_retirement_versions' => ['product_code' => 'product_id'],
    'commerce_plan_addon_rules' => ['plan_code' => 'plan_product_id', 'addon_code' => 'addon_product_id'],
    'commerce_plan_terms' => ['upgrade_to' => 'upgrade_product_id'],
    'commerce_sandbox_catalog_fixtures' => ['product_code' => 'product_id'],
    'paddle_sandbox_accounts' => ['plan' => 'plan_product_id'],
];
