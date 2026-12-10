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
        transaction(static fn()=>discountCampaignSettle('sandbox',6,$tx,true));
        checkPaddle(query('SELECT state FROM discount_campaign_redemptions WHERE reference=?',[$saved['reference']])->fetchColumn() === 'redeemed',
            'A verified completion must consume its reservation.');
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
