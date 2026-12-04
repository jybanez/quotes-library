<?php
declare(strict_types=1);
['path' => $path, 'productId' => $productId, 'isDefaultFree' => $isDefaultFree, 'products' => $products,
    'selected' => $selected, 'new' => $new, 'edit' => $edit,
    'formValues' => $formValues, 'error' => $error, 'notice' => $notice,
    'sandboxEnabled' => $sandboxEnabled, 'sync' => $sync, 'newKind' => $newKind,
    'history' => $history, 'editDraft' => $editDraft, 'editorProduct' => $editorProduct] = $adminPage;
[$current, $published] = adminProductCurrentEntries($sandboxEnabled);
$listing = $productId === null ? null : ($current[$productId] ?? null);
$hasDraft = $selected !== null && adminProductHasDraft($selected, $listing, $sync[$selected['id']] ?? null);
$formValues ??= [];
$productStatus = $selected['product_status'] ?? 'inactive';
$statuses = ['active' => 'Active', 'inactive' => 'Inactive', 'retired' => 'Retired'];
$catalogTabs = [
    'subscriptions' => ['kind' => 'subscription', 'label' => 'Subscriptions', 'create' => 'New Subscription'],
    'addons' => ['kind' => 'addon', 'label' => 'Add-ons', 'create' => 'New Add-on'],
];
$requestedTab = $_GET['tab'] ?? null;
$initialTab = $new ? ($newKind === 'addon' ? 'addons' : 'subscriptions')
    : (in_array($requestedTab, ['subscriptions', 'addons', 'marketplace'], true) ? $requestedTab : 'subscriptions');
$editorKind = $selected['kind'] ?? $newKind;
$isSubscription = $editorKind === 'subscription';
$storedAddonType = (string) ($editorProduct['sub_kind'] ?? $selected['sub_kind'] ?? '');
$addonTypeLocked = !empty($adminPage['addonSubtypeLocked']);
$addonType = !$isSubscription && $new ? 'storage' : ($addonTypeLocked ? $storedAddonType : ($formValues['sub_kind'] ?? $storedAddonType));
$addonTypeSelectable = !$addonTypeLocked || $storedAddonType === 'storage';
$selectedCapabilities = $formValues['capabilities'] ?? [];
$kinds = ['subscription' => 'Subscription plan', 'addon' => 'Add-on'];
$draftPricing = productDraftPricing($selected ?? []);
$pricing = adminProductEditorPricing($editorProduct, $productId === null ? null : ($published[$productId] ?? null));
$cycle = $pricing['billing_cycle'];
$usd = $pricing['unit_price']['amount'];
$cycleFields = static function () use ($formValues, $cycle): void { ?>
    <label>Frequency<input name="billing_frequency" type="number" min="1" max="2147483647" step="1"
        value="<?= e((string) ($formValues['billing_frequency'] ?? $cycle['frequency'] ?? 1)) ?>" required></label>
    <label>Interval<select name="billing_interval">
        <?php foreach (PADDLE_DRAFT_INTERVALS as $unit): ?>
            <option value="<?= e($unit) ?>" <?= ($formValues['billing_interval'] ?? $cycle['interval'] ?? 'month') === $unit ? 'selected' : '' ?>><?= e(ucfirst($unit)) ?></option>
        <?php endforeach ?>
    </select></label>
<?php };
?>
<?php if (!$selected): ?>
<section class="intro admin-products-title">
    <h1>Products</h1>
    <div class="admin-product-actions">
        <?php foreach ($catalogTabs as $tab => $channel): ?>
            <a class="ui-button ui-button-primary" data-admin-open data-admin-product-action="<?= e($tab) ?>"
                href="<?= e($path . '&new=1&kind=' . $channel['kind']) ?>" <?= $initialTab !== $tab ? 'hidden' : '' ?>><?= e($channel['create']) ?></a>
        <?php endforeach ?>
    </div>
