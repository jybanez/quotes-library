<?php
declare(strict_types=1);

require_once __DIR__ . '/paddle-sandbox.php';
require_once __DIR__ . '/customer-live-billing.php';
require_once __DIR__ . '/complimentary-access.php';

function discountCampaignDate(string $value, bool $required): ?string
{
    if ($value === '' && !$required) {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, new DateTimeZone('UTC'));
    if (!$date || $date->format('Y-m-d\TH:i') !== $value) {
        throw new InputError('Choose a valid date and time in UTC.');
    }
    return $date->format('Y-m-d H:i:s');
}

function discountCampaignLimit(string $value, int $max): ?int
{
    if ($value === '') {
        return null;
    }
    $number = filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>$max]]);
    if ($number === false) {
        throw new InputError('Enter a positive campaign limit within the supported range.');
    }
    return $number;
}

function discountCampaignInput(array $data, array $available): array
{
    $code = strtoupper(input($data,'code',32,true));
    $kind = input($data,'kind',10,true);
    $amount = input($data,'amount',16,true);
    $currency = strtoupper(input($data,'currency',3));
    if (!preg_match('/\A[A-Z0-9]{1,32}\z/D',$code)
        || !in_array($kind,['percentage','flat'],true)
        || ($kind === 'percentage' && (!preg_match('/\A\d{1,3}(?:\.\d{1,2})?\z/D',$amount) || (float) $amount < .01 || (float) $amount > 100))
        || ($kind === 'flat' && (!preg_match('/\A[1-9][0-9]{0,8}\z/D',$amount) || !commerceCurrencySupported($currency)))) {
        throw new InputError('Check the code, amount, and currency.');
    }
    $offerIds = array_values(array_unique(array_map('positiveId',is_array($data['offers'] ?? null) ? $data['offers'] : [])));
    if (!$offerIds || array_diff($offerIds,array_keys($available))) {
        throw new InputError('Choose at least one eligible offer.');
    }
    $eligibility = input($data,'eligibility',12,true);
    if (!in_array($eligibility,['anyone','first_paid','selected'],true)) {
        throw new InputError('Choose an eligibility rule.');
    }
    $members = discountCampaignMembers($data, $eligibility);
    [$starts, $expires, $limit] = discountCampaignWindow($data);
    $recurs = ($data['recurring'] ?? '') === '1';
    return [input($data,'label',120,true),$code,$kind,$amount,$kind === 'flat' ? $currency : null,
        jsonValue($offerIds),(int) $recurs,$recurs ? discountCampaignLimit(input($data,'intervals',5),120) : null,
        $starts,$expires,$limit,$eligibility,jsonValue($members)];
}

