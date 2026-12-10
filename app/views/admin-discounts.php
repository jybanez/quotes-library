<?php
$page = $adminPage;
$url = $page['url'];
$record = $page['selected'] ?? [];
$duplicate = $page['duplicate'];
$complimentary = $page['complimentary'];
$archived = (bool) ($record['archived'] ?? false) && !$duplicate;
$offerIds = json_decode($record['offer_ids'] ?? '[]',true,flags:JSON_THROW_ON_ERROR);
$memberIds = json_decode($record['member_ids'] ?? '[]',true,flags:JSON_THROW_ON_ERROR);
$detailUrl = $record ? $url . '&campaign=' . $record['id'] : null;
$editUrl = $detailUrl === null ? $url . '&new=1' . ($complimentary ? '&type=complimentary' : '') : $detailUrl . ($duplicate ? '&duplicate=1' : '&edit=1');
$showEditor = !$archived && ($page['new'] || $page['edit'] || $duplicate);
$editorTitle = $duplicate ? 'Duplicate campaign' : ($record ? $record['label'] : ($complimentary ? 'New complimentary campaign' : 'New campaign'));
$recurring = !empty($record['recurring']);
if ($record && !$duplicate):
    require __DIR__ . '/admin-discount-details.php';
else:
$statuses = ['' => 'All statuses', 'scheduled' => 'Scheduled', 'in-range' => 'In date range',
    'expired' => 'Expired', 'archived' => 'Archived'];
$now = gmdate('Y-m-d H:i:s');
$term = mb_strtolower($page['term']);
$campaigns = [];
foreach ($page['campaigns'] as $campaign) {
    $status = match (true) {
        (bool) $campaign['archived'] => 'archived',
        $campaign['starts_at'] > $now => 'scheduled',
        $campaign['expires_at'] !== null && $campaign['expires_at'] <= $now => 'expired',
        default => 'in-range',
    };
    if (($page['statusFilter'] === '' || $page['statusFilter'] === $status)
        && ($term === '' || str_contains(mb_strtolower($campaign['label']), $term)
            || str_contains(mb_strtolower($campaign['code']), $term))) {
        $campaigns[] = $campaign + ['display_status' => $statuses[$status]];
    }
}
?>
<section class="intro admin-products-title">
    <h1>Discounts</h1>
    <div class="admin-product-actions">
        <a class="ui-button ui-button-primary" data-admin-open aria-haspopup="dialog" href="<?= e($url . '&new=1') ?>">New campaign</a>
        <a class="ui-button" data-admin-open aria-haspopup="dialog" href="<?= e($url . '&new=1&type=complimentary') ?>">New complimentary campaign</a>
    </div>
</section>
<section class="ui-tabpanel admin-discounts-list" aria-label="Discount campaigns">
    <div class="admin-product-list">
        <form class="admin-product-list-filters admin-record-filters" method="get" action="/dashboard/">
            <input type="hidden" name="section" value="admin-discounts">
            <label>Search campaigns<input class="ui-input" type="search" name="q" maxlength="120"
                value="<?= e($page['term']) ?>" placeholder="Campaign name or code"></label>
            <label>Status<select class="ui-input" name="status">
                <?php foreach ($statuses as $value => $label): ?>
                    <option value="<?= e($value) ?>"<?= $value === $page['statusFilter'] ? ' selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach ?>
            </select></label>
            <button class="ui-button" type="submit">Search</button>
        </form>
        <div class="admin-product-list-scroll" tabindex="0" role="region" aria-label="Matching campaigns">
            <?php if (!$campaigns): ?><p>No matching campaigns.</p><?php endif ?>
            <ul class="admin-record-cards">
                <?php foreach ($campaigns as $campaign): ?>
                    <?php $redemptions = (int) ($campaign['campaign_type'] === 'complimentary' ? $campaign['complimentary_uses'] : ($campaign['eligibility'] === 'anyone' ? $campaign['provider_uses'] : $campaign['restricted_uses'])); ?>
                    <li><a class="admin-product-card-details admin-record-card admin-discount-card"
                        href="<?= e($url . '&campaign=' . $campaign['id']) ?>">
                        <span class="admin-product-card-name"><?= e($campaign['label']) ?><small><?= e($campaign['code']) ?></small></span>
                        <span class="admin-product-card-status"><?= e($campaign['display_status']) ?></span>
                        <span class="admin-product-card-status"><?= $redemptions ?> <?= $redemptions === 1 ? 'redemption' : 'redemptions' ?></span>
                    </a></li>
                <?php endforeach ?>
            </ul>
        </div>
    </div>
