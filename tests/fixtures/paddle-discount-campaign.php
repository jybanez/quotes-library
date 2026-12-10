<?php
declare(strict_types=1);

require_once $site . '/app/admin-discounts.php';
$email6 = "quotes-campaign-$suffix@example.com";
query("INSERT INTO users (id,email,full_name,role,active) VALUES (6,?, 'Campaign QA','customer',TRUE)",[$email6]);
$offer = sandboxPlanOffer($product);
$code = strtoupper('QA'.$suffix);
$fields = discountCampaignInput([
    'label'=>'Restricted Sandbox QA', 'code'=>$code, 'kind'=>'percentage', 'amount'=>'10',
    'offers'=>[(string)$offer['offer_id']], 'starts_at'=>gmdate('Y-m-d\TH:i',time()-120),
    'expires_at'=>gmdate('Y-m-d\TH:i',time()+7200), 'usage_limit'=>'1',
    'eligibility'=>'selected', 'members'=>'6', 'recurring'=>'1', 'intervals'=>'2',
],discountCampaignAvailableOffers());
query('INSERT INTO discount_campaigns (label,code,kind,amount,currency,offer_ids,recurring,recurring_intervals,
    starts_at,expires_at,usage_limit,eligibility,member_ids) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',$fields);
$campaignId = (int) db()->lastInsertId();
$campaign = query('SELECT * FROM discount_campaigns WHERE id=?',[$campaignId])->fetch();
$expected = discountCampaignProviderFields($campaign,'sandbox');
$discount = $real ? discountCampaignProvider('sandbox','/discounts','POST',$expected)
    : ['id'=>'dsc_'.str_repeat('q',26),'status'=>'active']+$expected;
$discountId = $discount['id'];
checkPaddle(($discount['enabled_for_checkout'] ?? null) === false && array_key_exists('code',$discount) && $discount['code'] === null
    && discountCampaignMatchesProvider($discount,$expected), 'Restricted record must have a disabled checkout toggle and no Paddle code.');
