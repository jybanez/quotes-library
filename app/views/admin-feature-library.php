<?php
declare(strict_types=1);

['path' => $path, 'editor' => $editor, 'key' => $key, 'categoryKey' => $categoryKey,
    'featureCategories' => $featureCategories, 'references' => $references,
    'selected' => $selected, 'notice' => $notice, 'error' => $error] = $adminPage;
$categoryUrl = static fn(string $itemKey): string => $path . ($itemKey === '' ? '' : '&category=' . rawurlencode($itemKey));
$selectedPath = $categoryUrl($categoryKey);
$editUrl = static fn(string $type, string $itemKey = ''): string => $selectedPath . '&editor=' . $type
    . ($itemKey === '' ? '' : '&key=' . rawurlencode($itemKey));
$activeCategories = array_filter($featureCategories, static fn(array $item): bool => $item['retired_at'] === null);
$categoryReferences = array_filter($references, static fn(array $item): bool => $item['category_key'] === $categoryKey);
$scopes = [
    'categories' => ['Categories', 'New Category', 'category', $featureCategories, true],
    'references' => ['Feature References', 'New Feature Reference', 'reference', $categoryReferences, isset($activeCategories[$categoryKey])],
];
$referenceFragment ??= false;
if ($referenceFragment) {
    unset($scopes['categories']);
}
$renderRow = static function (string $type, string $itemKey, array $item) use ($categoryKey, $categoryUrl, $editUrl): void {
    $retired = $item['retired_at'] !== null;
    $category = $type === 'category';
    $editLabel = 'Edit ' . $item['label'];
    $deleteLabel = 'Delete ' . $item['label']; ?>
    <div class="feature-row<?= $category ? ' feature-category-row' : '' ?>">
        <div class="feature-row-text">
            <?php if ($category): ?>
                <a class="feature-category-label" href="<?= e($categoryUrl($itemKey)) ?>"<?= $itemKey === $categoryKey ? ' aria-current="true"' : '' ?>><?= e($item['label']) ?></a>
            <?php else: ?>
                <a data-admin-open class="feature-reference-label" href="<?= e($editUrl($type, $itemKey)) ?>"><?= e($item['label']) ?></a>
            <?php endif ?>
        </div>
        <?php if ($category || $retired): ?>
            <div class="feature-item-actions">
                <?php if ($category): ?>
                    <a data-admin-open data-feature-icon="actions.edit"
                        class="ui-button ui-button-borderless ui-button-icon" href="<?= e($editUrl($type, $itemKey)) ?>"
                        aria-label="<?= e($editLabel) ?>" title="<?= e($editLabel) ?>"></a>
                <?php endif ?>
                <?php if ($retired): ?>
                    <button type="button" class="ui-button ui-button-borderless ui-button-icon"
                        data-feature-icon="actions.close" data-delete-feature="<?= e($type) ?>"
                        data-item-key="<?= e($itemKey) ?>" data-item-version="<?= (int) $item['version'] ?>"
                        data-item-label="<?= e($item['label']) ?>"
                        aria-label="<?= e($deleteLabel) ?>" title="<?= e($deleteLabel) ?>"></button>
                <?php endif ?>
            </div>
        <?php endif ?>
    </div>
<?php };
?>
<?php if (!$referenceFragment): ?>
<div class="feature-library" data-feature-library data-category="<?= e($categoryKey) ?>" data-library-url="<?= e($selectedPath) ?>">
    <section class="intro feature-library-title">
        <h1>Feature Library</h1>
    </section>
    <?php if ($notice): ?><p class="feature-library-message" role="status"><?= e($notice) ?></p><?php endif ?>
    <?php if ($error): ?><p class="form-error feature-library-message" role="alert"><?= e($error) ?></p><?php endif ?>
    <p class="form-error feature-library-message" data-feature-init-error role="alert" hidden></p>
    <div class="feature-splitter-host" data-feature-splitter></div>
