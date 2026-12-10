<?php
declare(strict_types=1);

require_once $site . '/app/admin-discounts.php';
checkPaddle(discountCampaignMode() === $syncMode, 'Discount sync must read the selected billing mode.');
$syncFields = discountCampaignInput([
    'label'=>'Sync fixture', 'code'=>'SYNC'.$suffix, 'kind'=>'percentage', 'amount'=>'10',
    'starts_at'=>gmdate('Y-m-d\TH:i', time()-120), 'eligibility'=>'first_paid',
], discountCampaignAvailableOffers(), ['offer_ids'=>jsonValue([$syncOfferId])]);
query('INSERT INTO discount_campaigns (label,code,kind,amount,currency,offer_ids,recurring,recurring_intervals,
    starts_at,expires_at,usage_limit,eligibility,member_ids) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)', $syncFields);
$syncId = (int) db()->lastInsertId();
$syncDiscountId = 'dsc_' . str_repeat('s', 26);
$syncCalls = [];
$savedDiscount = [];
$syncProvider = static function (string $environment, string $path, string $method, ?array $fields = null) use (&$syncCalls, &$savedDiscount, $syncDiscountId): array {
    $syncCalls[] = [$environment, $path, $method];
    if ($method !== 'GET') {
        $savedDiscount = ['id'=>$syncDiscountId, 'status'=>'active'] + $fields;
    }
    return $savedDiscount;
};
discountCampaignSync($syncId, discountCampaignMode(), 1, $syncProvider);
query('UPDATE discount_campaigns SET amount=?, version=2 WHERE id=?', ['15', $syncId]);
discountCampaignSync($syncId, discountCampaignMode(), 2, $syncProvider);
query('UPDATE discount_campaigns SET member_ids=?, version=3 WHERE id=?', ['[1]', $syncId]);
discountCampaignSync($syncId, discountCampaignMode(), 3, $syncProvider);
checkPaddle($syncCalls === [[$syncMode, '/discounts', 'POST'], [$syncMode, '/discounts/'.$syncDiscountId, 'GET'],
    [$syncMode, '/discounts/'.$syncDiscountId, 'PATCH'], [$syncMode, '/discounts/'.$syncDiscountId, 'GET']],
    'The chosen environment must update changed terms and verify a member-only save without writing to Paddle.');
$syncMappings = query('SELECT environment,discount_id,verified_version FROM discount_campaign_mappings WHERE campaign_id=?', [$syncId])->fetchAll();
checkPaddle(count($syncMappings) === 1 && $syncMappings[0]['environment'] === $syncMode
    && (int) $syncMappings[0]['verified_version'] === 3, 'Only the selected mapping may be written.');

$syncFields[1] .= 'RETRY';
query('INSERT INTO discount_campaigns (label,code,kind,amount,currency,offer_ids,recurring,recurring_intervals,
    starts_at,expires_at,usage_limit,eligibility,member_ids) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)', $syncFields);
$retrySyncId = (int) db()->lastInsertId();
$attempts = 0;
$timeoutProvider = static function () use (&$attempts): never {
    $attempts++;
    throw new InputError('Provider timeout.', 503);
};
foreach ([503, 409] as $expectedStatus) {
    try {
        discountCampaignSync($retrySyncId, discountCampaignMode(), 1, $timeoutProvider);
        throw new RuntimeException('An unconfirmed create must surface an error.');
    } catch (InputError $error) {
        checkPaddle($error->status === $expectedStatus, 'Unexpected sync recovery status.');
    }
}
checkPaddle($attempts === 1, 'An unconfirmed provider create must not be issued twice.');

query('UPDATE discount_campaigns SET offer_ids=? WHERE id=?', ['[]', $syncId]);
$syncCalls = [];
discountCampaignSync($syncId, discountCampaignMode(), 3, $syncProvider);
checkPaddle(!$syncCalls, 'Incomplete drafts must skip the provider.');
echo 'Paddle ' . $syncMode . " discount sync: create, update, isolation, incomplete draft and timeout recovery passed.\n";