query("INSERT INTO discount_campaign_mappings (campaign_id,environment,discount_id,verified_version,provider_state)
    VALUES (?,'sandbox',?,1,'active')",[$campaignId,$discountId]);
syncCustomerCampaignNotifications(6);
syncCustomerCampaignNotifications(6);
syncCustomerCampaignNotifications(4);
$discountNotices = query("SELECT recipient_id, kind FROM customer_notifications WHERE campaign_id=?", [$campaignId])->fetchAll();
$pricingOffer = customerCampaignOffers(6, $campaignId)[0] ?? null;
checkPaddle(count($discountNotices) === 1 && (int) $discountNotices[0]['recipient_id'] === 6
    && $discountNotices[0]['kind'] === 'discount_campaign' && isset($pricingOffer['eligible_plans'][$product])
    && customerCampaignOffers(4, $campaignId) === [], 'Only eligible members receive the discount notification and its Pricing offer.');
$customer6 = 'ctm_'.str_repeat('q',26);
$draft6 = null;
$posts = 0;
$fixtureTransport = static function ($env,$path,$settings,$body,$timeout,$method) use (&$draft6,&$posts,$email6,$customer6,$discount): array {
    checkPaddle($env === 'sandbox','Sandbox fixture transport must stay in Sandbox.');
    if (str_starts_with($path,'/discounts/')) {
        return [200,['data'=>$discount],0];
    }
    if (str_starts_with($path,'/customers')) {
        $record = ['id'=>$customer6,'status'=>'active','email'=>$email6,'name'=>'Campaign QA'];
        return [200,str_contains($path,'email=') ? ['data'=>[$record],'meta'=>['pagination'=>['has_more'=>false]]] : ['data'=>$record],0];
    }
    if ($method === 'POST') {
        $posts++;
        $draft6 = ['id'=>'txn_'.str_repeat('q',26),'status'=>'draft','origin'=>'api','payments'=>[],'subscription_id'=>null,
            'items'=>[['quantity'=>1,'price'=>['id'=>$body['items'][0]['price_id']]]]]+$body;
        return [201,['data'=>$draft6],0];
    }
    return [200,['data'=>$draft6],0];
};
try {
    try {
        discountCampaignReserve('sandbox',4,$code,(string)$offer['offer_id'],$offer['provider_price'],'USD',$customer6,$settings,$fixtureTransport);
        throw new RuntimeException('An unlisted member was accepted.');
    } catch (InputError $error) {
        checkPaddle($error->status === 422,'Expected an ineligible member denial.');
    }
    try {
        discountCampaignReserve('live',6,$code,(string)$offer['offer_id'],$offer['provider_price'],'USD',$customer6,$settings,$fixtureTransport);
        throw new RuntimeException('A Sandbox mapping was accepted in Live.');
    } catch (InputError $error) {
        checkPaddle($error->status === 422,'Expected environment isolation.');
    }
    $checkout6=paddleIssueCheckout(6,$product,'sandbox',request:$real ? null : $fixtureTransport,discountCode:$code);
    $again=paddleIssueCheckout(6,$product,'sandbox',request:$real ? null : $fixtureTransport,discountCode:$code);
    checkPaddle($checkout6 === $again && ($real || $posts === 1),'Retry must reopen the same checkout draft.');
    $tx = $real ? paddleSandboxRead('transactions',$checkout6['transactionId'],$settings,8000) : $draft6;
    checkPaddle(paddleCheckoutIsUnpaid($tx) && $tx['discount_id'] === $discountId
        && discountCampaignReference($tx) !== null,'The authenticated draft must carry the verified discount.');
    $saved = query("SELECT * FROM discount_campaign_redemptions WHERE campaign_id=? AND environment='sandbox' AND user_id=6",[$campaignId])->fetch();
    checkPaddle($saved['state'] === 'reserved' && $saved['transaction_id'] === $checkout6['transactionId'],
        'Draft reservation must be bound without recording a redemption before payment.');
    if (!$real) {
        $completed = array_replace($tx, ['status' => 'completed', 'updated_at' => '2026-12-10T12:00:00Z']);
        $before = adminDiscountMemberList($campaign, 'sandbox', 0);
        checkPaddle($before['rows'][0]['id'] === '6' && !$before['rows'][0]['redeemed'], 'A reservation is not a redemption.');
        transaction(static fn()=>discountCampaignSettle('sandbox',6,$completed,true));
        transaction(static fn()=>discountCampaignSettle('sandbox',6,$completed,true));
        checkPaddle(query('SELECT state FROM discount_campaign_redemptions WHERE reference=?',[$saved['reference']])->fetchColumn() === 'redeemed',
            'A verified completion must consume its reservation.');
        $members = adminDiscountMemberList($campaign, 'sandbox', 0);
        $liveMembers = adminDiscountMemberList($campaign, 'live', 0);
        checkPaddle($members['rows'][0]['redemptions'] === 1 && str_starts_with($members['rows'][0]['redeemedAt'], '2026-12-10 12:00')
            && !$liveMembers['rows'][0]['redeemed'] && !adminDiscountMemberList($campaign, 'sandbox', 6)['rows'],
            'The member activity must expose one dated Sandbox redemption and retain the separate Live and cursor state.');

        $publicFields = $fields;
        $publicFields[1] .= 'P';
        $publicFields[11] = 'anyone';
        $publicFields[12] = '[]';
        query('INSERT INTO discount_campaigns (label,code,kind,amount,currency,offer_ids,recurring,recurring_intervals,
            starts_at,expires_at,usage_limit,eligibility,member_ids) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)', $publicFields);
        $publicId = (int) db()->lastInsertId();
        $publicDiscountId = 'dsc_' . str_repeat('p', 26);
        query("INSERT INTO discount_campaign_mappings (campaign_id,environment,discount_id,verified_version,provider_state)
            VALUES (?,'sandbox',?,1,'active')", [$publicId, $publicDiscountId]);
        $publicTx = array_replace($completed, ['id'=>'txn_'.str_repeat('p',26), 'discount_id'=>$publicDiscountId, 'custom_data'=>[]]);
        $publicCampaign = ['id'=>$publicId, 'eligibility'=>'anyone'];
        checkPaddle(!adminDiscountMemberList($publicCampaign, 'sandbox', 0)['rows'], 'Public campaigns start with an empty member list.');
        transaction(static fn()=>discountCampaignSettle('sandbox',6,$publicTx,true));
        transaction(static fn()=>discountCampaignSettle('sandbox',6,$publicTx,true));
        checkPaddle(adminDiscountMemberList($publicCampaign, 'sandbox', 0)['rows'][0]['redemptions'] === 1
            && !adminDiscountMemberList($publicCampaign, 'live', 0)['rows'], 'Mapped public completions are idempotent and scoped by environment.');
        $eligibleIds = range(101, 126);
        foreach (range(101, 155) as $eligibleId) {
            query("INSERT INTO users (id,email,full_name,role,active) VALUES (?,?,NULL,'customer',TRUE)",
                [$eligibleId, "picker-member-{$eligibleId}@example.com"]);
        }
        $directory = adminDiscountMemberDirectory('picker-member-', 0);
        $directoryTail = adminDiscountMemberDirectory('picker-member-', (int) $directory['next']);
        checkPaddle(count($directory['rows']) === 50 && $directory['next'] === '150'
            && array_column($directoryTail['rows'], 'id') === ['151','152','153','154','155'] && $directoryTail['next'] === null,
            'The member picker must page search results without gaps.');
        checkPaddle(count(adminDiscountMemberDirectory('', 0)['rows']) === 50
            && !adminDiscountMemberDirectory('quotes-staff@example.com', 0)['rows'],
            'The member picker must load without a search term and exclude staff accounts.');
        $largeCampaign = array_replace($campaign, ['member_ids'=>jsonValue($eligibleIds)]);
        $firstPage = adminDiscountMemberList($largeCampaign, 'live', 0);
        $lastPage = adminDiscountMemberList($largeCampaign, 'live', (int) $firstPage['next']);
        checkPaddle(count($firstPage['rows']) === 25 && $firstPage['next'] === '125'
            && array_column($lastPage['rows'], 'id') === ['126'] && $lastPage['next'] === null,
            'The selected-member list must return distinct members in cursor batches before any redemption.');
        query('UPDATE discount_campaigns SET expires_at=UTC_TIMESTAMP() - INTERVAL 1 MINUTE WHERE id=?',[$campaignId]);
        try {
            discountCampaignReserve('sandbox',6,$code,(string)$offer['offer_id'],$offer['provider_price'],'USD',$customer6,$settings,$fixtureTransport);
            throw new RuntimeException('An expired campaign was accepted.');
        } catch (InputError $error) {
            checkPaddle($error->status === 422,'Expected expired campaign denial.');
        }
    }
    if ($real) {
        [$http, $response] = paddleCommerceRequest('sandbox', '/transactions/' . $checkout6['transactionId'],
            $settings, ['status' => 'canceled'], 8000, 'PATCH', 3000);
        checkPaddle($http === 200, 'Sandbox draft cancellation failed.');
        discountCampaignReconcileCanceled('sandbox', $saved['reference'], $response['data'], false);
        discountCampaignReconcileCanceled('sandbox', $saved['reference'], $response['data'], true);
    } else {
        $ambiguousRef = str_repeat('a', 64);
        query("INSERT INTO discount_campaign_redemptions
            (campaign_id,environment,user_id,reference,discount_id,provider_price,provider_customer,state)
            VALUES (?,'sandbox',4,?,?,?,?,'reserved')", [$campaignId,$ambiguousRef,$discountId,$offer['provider_price'],$customer6]);
        $canceled = array_replace($tx, ['id'=>'txn_'.str_repeat('z',26), 'status'=>'canceled',
            'custom_data'=>['quotes_discount'=>$ambiguousRef]]);
        $wrong = array_replace($canceled, ['customer_id'=>'ctm_'.str_repeat('z',26)]);
        try {
            discountCampaignReconcileCanceled('sandbox',$ambiguousRef,$wrong,true);
            throw new RuntimeException('A different Paddle customer was accepted for release.');
        } catch (InputError $error) {
            checkPaddle($error->status === 409,'A nonmatching canceled transaction must be denied.');
        }
        discountCampaignReconcileCanceled('sandbox',$ambiguousRef,$canceled,false);
        checkPaddle(query('SELECT state FROM discount_campaign_redemptions WHERE reference=?',[$ambiguousRef])->fetchColumn() === 'reserved',
            'Read-only verification must leave the reservation held.');
        discountCampaignReconcileCanceled('sandbox',$ambiguousRef,$canceled,true);
        checkPaddle(query('SELECT state FROM discount_campaign_redemptions WHERE reference=?',[$ambiguousRef])->fetchColumn() === 'released',
            'A matching canceled Paddle transaction should release an ambiguous reservation.');
    }
    $archiveCalls = [];
    $archiveProvider = static function ($environment, $path, $method, $body) use (&$archiveCalls, $discountId): array {
        $archiveCalls[] = [$environment, $path, $method, $body];
        return ['id' => $discountId, 'status' => 'archived'];
    };
    transaction(static function () use ($campaignId, $real, $archiveProvider): void {
        query('SELECT id FROM discount_campaigns WHERE id=? FOR UPDATE', [$campaignId]);
        discountCampaignArchive($campaignId, $real ? null : $archiveProvider);
    });
    checkPaddle($real || $archiveCalls === [['sandbox', '/discounts/' . $discountId, 'PATCH', ['status' => 'archived']]],
        'Archived mapped campaign must use the Sandbox environment from the PDO key.');
    $mappingState = query("SELECT provider_state, verified_version FROM discount_campaign_mappings
        WHERE campaign_id=? AND environment='sandbox'", [$campaignId])->fetch();
    checkPaddle($mappingState === ['provider_state'=>'archived', 'verified_version'=>null]
        && (bool) query('SELECT archived FROM discount_campaigns WHERE id=?', [$campaignId])->fetchColumn(),
        'Both the mapping and the campaign should be archived.');
    echo $real ? "Sandbox API: private recurring discount, verified draft, retry, reconciliation and mapped archival passed\n"
        : "Discount fixture: ineligible and expired denials, environment isolation, retry, completion, reconciliation and mapped archival passed\n";
} finally {
    if ($real && paddleSandboxId($discountId,'dsc') && !query('SELECT archived FROM discount_campaigns WHERE id=?',[$campaignId])->fetchColumn()) {
        $cleanup=discountCampaignProvider('sandbox','/discounts/'.$discountId,'PATCH',['status'=>'archived']);
        checkPaddle(($cleanup['status'] ?? '')==='archived','Sandbox fixture discount archival failed.');
    }
}
