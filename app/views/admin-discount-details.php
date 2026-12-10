<?php
$selectedMembers = $record['eligibility'] === 'selected';
$targetingLocked = $archived || in_array('creating', array_column($page['mappings'], 'provider_state'), true);
$needsTargeting = !$offerIds || ($selectedMembers && !$memberIds);
$plans = $complimentary ? complimentaryPlans() : [];
$selectedPlans = $complimentary ? complimentaryCampaignPlans($record, $plans) : [];
$missingPlan = $complimentary && !$selectedPlans;
$missingMembers = $selectedMembers && !$memberIds;
$discountFacts = $complimentary ? [
    'Campaign type' => 'Complimentary access',
    'Access duration' => $record['access_months'] . ' months',
] : [
    'Amount' => $record['kind'] === 'percentage' ? $record['amount'] . '%' : commerceMoneyLabel($record['currency'], $record['amount']),
    'Occurrence' => $recurring ? 'Recurring' : 'One-time',
];
if ($complimentary && $archived) {
    $discountFacts['Status'] = 'Archived';
}
if ($recurring) {
    $discountFacts['Maximum billing intervals'] = $record['recurring_intervals'] ?? 'Every renewal';
}
$discountFacts += [
    'Starts at (UTC)' => $record['starts_at'],
    'Expires at (UTC)' => $record['expires_at'] ?? 'No expiry',
    'Redemption limit' => $record['usage_limit'] ?? 'Unlimited',
    'Eligibility' => match ($record['eligibility']) {
        'selected' => 'Selected members',
        'first_paid' => 'First-time paid subscribers',
        default => 'Anyone',
    },
];
?>
<p class="admin-discount-back"><a href="<?= e($url) ?>">‹ All discounts</a></p>
<section class="intro admin-products-title">
    <div><h1><?= e($record['label']) ?></h1><p><?= e($record['code']) ?></p></div>
    <div class="admin-product-actions">
        <?php if (!$archived): ?>
            <a class="ui-button ui-button-primary" data-admin-open aria-haspopup="dialog" href="<?= e($editUrl) ?>">Edit campaign</a>
        <?php endif ?>
        <a class="ui-button" data-admin-open aria-haspopup="dialog" href="<?= e($detailUrl . '&duplicate=1') ?>">Duplicate campaign</a>
        <?php if (!$targetingLocked): ?>
            <button type="submit" form="discount-targeting" class="ui-button" name="intent" value="targets">Save targeting</button>
        <?php endif ?>
    </div>
</section>
<?php
$detailsError = $showEditor ? null : $page['error'];
$feedback = array_filter([$page['notice'], $page['syncError'], $detailsError]);
?>
<?php if ($feedback): ?>
    <template data-admin-discount-feedback data-title="<?= $page['syncError'] !== null ? 'Paddle sync incomplete' : 'Discount campaign' ?>"
        data-variant="<?= $page['syncError'] !== null || $detailsError !== null ? 'danger' : 'success' ?>"><?= e(implode("\n\n", $feedback)) ?></template>
<?php endif ?>
<?php if (!$targetingLocked): ?>
    <form id="discount-targeting" method="post" action="<?= e($detailUrl) ?>">
        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
        <input type="hidden" name="version" value="<?= (int) $record['version'] ?>">
        <?php if ($selectedMembers): ?>
            <input type="hidden" name="members" value="<?= e(implode(', ', $memberIds)) ?>" data-discount-member-selection>
        <?php endif ?>
    </form>
<?php endif ?>
<div class="admin-discount-splitter" data-admin-discount-splitter>
<section class="admin-discount-pane" data-discount-details-pane tabindex="0" aria-labelledby="discount-details-heading">
    <section class="panel">
        <h2 id="discount-details-heading">Campaign details</h2>
        <dl class="admin-settings-list admin-product-facts">
            <?php foreach ($discountFacts as $label => $value): ?>
                <dt><?= e($label) ?></dt><dd><?= e((string) $value) ?></dd>
            <?php endforeach ?>
        </dl>
    </section>
<?php if ($complimentary): ?>
    <?php if (!$archived): ?>
        <section class="panel">
            <?php if ($missingPlan && $missingMembers): ?>
                <p>Choose an access plan and add eligible members before sharing the campaign code.</p>
            <?php elseif ($missingPlan): ?>
                <p>Choose an access plan before sharing the campaign code.</p>
            <?php elseif ($missingMembers): ?>
                <p>Add eligible members before sharing the campaign code.</p>
            <?php else: ?>
                <p>Send eligible members to <a href="/pricing/?claim=1">Claim complimentary access</a> with the campaign code.</p>
            <?php endif ?>
        </section>
    <?php endif ?>