<?php endif ?>

    <?php foreach ($scopes as $scope => [$heading, $button, $type, $items, $canCreate]):
        $active = array_filter($items, static fn(array $item): bool => $item['retired_at'] === null);
        $retired = array_diff_key($items, $active);
        $model = [];
        foreach ($active as $itemKey => $item) {
            $model[] = ['id' => $itemKey, 'label' => $item['label'], 'version' => (int) $item['version']];
        }
    ?>
        <section class="feature-pane" data-feature-pane="<?= e($scope) ?>" aria-labelledby="feature-<?= e($scope) ?>-heading">
            <header class="feature-pane-heading">
                <h2 id="feature-<?= e($scope) ?>-heading"><?= e($heading) ?></h2>
                <?php if ($canCreate): ?><a class="ui-button ui-button-primary" data-admin-open href="<?= e($editUrl($type)) ?>"><?= e($button) ?></a><?php endif ?>
            </header>
            <?php if ($scope === 'references' && !$referenceFragment): ?>
                <div class="feature-pane-feedback" data-feature-navigation-error hidden>
                    <span class="form-error" role="alert"></span>
                    <button type="button" class="ui-button">Retry</button>
                </div>
            <?php endif ?>
            <p class="feature-pane-feedback" data-feature-feedback role="status" hidden></p>
            <div class="feature-list-scroll" tabindex="0" role="region" aria-label="<?= e($heading) ?> list">
                <div data-feature-reorder data-items="<?= e(jsonValue($model)) ?>"></div>
                <?php if ($retired): ?>
                    <h3 class="feature-retired-heading">Retired</h3>
                    <ul class="feature-retired-list">
                        <?php foreach ($retired as $itemKey => $item): ?>
                            <li><?php $renderRow($type, $itemKey, $item); ?></li>
                        <?php endforeach ?>
                    </ul>
                <?php endif ?>
            </div>
            <?php foreach ($active as $itemKey => $item): ?>
                <template data-feature-row="<?= e($itemKey) ?>"><?php $renderRow($type, $itemKey, $item); ?></template>
            <?php endforeach ?>
        </section>
    <?php endforeach ?>
<?php if (!$referenceFragment): ?></div><?php endif ?>

<?php if ($editor !== ''): ?>
    <?php $isCategory = $editor === 'category'; ?>
    <template data-admin-editor data-title="<?= e($selected['label'] ?? ($isCategory ? 'New category' : 'New feature reference')) ?>" data-save-label="Save">
        <form method="post" class="office-form" action="<?= e($editUrl($editor, $key)) ?>">
            <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
            <input type="hidden" name="version" value="<?= (int) ($selected['version'] ?? 0) ?>">
            <label>Label<input name="label" maxlength="<?= $isCategory ? 100 : 160 ?>" value="<?= e($selected['label'] ?? '') ?>" required></label>
            <?php if (!$isCategory):
                $currentGroup = $selected['category_key'] ?? $adminPage['categoryKey'];
                $retiredGroup = isset($featureCategories[$currentGroup]) && !isset($activeCategories[$currentGroup]);
            ?>
                <label>Description<textarea name="description" aria-label="Description" rows="3" maxlength="1000"><?= e($selected['description'] ?? '') ?></textarea></label>
                <label>Category
                    <select name="category" aria-label="Category" required>
                        <option value="">Choose a category</option>
                        <?php if ($selected !== null && $retiredGroup): ?>
                            <option value="<?= e($currentGroup) ?>" selected><?= e($featureCategories[$currentGroup]['label']) ?> (Retired)</option>
                        <?php endif ?>
                        <?php foreach ($activeCategories as $categoryKey => $category): ?>
                            <option value="<?= e($categoryKey) ?>" <?= $currentGroup === $categoryKey ? 'selected' : '' ?>>
                                <?= e($category['label']) ?>
                            </option>
                        <?php endforeach ?>
                    </select>
                </label>
                <label>Linked capability
                    <select name="capability" aria-label="Linked capability">
                        <option value="">None</option>
                        <?php foreach (QUOTES_FEATURE_CAPABILITIES as $capability => $label): ?>
                            <option value="<?= e($capability) ?>" <?= ($selected['capability'] ?? '') === $capability ? 'selected' : '' ?>>
                                <?= e($label) ?>
                            </option>
                        <?php endforeach ?>
                    </select>
                </label>
            <?php endif ?>
            <?php $isRetired = ($selected['retired_at'] ?? null) !== null; ?>
            <label>Status
                <select name="status" aria-label="Status">
                    <option value="active" <?= !$isRetired ? 'selected' : '' ?>>Active</option>
                    <option value="retired" <?= $isRetired ? 'selected' : '' ?>>Retired</option>
                </select>
            </label>
        </form>
    </template>
<?php endif ?>