</section>
<?php endif ?>
<?php if ($notice): ?><p role="status" data-admin-product-notice><?= e($notice) ?></p><?php endif ?>
<?php if ($error): ?><p class="form-error" role="alert"><?= e($error) ?></p><?php endif ?>
<?php if (($new || $edit) && $storedAddonType !== 'license'): ?>
    <template data-admin-editor data-title="<?= $new ? 'New product' : e($editorProduct['label']) ?>" data-save-label="Save">
        <?php if ($hasDraft && $editorProduct === $selected): ?>
            <p>This editor contains the latest draft.<?= $isSubscription ? ' Save publishes these values.' : '' ?></p>
        <?php endif ?>
        <?php if ($editorProduct === $selected && isset($sync[$selected['id']]['error_message'])): ?>
            <p role="status"><?= e($sync[$selected['id']]['error_message']) ?></p>
        <?php endif ?>
        <form method="post" class="office-form" data-product-pricing
            action="<?= e($path . ($new ? '&new=1&kind=' . $editorKind : '&product=' . $productId . ($editDraft ? '&draft=1' : ''))) ?>">
            <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
            <input type="hidden" name="version" value="<?= (int) ($selected['id'] ?? 0) ?>">
            <?php if ($new): ?>
                <?php $createToken = $formValues['create_token'] ?? ''; ?>
                <input type="hidden" name="create_token" value="<?= e(preg_match('/\A[a-f0-9]{32}\z/', $createToken)
                    ? $createToken : bin2hex(random_bytes(16))) ?>">
            <?php endif ?>
            <?php if ($editorProduct !== null): ?>
                <input type="hidden" name="copy_revision"
                    value="<?= e(adminCopyRevision((int) $editorProduct['id'], commerceProductCopy($editorProduct))) ?>">
            <?php endif ?>
            <input type="hidden" name="previous_status" value="<?= e($productStatus) ?>">
            <div class="admin-product-modal-identity">
                <label>Product name<input name="label" maxlength="100" value="<?= e($formValues['label'] ?? $editorProduct['label'] ?? '') ?>" required></label>
                <label>Status
                    <select name="status" aria-label="Status">
                        <?php foreach ($statuses as $value => $caption): ?>
                            <option value="<?= e($value) ?>" <?= ($formValues['status'] ?? $productStatus) === $value ? 'selected' : '' ?>><?= e($caption) ?></option>
                        <?php endforeach ?>
                    </select>
                </label>
            </div>
            <label>Caption<input name="caption" maxlength="120"
                value="<?= e($formValues['caption'] ?? $editorProduct['caption'] ?? '') ?>"></label>
            <?php if (!$isSubscription): ?>
                <input type="hidden" name="kind" value="<?= e($editorKind) ?>">
                <input type="hidden" name="sub_kind" value="<?= e($addonType) ?>">
            <?php endif ?>
            <div class="<?= $isSubscription ? 'admin-pricing-fields admin-subscription-pricing' : 'admin-addon-storage-row' ?>">
                <?php if (!$isSubscription): ?>
                    <?php if ($addonTypeSelectable): ?>
                        <div class="admin-addon-type">
                            <span>Add-on type</span>
                            <div data-addon-type-picker></div>
                        </div>
                    <?php else: ?>
                        <label>Add-on type<input value="Unclassified" readonly></label>
                    <?php endif ?>
                    <label data-addon-storage>
                        <span>Storage (GB)</span>
                        <input type="number" name="storage_gb" min="0" max="1000000" step="1"
                            value="<?= e((string) ($formValues['storage_gb'] ?? $editorProduct['storage_gb'] ?? '')) ?>">
                    </label>
                <?php endif ?>
                <label>Default price (USD)<input name="usd_price" inputmode="decimal" maxlength="12"
                    value="<?= e($formValues['usd_price'] ?? ($usd === null ? '' : draftPriceLabel($usd))) ?>" required></label>
                <?php if ($isSubscription): ?>
                    <?php $cycleFields(); ?>
                <?php endif ?>
            </div>
            <?php if (!$isSubscription && !$new && ($addonTypeSelectable || $addonType === 'storage')):
                $cadence = adminAddonCadenceModel($productId, 'storage', $cycle);
                if (in_array($cadence['state'], ['conflict', 'unavailable'], true)): ?>
                    <p class="form-error" role="alert" tabindex="-1" data-addon-cadence-error
                        <?= $addonType !== 'storage' ? 'hidden' : '' ?>><?= e($cadence['message']) ?></p>
                <?php endif ?>
            <?php endif ?>
            <?php if ($isSubscription && $new): ?>
            <fieldset data-plan-terms>
                <legend>Plan capabilities</legend>
                <?php foreach (ADMIN_PLAN_CAPABILITY_LABELS as $capability => $label): ?>
                    <label><input type="checkbox" name="capabilities[]" value="<?= e($capability) ?>"
                        <?= in_array($capability, $selectedCapabilities, true) ? 'checked' : '' ?>> <?= e($label) ?></label>
                <?php endforeach ?>
            </fieldset>
            <?php endif ?>
        </form>
    </template>
<?php endif ?>
<?php if ($selected): ?>
    <?php require __DIR__ . '/admin-product-details.php'; ?>
<?php else: ?>
<div class="admin-products-tabs" data-admin-products-tabs data-active-channel="<?= e($initialTab) ?>">
    <?php foreach ($catalogTabs as $tab => $channel): ?>
    <template data-admin-products-channel="<?= e($tab) ?>" data-label="<?= e($channel['label']) ?>">
        <section class="admin-product-list" data-catalog-url="<?= e($path . '&catalog=1&kind=' . $channel['kind']) ?>">
            <div class="admin-product-list-filters">
                <label>Search products<input type="search" class="ui-input" data-product-search maxlength="100" placeholder="Product name"></label>
                <label>Status<select class="ui-input" data-product-status aria-label="Product status">
                    <option value="">All statuses</option>
                    <?php foreach ($statuses as $value => $label): ?>
                        <option value="<?= e($value) ?>"><?= e($label) ?></option>
                    <?php endforeach ?>
                </select></label>
            </div>
            <div class="admin-product-list-scroll" data-product-scroll tabindex="0" role="region"
                aria-label="<?= e($channel['label']) ?>">
                <div data-product-cards></div>
            </div>
            <div class="admin-product-list-footer">
                <p role="status" data-product-feedback></p>
                <button class="ui-button" type="button" data-product-more hidden>Load more</button>
                <button class="ui-button" type="button" data-product-retry hidden>Retry</button>
            </div>
        </section>
    </template>
    <?php endforeach ?>
    <template data-admin-products-channel="marketplace" data-label="Marketplace">
        <p class="admin-products-empty">No Marketplace offers are published.</p>
    </template>
</div>
<?php endif ?>