function discountCampaignMembers(array $data, string $eligibility): array
{
    $members = $eligibility === 'selected' ? preg_split('/[\s,]+/',input($data,'members',8000,true),flags:PREG_SPLIT_NO_EMPTY) : [];
    $members = array_values(array_unique(array_map('positiveId',$members)));
    if ($eligibility === 'selected') {
        $params = implode(',',array_fill(0,count($members),'?'));
        if (!$members || count($members)>500 || (int) query("SELECT COUNT(*) FROM users WHERE role='customer' AND active
            AND id IN ($params)",$members)->fetchColumn() !== count($members)) {
            throw new InputError('Choose existing active customer IDs for this campaign.');
        }
    }
    return $members;
}

function discountCampaignWindow(array $data): array
{
    $starts = discountCampaignDate(input($data, 'starts_at', 16, true), true);
    $expires = discountCampaignDate(input($data, 'expires_at', 16), false);
    if ($expires !== null && $expires <= $starts) {
        throw new InputError('Expiry must be after the start time.');
    }
    return [$starts, $expires, discountCampaignLimit(input($data, 'usage_limit', 9), 999999999)];
}

function complimentaryCampaignInput(array $data): array
{
    $code = strtoupper(input($data, 'code', 32, true));
    $plan = input($data, 'access_plan', 20, true);
    $months = discountCampaignLimit(input($data, 'access_months', 3, true), 120);
    $eligibility = input($data, 'eligibility', 12, true);
    if (!preg_match('/\A[A-Z0-9]{1,32}\z/D', $code) || !isset(complimentaryPlans()[$plan])
        || !in_array($eligibility, ['anyone', 'first_paid', 'selected'], true)) {
        throw new InputError('Check the access plan, code, and eligibility.');
    }
    $members = discountCampaignMembers($data, $eligibility);
    [$starts, $expires, $limit] = discountCampaignWindow($data);
    return [input($data, 'label', 120, true), $code, $plan, $months, $starts, $expires, $limit, $eligibility, jsonValue($members)];
}

function complimentaryCampaignCreate(array $data): void
{
    query("INSERT INTO discount_campaigns (label,code,access_plan_id,access_months,starts_at,expires_at,
        usage_limit,eligibility,member_ids,campaign_type,offer_ids,recurring)
        VALUES (?,?,?,?,?,?,?,?,?,'complimentary',JSON_ARRAY(),FALSE)", complimentaryCampaignInput($data));
}

function discountCampaignAvailableOffers(): array
{
    return array_filter(paddleCommerceCatalog('sandbox')['offers'] + paddleCommerceCatalog('live')['offers'],
        static fn($offer) => in_array($offer['kind'],['plan','storage','license','instruction'],true)
            && $offer['product_status'] === 'active' && $offer['state'] === 'published'
            && empty($offer['is_default_free']) && empty($offer['fixture']));
}

function discountCampaignSettings(string $environment): array
{
    $key = match ($environment) {
        'sandbox'=>paddleSandboxSettings()['api_key'] ?? null,
        'live'=>customerLiveBillingApiKey(),
        default=>throw new InputError('Choose a valid Paddle environment.'),
    };
    if ($key === null) {
        throw new InputError('Configure the Paddle API key and discount permissions.',503);
    }
    return ['api_key'=>$key];
}

function discountCampaignProvider(string $environment,string $path,string $method,?array $body = null): array
{
    [$http,$response] = paddleCommerceRequest($environment,$path,discountCampaignSettings($environment),$body,8000,$method,3000);
    if ($http !== ($method === 'POST' ? 201 : 200) || !is_array($response['data'] ?? null)) {
        throw new InputError('Paddle could not confirm the discount. Check the mapping and API permissions.',503);
    }
    return $response['data'];
}

function adminDiscountsPage(array $actor,string $method): array
{
    if (($actor['role'] ?? null) !== 'administrator') {
        throw new InputError('Administrator access is required.',403);
    }
    $available = discountCampaignAvailableOffers();
    $id = isset($_GET['campaign']) ? positiveId($_GET['campaign']) : null;
    $duplicate = isset($_GET['duplicate']);
    $url = '/dashboard/?section=admin-discounts';
    $notice = $_SESSION['admin_discounts_notice'] ?? null;
    unset($_SESSION['admin_discounts_notice']);
    $error = null;
    $selected = $id === null ? null : query('SELECT * FROM discount_campaigns WHERE id=?',[$id])->fetch();
    if ($id !== null && !$selected) {
        throw new InputError('Campaign not found.',404);
    }
    $complimentary = ($selected['campaign_type'] ?? ($_GET['type'] ?? null)) === 'complimentary';
    if ($method === 'POST') {
        try {
            adminVerifyForm();
            $action = input($_POST,'intent',12,true);
            if ($action === 'save' && ($selected === null || $duplicate)) {
                if ($complimentary) {
                    complimentaryCampaignCreate($_POST);
                } else {
                    $fields = discountCampaignInput($_POST,$available);
                    query('INSERT INTO discount_campaigns (label,code,kind,amount,currency,offer_ids,recurring,recurring_intervals,
                        starts_at,expires_at,usage_limit,eligibility,member_ids) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',$fields);
                }
                $id = (int)db()->lastInsertId();
            } else {
                if ($selected === null || $duplicate) {
                    throw new InputError('Choose a campaign.',404);
                }
                $version = positiveId($_POST['version'] ?? '');
                transaction(static function () use ($id,$version,$action,$available): void {
                    $current = query('SELECT * FROM discount_campaigns WHERE id=? FOR UPDATE',[$id])->fetch();
                    if (!$current || (int)$current['version'] !== $version || $current['archived']) {
                        throw new InputError('This campaign changed. Reload before editing.',409);
                    }
                    if ($current['campaign_type'] === 'complimentary') {
                        if ($action === 'archive') {
                            query('UPDATE discount_campaigns SET archived=TRUE,version=version+1 WHERE id=?', [$id]);
                            return;
                        }
                        if ($action !== 'save') {
                            throw new InputError('Complimentary access does not use a Paddle mapping.', 409);
                        }
                        $fields = complimentaryCampaignInput($_POST);
                        $count = (int) query('SELECT COUNT(*) FROM complimentary_access_claims WHERE campaign_id=?', [$id])->fetchColumn();
                        if ($fields[6] !== null && $fields[6] < $count) {
                            throw new InputError('The claim limit cannot be lower than the number of claims already made.');
                        }
                        query('UPDATE discount_campaigns SET label=?,code=?,access_plan_id=?,access_months=?,starts_at=?,expires_at=?,
                            usage_limit=?,eligibility=?,member_ids=?,version=version+1 WHERE id=?', [...$fields, $id]);
                        return;
                    }
                    if ($action === 'archive') {
                        discountCampaignArchive($id);
                        return;
                    }
                    $mappings = query('SELECT environment,discount_id,provider_state FROM discount_campaign_mappings WHERE campaign_id=?',[$id])
                        ->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
                    if ($action === 'save') {
                        if ($current['eligibility'] === 'anyone' && $mappings) {
                            throw new InputError('Archive the published public campaign and duplicate it to change its rules.',409);
                        }
                        if (query("SELECT 1 FROM discount_campaign_redemptions WHERE campaign_id=? AND state='reserved'",[$id])->fetchColumn()) {
                            throw new InputError('There are pending checkouts for this campaign.',409);
                        }
                        $fields = discountCampaignInput($_POST,$available);
                        query('UPDATE discount_campaigns SET label=?,code=?,kind=?,amount=?,currency=?,offer_ids=?,recurring=?,
                            recurring_intervals=?,starts_at=?,expires_at=?,usage_limit=?,eligibility=?,member_ids=?,version=version+1
                            WHERE id=?',[...$fields,$id]);
                        return;
                    }
                    if (!in_array($action,['verify','publish'],true)) {
                        throw new InputError('Choose a campaign action.');
                    }
                    $env = input($_POST,'environment',7,true);
                    if (!in_array($env,['sandbox','live'],true)) {
                        throw new InputError('Choose a valid Paddle environment.');
                    }
                    $mapping = $mappings[$env] ?? null;
                    $discountId = input($_POST,'discount_id',30) ?: ($mapping['discount_id'] ?? '');
                    if ($discountId !== '' && !paddleSandboxId($discountId,'dsc')) {
                        throw new InputError('Enter a valid Paddle discount ID.');
                    }
                    if ($mapping && $discountId !== $mapping['discount_id']) {
                        throw new InputError('Archive and duplicate this campaign before changing its Paddle ID.',409);
                    }
                    if ($current['eligibility'] === 'anyone'
                        && ($current['starts_at'] > gmdate('Y-m-d H:i:s')
                            || ($current['expires_at'] !== null && $current['expires_at'] <= gmdate('Y-m-d H:i:s')))) {
                        throw new InputError('Publish or verify a public code during its active window. Paddle has no start-date field.',409);
                    }
                    $fields = discountCampaignProviderFields($current,$env);
                    if ($action === 'publish') {
                        discountCampaignRequireWrites($env);
                        if (!$mapping && $discountId !== '') {
                            throw new InputError('Verify the existing Paddle discount before syncing it.',409);
                        }
                        if ($mapping) {
                            $record = discountCampaignProvider($env,'/discounts/'.$discountId,'PATCH',$fields);
                        } else {
                            $record = discountCampaignProvider($env,'/discounts','POST',$fields);
                            $discountId = $record['id'] ?? '';
                        }
                    } else {
                        if ($discountId === '') {
                            throw new InputError('Enter the Paddle discount ID to verify.');
                        }
                        $record = discountCampaignProvider($env,'/discounts/'.$discountId,'GET');
                    }
                    if (!paddleSandboxId($discountId,'dsc') || ($record['id'] ?? null) !== $discountId
                        || !discountCampaignMatchesProvider($record,$fields)) {
                        throw new InputError('The Paddle discount does not match this campaign’s rules or checkout visibility.',409);
                    }
                    $count = (int) ($record['times_used'] ?? 0);
                    if ($mapping) {
                        query("UPDATE discount_campaign_mappings SET verified_version=?,provider_state='active',times_used=?,
                            verified_at=UTC_TIMESTAMP() WHERE campaign_id=? AND environment=?",[$version,$count,$id,$env]);
                    } else {
                        query("INSERT INTO discount_campaign_mappings (campaign_id,environment,discount_id,verified_version,
                            provider_state,times_used,verified_at) VALUES (?,?,?,?,'active',?,UTC_TIMESTAMP())",
                            [$id,$env,$discountId,$version,$count]);
                    }
                });
            }
            $_SESSION['admin_discounts_notice'] = match ($action) {
                'archive'=>'Campaign archived.', 'verify'=>'Paddle mapping verified.', 'publish'=>'Paddle discount published.',
                default=>'Campaign saved.',
            };
            header('Location: '.$url.'&campaign='.$id,true,303);
            exit;
        } catch (InputError $e) {
            http_response_code($e->status);
            $error = $e->getMessage();
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? null) !== 1062) {
                throw $e;
            }
            http_response_code(409);
            $error = 'This code is already in use.';
        }
    }
    $campaigns = query("SELECT c.*,
        (SELECT COUNT(*) FROM complimentary_access_claims g WHERE g.campaign_id=c.id) AS complimentary_uses,
        (SELECT COALESCE(SUM(m.times_used),0) FROM discount_campaign_mappings m WHERE m.campaign_id=c.id) AS provider_uses,
        (SELECT COUNT(*) FROM discount_campaign_redemptions r WHERE r.campaign_id=c.id AND r.state='redeemed') AS restricted_uses
        FROM discount_campaigns c ORDER BY c.archived,c.starts_at DESC,c.id DESC")->fetchAll();
    $mappings = $id === null ? [] : query('SELECT environment,discount_id,verified_version,provider_state,times_used
        FROM discount_campaign_mappings WHERE campaign_id=?',[$id])->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
    return compact('selected','duplicate','complimentary','url','available','campaigns','mappings','notice','error');
}

/** Called while the campaign row is locked by the admin action. */
function discountCampaignArchive(int $id, ?callable $provider = null): void
{
    if (query("SELECT 1 FROM discount_campaign_redemptions WHERE campaign_id=? AND state='reserved'", [$id])->fetchColumn()) {
        throw new InputError('Resolve outstanding discounted checkouts before archiving.', 409);
    }
    $mappings = query('SELECT environment,discount_id,provider_state FROM discount_campaign_mappings WHERE campaign_id=?', [$id])
        ->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
    $active = array_filter($mappings, static fn(array $mapping): bool => $mapping['provider_state'] !== 'archived');
    foreach (array_keys($active) as $environment) {
        discountCampaignRequireWrites($environment);
    }
    $provider ??= 'discountCampaignProvider';
    foreach ($active as $environment => $mapping) {
        $idAtPaddle = $mapping['discount_id'];
        $result = $provider($environment, '/discounts/' . $idAtPaddle, 'PATCH', ['status' => 'archived']);
        if (($result['id'] ?? null) !== $idAtPaddle || ($result['status'] ?? null) !== 'archived') {
            throw new InputError('Paddle did not confirm archival.', 503);
        }
    }
    query("UPDATE discount_campaign_mappings SET provider_state='archived',verified_version=NULL WHERE campaign_id=?", [$id]);
    query('UPDATE discount_campaigns SET archived=TRUE,version=version+1 WHERE id=?', [$id]);
}

function discountCampaignRequireWrites(string $environment): void
{
    if ($environment === 'live' && (databaseConfig()['paddle_discount_live_writes'] ?? false) !== true) {
        throw new InputError('Live Paddle discount writes are disabled.',409);
    }
}