<?php else: ?>
<section class="panel" aria-labelledby="discount-paddle-mappings">
    <h2 id="discount-paddle-mappings">Paddle mappings</h2>
    <?php if (!$archived): ?><p>Campaign saves sync with Paddle <?= e(ucfirst($page['mode'])) ?>, the mode selected in Admin Billing.</p><?php endif ?>
    <?php if ($needsTargeting && !$archived): ?>
        <p>Save campaign targeting to sync this discount.</p>
    <?php elseif ($record['eligibility'] === 'anyone'): ?>
        <p>Save or sync the public code once the campaign starts. Paddle enforces expiry and reports public redemptions when the mapping is verified.</p>
    <?php else: ?>
        <p>Members enter the code in Quotes. The Paddle discount is private and is applied to their verified checkout.</p>
    <?php endif ?>
    <div class="admin-paddle-environments">
        <?php foreach (['sandbox' => 'Sandbox', 'live' => 'Live'] as $env => $label):
            $mapping = $page['mappings'][$env] ?? [];
            $linked = isset($mapping['discount_id']);
            $pending = ($mapping['provider_state'] ?? null) === 'creating';
            $state = match (true) {
                $pending => 'Creation unconfirmed',
                ($mapping['provider_state'] ?? null) === 'rejected' => 'Sync failed',
                !$mapping => 'Unmapped',
                $mapping['provider_state'] === 'archived' => 'Archived',
                (int) $mapping['verified_version'] === (int) $record['version'] => 'Verified',
                default => 'Needs verification',
            };
        ?>
            <section>
                <h3><?= e($label) ?></h3>
                <p><?= e($state) ?><?php if ($linked): ?> · <?= (int) $mapping['times_used'] ?> Paddle redemptions at last verification<?php endif ?></p>
                <?php if ($archived): ?>
                    <?php if ($linked): ?><p><?= e($mapping['discount_id']) ?></p><?php endif ?>
                <?php else: ?>
                    <form method="post" class="office-form" action="<?= e($detailUrl) ?>">
                        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                        <input type="hidden" name="version" value="<?= (int) $record['version'] ?>">
                        <input type="hidden" name="environment" value="<?= e($env) ?>">
                        <label>Paddle Discount ID<input name="discount_id" maxlength="30"
                            value="<?= e($mapping['discount_id'] ?? '') ?>"<?= $linked ? ' readonly' : '' ?>></label>
                        <button type="submit" class="ui-button" name="intent" value="verify"<?= $needsTargeting ? ' disabled' : '' ?>>Verify mapping</button>
                        <?php if ($env === $page['mode'] && !$pending): ?>
                            <button type="submit" class="ui-button" name="intent" value="publish"<?= $needsTargeting ? ' disabled' : '' ?>>Sync <?= e($label) ?></button>
                        <?php endif ?>
                    </form>
                <?php endif ?>
            </section>
        <?php endforeach ?>
    </div>
</section>
<?php endif ?>
<?php if (!$archived): ?>
    <form class="panel" method="post" action="<?= e($detailUrl) ?>">
        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
        <input type="hidden" name="version" value="<?= (int) $record['version'] ?>">
        <button type="submit" class="ui-button ui-button-danger" name="intent" value="archive">Archive campaign</button>
    </form>
<?php endif ?>
</section>
<section class="admin-discount-pane panel" data-discount-offers-pane tabindex="0" aria-labelledby="discount-offers-heading">
    <h2 id="discount-offers-heading"><?= $complimentary ? 'Eligible plans' : 'Eligible offers' ?></h2>
    <?php if ($targetingLocked && !$archived): ?><p>Verify the unconfirmed Paddle mapping to resume editing targeting.</p><?php endif ?>
    <?php $choices = $complimentary ? $plans : $page['available']; ?>
    <?php if (!$choices): ?><p>No eligible <?= $complimentary ? 'plans' : 'offers' ?> are available.</p><?php endif ?>
    <ul class="admin-plan-toggle-choices admin-discount-offers"<?= $targetingLocked ? ' data-readonly' : '' ?>>
        <?php foreach ($choices as $planId => $offer): ?>
            <?php
            $value = $complimentary ? $planId : (int) $offer['offer_id'];
            $assigned = $complimentary ? isset($selectedPlans[$planId]) : in_array($value, $offerIds, true);
            $label = $complimentary ? $offer['label'] : $offer['label'] . ' · ' . $offer['currency'];
            ?>
            <li data-discount-offer data-label="<?= e($label) ?>"
                data-pressed="<?= $assigned ? 'true' : 'false' ?>">
                <input type="hidden" form="discount-targeting" name="<?= $complimentary ? 'plans[]' : 'offers[]' ?>" value="<?= e((string) $value) ?>"
                    <?= $targetingLocked || !$assigned ? 'disabled' : '' ?>>
                <div data-discount-offer-toggle></div>
            </li>
        <?php endforeach ?>
    </ul>
</section>
<section class="admin-discount-pane panel admin-discount-members" data-discount-members-pane
    data-members-url="<?= e($detailUrl) ?>" data-selected-eligibility="<?= $selectedMembers ? 'true' : 'false' ?>"
    tabindex="0" aria-labelledby="discount-members-heading">
    <h2 id="discount-members-heading">Members &amp; redemptions</h2>
    <?php if (!$complimentary): ?>
    <label class="admin-discount-member-environment">Environment<select class="ui-input" data-discount-members-environment>
        <option value="sandbox">Sandbox</option>
        <option value="live">Live</option>
    </select></label>
    <?php endif ?>
    <?php if ($selectedMembers && !$targetingLocked): ?>
        <button type="button" class="ui-button ui-button-primary admin-discount-member-add" aria-haspopup="dialog" data-discount-add-member>Add Member</button>
        <template data-discount-member-picker>
            <div class="admin-discount-member-picker">
                <form class="admin-discount-member-search">
                    <label>Search members<input class="ui-input" type="search" name="member_query" maxlength="120"
                        placeholder="Name or email"></label>
                    <button class="ui-button" type="submit">Search</button>
                </form>
                <p role="status" data-discount-picker-feedback></p>
                <button type="button" class="ui-button" data-discount-picker-retry hidden>Retry loading members</button>
                <div class="admin-discount-member-directory" data-discount-picker-list></div>
            </div>
        </template>
        <ul class="admin-discount-member-list" data-discount-member-additions aria-label="Unsaved members"></ul>
    <?php endif ?>
    <ul class="admin-discount-member-list" data-discount-member-list aria-label="Campaign members"></ul>
    <p role="status" data-discount-members-feedback></p>
    <button type="button" class="ui-button" data-discount-members-retry hidden>Retry loading members</button>
    <div class="admin-users-sentinel" data-discount-members-sentinel aria-hidden="true"></div>
</section>
</div>