</section>
<?php endif ?>
<?php if ($showEditor): ?>
<template data-admin-editor data-title="<?= e($editorTitle) ?>" data-save-label="Save campaign" data-size="lg">
    <?php if ($page['error'] !== null): ?><p class="form-error" role="alert"><?= e($page['error']) ?></p><?php endif ?>
    <form class="office-form" method="post" action="<?= e($editUrl) ?>" data-admin-discount-save>
        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
        <input type="hidden" name="intent" value="save">
        <input type="hidden" name="version" value="<?= (int) ($record['version'] ?? 0) ?>">
        <div class="admin-discount-fields admin-discount-fields--identity">
            <label>Campaign name<input name="label" required maxlength="120" value="<?= e($record['label'] ?? '') ?>"></label>
            <label>Code<input name="code" required pattern="[A-Za-z0-9]{1,32}" maxlength="32" value="<?= e($duplicate ? '' : ($record['code'] ?? '')) ?>"></label>
        </div>
        <?php if ($complimentary): ?>
            <label>Access duration in months<input name="access_months" type="number" min="1" max="120" required
                value="<?= e((string) ($record['access_months'] ?? 12)) ?>"></label>
            <p>Access starts when the member claims it. Changes affect future claims.</p>
        <?php else: ?>
        <div class="admin-discount-fields admin-discount-fields--three">
            <label>Discount type<select name="kind">
                <option value="percentage">Percentage</option>
                <option value="flat"<?= ($record['kind'] ?? '') === 'flat' ? ' selected' : '' ?>>Fixed amount</option>
            </select></label>
            <label>Fixed amount currency<input name="currency" maxlength="3" placeholder="USD" value="<?= e($record['currency'] ?? '') ?>"></label>
            <label>Amount<input name="amount" required maxlength="16" inputmode="decimal" value="<?= e($record['amount'] ?? '') ?>"></label>
        </div>
        <p>Enter fixed amounts in the smallest unit of the selected currency.</p>
        <div class="admin-discount-fields admin-discount-fields--occurrence">
            <label>Occurrence<select name="recurring" data-discount-occurrence>
                <option value="0"<?= $recurring ? '' : ' selected' ?>>One-time</option>
                <option value="1"<?= $recurring ? ' selected' : '' ?>>Recurring</option>
            </select></label>
            <label<?= $recurring ? '' : ' hidden' ?>>Maximum billing intervals
                <input name="intervals" type="number" min="1" max="120" aria-describedby="discount-intervals-hint"
                    value="<?= e((string) ($record['recurring_intervals'] ?? '')) ?>"<?= $recurring ? '' : ' disabled' ?>>
                <small id="discount-intervals-hint">Leave blank to apply to every renewal.</small>
            </label>
        </div>
        <?php endif ?>
        <div class="admin-discount-fields">
            <label>Starts at (UTC)<input name="starts_at" type="datetime-local" required value="<?= e(str_replace(' ','T',substr($record['starts_at'] ?? '',0,16))) ?>"></label>
            <label>Expires at (UTC)<input name="expires_at" type="datetime-local" value="<?= e(str_replace(' ','T',substr($record['expires_at'] ?? '',0,16))) ?>"></label>
        </div>
        <div class="admin-discount-fields">
            <label>Redemption limit<input name="usage_limit" type="number" min="1" value="<?= e((string)($record['usage_limit'] ?? '')) ?>"></label>
            <label>Eligibility<select name="eligibility">
                <?php foreach (['anyone'=>'Anyone','first_paid'=>'First-time paid subscribers','selected'=>'Selected members'] as $key=>$label): ?>
                    <option value="<?= e($key) ?>"<?= ($record['eligibility'] ?? 'anyone') === $key ? ' selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach ?>
            </select></label>
        </div>
    </form>
</template>
<?php endif ?>
