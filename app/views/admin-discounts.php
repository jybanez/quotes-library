<?php
$page = $adminPage;
$url = $page['url'];
$record = $page['selected'] ?? [];
$duplicate = $page['duplicate'];
$complimentary = $page['complimentary'];
$archived = (bool) ($record['archived'] ?? false) && !$duplicate;
$offerIds = json_decode($record['offer_ids'] ?? '[]',true,flags:JSON_THROW_ON_ERROR);
$memberIds = json_decode($record['member_ids'] ?? '[]',true,flags:JSON_THROW_ON_ERROR);
$editUrl = $url . (isset($record['id']) ? '&campaign='.$record['id'].($duplicate ? '&duplicate=1' : '')
    : ($complimentary ? '&type=complimentary' : ''));
?>
<section class="admin-shell">
    <h1>Discounts</h1>
    <?php if ($page['notice'] !== null): ?><p role="status"><?= e($page['notice']) ?></p><?php endif ?>
    <?php if ($page['error'] !== null): ?><p role="alert"><?= e($page['error']) ?></p><?php endif ?>
    <p><a href="<?= e($url) ?>">Create Paddle discount</a>
        · <a href="<?= e($url . '&type=complimentary') ?>">Create complimentary access</a></p>
    <?php if ($page['campaigns']): ?>
    <table class="admin-table">
        <thead><tr><th scope="col">Campaign</th><th scope="col">Type</th><th scope="col">Code</th><th scope="col">Status</th><th scope="col">Redemptions</th></tr></thead>
        <tbody>
        <?php foreach ($page['campaigns'] as $campaign):
            $now = gmdate('Y-m-d H:i:s');
            $status = match (true) {
                (bool) $campaign['archived'] => 'Archived',
                $campaign['starts_at'] > $now => 'Scheduled',
                $campaign['expires_at'] !== null && $campaign['expires_at'] <= $now => 'Expired',
                default => 'In date range',
            };
        ?>
        <tr><th scope="row"><a href="<?= e($url.'&campaign='.$campaign['id']) ?>"><?= e($campaign['label']) ?></a></th>
            <td><?= $campaign['campaign_type'] === 'complimentary' ? 'Complimentary access' : 'Paddle discount' ?></td>
            <td><?= e($campaign['code']) ?></td><td><?= e($status) ?></td>
            <td><?= (int) ($campaign['campaign_type'] === 'complimentary' ? $campaign['complimentary_uses']
                : ($campaign['eligibility'] === 'anyone' ? $campaign['provider_uses'] : $campaign['restricted_uses'])) ?></td></tr>
        <?php endforeach ?>
        </tbody>
    </table>
    <?php endif ?>
    <?php if (!$archived): ?>
    <form class="office-form" method="post" action="<?= e($editUrl) ?>">
        <h2><?= $duplicate ? 'Duplicate' : ($record ? 'Edit' : 'Create') ?> <?= $complimentary ? 'complimentary access' : 'Paddle discount' ?></h2>
        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
        <input type="hidden" name="intent" value="save">
        <input type="hidden" name="version" value="<?= (int) ($record['version'] ?? 0) ?>">
        <label>Campaign name<input name="label" required maxlength="120" value="<?= e($record['label'] ?? '') ?>"></label>
        <label>Code<input name="code" required pattern="[A-Za-z0-9]{1,32}" maxlength="32" value="<?= e($duplicate ? '' : ($record['code'] ?? '')) ?>"></label>
        <?php if ($complimentary): ?>
            <label>Access plan<select name="access_plan" required>
                <option value="">Choose a plan</option>
                <?php foreach (complimentaryPlans() as $id => $plan): ?>
                    <option value="<?= e((string) $id) ?>"<?= (string) ($record['access_plan_id'] ?? '') === (string) $id ? ' selected' : '' ?>><?= e($plan['label']) ?></option>
                <?php endforeach ?>
            </select></label>
            <label>Access duration in months<input name="access_months" type="number" min="1" max="120" required
                value="<?= e((string) ($record['access_months'] ?? 12)) ?>"></label>
            <p>Access starts when the member claims it. Changes affect future claims.</p>
        <?php else: ?>
        <label>Discount type<select name="kind">
            <option value="percentage">Percentage</option>
            <option value="flat"<?= ($record['kind'] ?? '') === 'flat' ? ' selected' : '' ?>>Fixed amount</option>
        </select></label>
        <label>Amount<input name="amount" required maxlength="16" inputmode="decimal" value="<?= e($record['amount'] ?? '') ?>"></label>
        <label>Fixed amount currency<input name="currency" maxlength="3" placeholder="USD" value="<?= e($record['currency'] ?? '') ?>"></label>
        <p>Enter fixed amounts in the smallest unit of the selected currency.</p>
        <fieldset>
            <legend>Eligible offers</legend>
            <?php foreach ($page['available'] as $offer): ?>
                <label class="admin-check"><input type="checkbox" name="offers[]" value="<?= (int) $offer['offer_id'] ?>"
                    <?= in_array((int) $offer['offer_id'],$offerIds,true) ? 'checked' : '' ?>>
                    <?= e($offer['label'].' · '.$offer['currency'].' · offer '.$offer['offer_id']) ?></label>
            <?php endforeach ?>
        </fieldset>
        <label class="admin-check"><input type="checkbox" name="recurring" value="1" <?= !empty($record['recurring']) ? 'checked' : '' ?>>Recurring discount</label>
        <label>Maximum billing intervals<input name="intervals" type="number" min="1" max="120" value="<?= e((string)($record['recurring_intervals'] ?? '')) ?>"></label>
        <?php endif ?>
        <label><?= $complimentary ? 'Claims open' : 'Starts at' ?> (UTC)<input name="starts_at" type="datetime-local" required value="<?= e(str_replace(' ','T',substr($record['starts_at'] ?? '',0,16))) ?>"></label>
        <label><?= $complimentary ? 'Claims close' : 'Expires at' ?> (UTC)<input name="expires_at" type="datetime-local" value="<?= e(str_replace(' ','T',substr($record['expires_at'] ?? '',0,16))) ?>"></label>
        <label>Redemption limit<input name="usage_limit" type="number" min="1" value="<?= e((string)($record['usage_limit'] ?? '')) ?>"></label>
        <label>Eligibility<select name="eligibility">
            <?php foreach (['anyone'=>'Anyone','first_paid'=>'First-time paid subscribers','selected'=>'Selected members'] as $key=>$label): ?>
                <option value="<?= e($key) ?>"<?= ($record['eligibility'] ?? 'anyone') === $key ? ' selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach ?>
        </select></label>
        <label>Selected member IDs<textarea name="members" maxlength="8000"><?= e(implode(', ',$memberIds)) ?></textarea></label>
        <button type="submit" class="ui-button ui-button-primary">Save campaign</button>
    </form>
    <?php endif ?>
    <?php if ($record && !$duplicate): ?>
        <p><a href="<?= e($url.'&campaign='.$record['id'].'&duplicate=1') ?>">Duplicate campaign</a></p>
        <?php if ($complimentary): ?>
            <p>Send eligible members to <a href="/complimentary/">Claim complimentary access</a> with the campaign code.</p>
        <?php else: ?>
        <h2>Paddle mappings</h2>
        <?php if ($record['eligibility'] === 'anyone'): ?>
            <p>Publish a public code once the campaign starts. Paddle enforces expiry and reports public redemptions when the mapping is verified.</p>
        <?php else: ?>
            <p>Members enter the code in Quotes. The Paddle discount is private and is applied to their verified checkout.</p>
        <?php endif ?>
        <?php foreach (['sandbox'=>'Sandbox','live'=>'Live'] as $env=>$label):
            $mapping = $page['mappings'][$env] ?? [];
            $state = match (true) {
                !$mapping => 'Unmapped',
                $mapping['provider_state'] === 'archived' => 'Archived',
                (int)$mapping['verified_version'] === (int)$record['version'] => 'Verified',
                default => 'Needs verification',
            };
        ?>
            <h3><?= e($label) ?></h3>
            <p><?= e($state) ?><?php if ($mapping): ?> · <?= (int)$mapping['times_used'] ?> Paddle redemptions at last verification<?php endif ?></p>
            <?php if (!$archived): ?>
                <form method="post" class="office-form" action="<?= e($editUrl) ?>">
                    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                    <input type="hidden" name="version" value="<?= (int)$record['version'] ?>">
                    <input type="hidden" name="environment" value="<?= e($env) ?>">
                    <label>Paddle discount ID<input name="discount_id" maxlength="30" value="<?= e($mapping['discount_id'] ?? '') ?>" <?= $mapping ? 'readonly' : '' ?>></label>
                    <button type="submit" class="ui-button" name="intent" value="verify">Verify mapping</button>
                    <?php if ($env === 'sandbox' || (databaseConfig()['paddle_discount_live_writes'] ?? false) === true): ?>
                        <button type="submit" class="ui-button" name="intent" value="publish"><?= $mapping ? 'Sync' : 'Publish in' ?> <?= e($label) ?></button>
                    <?php endif ?>
                </form>
            <?php endif ?>
        <?php endforeach ?>
        <?php endif ?>
        <?php if (!$archived): ?>
        <form method="post" action="<?= e($editUrl) ?>">
            <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
            <input type="hidden" name="version" value="<?= (int)$record['version'] ?>">
            <button type="submit" class="ui-button ui-button-danger" name="intent" value="archive">Archive campaign</button>
        </form>
        <?php endif ?>
    <?php endif ?>
</section>
