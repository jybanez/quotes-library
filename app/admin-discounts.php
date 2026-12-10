<?php
declare(strict_types=1);

require_once __DIR__ . '/paddle-sandbox.php';
require_once __DIR__ . '/customer-live-billing.php';
require_once __DIR__ . '/admin-discount-members.php';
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

function discountCampaignInput(array $data, array $available, ?array $existingTargets = null): array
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
    $eligibility = input($data,'eligibility',12,true);
    if (!in_array($eligibility,['anyone','first_paid','selected'],true)) {
        throw new InputError('Choose an eligibility rule.');
    }
    [$offerIds, $members] = $existingTargets === null ? discountCampaignTargets($data, $available, $eligibility)
        : [$existingTargets['offer_ids'] ?? '[]', $existingTargets['member_ids'] ?? '[]'];
    $starts = discountCampaignDate(input($data,'starts_at',16,true),true);
    $expires = discountCampaignDate(input($data,'expires_at',16),false);
    if ($expires !== null && $expires <= $starts) {
        throw new InputError('Expiry must be after the start time.');
    }
    $recurs = ($data['recurring'] ?? '') === '1';
    return [input($data,'label',120,true),$code,$kind,$amount,$kind === 'flat' ? $currency : null,
        $offerIds,(int) $recurs,$recurs ? discountCampaignLimit(input($data,'intervals',5),120) : null,
        $starts,$expires,discountCampaignLimit(input($data,'usage_limit',9),999999999),$eligibility,$members];
}

function discountCampaignTargets(array $data, array $available, string $eligibility): array
{
    $offerIds = array_values(array_unique(array_map('positiveId', is_array($data['offers'] ?? null) ? $data['offers'] : [])));
    if (!$offerIds || array_diff($offerIds, array_keys($available))) {
        throw new InputError('Choose at least one eligible offer.');
    }
    return [jsonValue($offerIds), jsonValue(discountCampaignMembers($data, $eligibility))];
}

function discountCampaignMembers(array $data, string $eligibility, bool $allowEmpty = false): array
{
    $members = $eligibility === 'selected' ? preg_split('/[\s,]+/',input($data,'members',8000),flags:PREG_SPLIT_NO_EMPTY) : [];
    $members = array_values(array_unique(array_map('positiveId',$members)));
    if ($eligibility === 'selected' && ($members || !$allowEmpty)) {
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
    $months = discountCampaignLimit(input($data, 'access_months', 3, true), 120);
    $eligibility = input($data, 'eligibility', 12, true);
    if (!preg_match('/\A[A-Z0-9]{1,32}\z/D', $code) || !in_array($eligibility, ['anyone', 'first_paid', 'selected'], true)) {
        throw new InputError('Check the code and eligibility.');
    }
    [$starts, $expires, $limit] = discountCampaignWindow($data);
    return [input($data, 'label', 120, true), $code, $months, $starts, $expires, $limit, $eligibility];
}

function complimentaryCampaignCreate(array $data): void
{
    query("INSERT INTO discount_campaigns (label,code,access_months,starts_at,expires_at,
        usage_limit,eligibility,member_ids,campaign_type,offer_ids,recurring)
        VALUES (?,?,?,?,?,?,?,JSON_ARRAY(),'complimentary',JSON_ARRAY(),FALSE)", complimentaryCampaignInput($data));
}

/** Called while the campaign row is locked by the admin action. */
function complimentaryCampaignSaveTargets(array $campaign, array $data): void
{
    $plans = complimentaryPlans();
    $selected = $data['plans'] ?? [];
    if (!is_array($selected) || count($selected) > count($plans)) {
        throw new InputError('Choose available plans.');
    }
    $offers = [];
    foreach ($selected as $plan) {
        if (!is_string($plan) || !isset($plans[$plan])) {
            throw new InputError('Choose available plans.');
        }
        $offers[$plan] = (int) $plans[$plan]['offer_id'];
    }
    $members = $campaign['eligibility'] === 'selected'
        ? jsonValue(discountCampaignMembers($data, 'selected', allowEmpty: true))
        : $campaign['member_ids'];
    query('UPDATE discount_campaigns SET access_plan_id=NULL,offer_ids=?,member_ids=?,version=version+1 WHERE id=?',
        [jsonValue(array_values($offers)), $members, $campaign['id']]);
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

function discountCampaignProvider(string $environment,string $path,string $method,?array $body = null, ?callable $rejected = null): array
{
    try {
        $settings = discountCampaignSettings($environment);
    } catch (InputError $error) {
        $rejected?->__invoke();
        throw $error;
    }
    [$http, $response, $transportError] = paddleCommerceRequest($environment, $path, $settings, $body, 8000, $method, 3000);
    if ($http !== ($method === 'POST' ? 201 : 200) || !is_array($response['data'] ?? null)) {
        if ($http >= 400 && $http < 500 && $http !== 408) {
            $rejected?->__invoke();
        }
        $code = $response['error']['code'] ?? null;
        $requestId = $response['meta']['request_id'] ?? null;
        $code = is_string($code) && preg_match('/\A[a-z0-9_]{1,80}\z/', $code) ? $code : null;
        $requestId = is_string($requestId) && preg_match('/\A[a-f0-9-]{36}\z/i', $requestId) ? $requestId : null;
        error_log(sprintf('Paddle %s discount %s failed (HTTP %d, transport %d, code %s, request %s).',
            $environment, $method, $http, $transportError, $code ?? 'none', $requestId ?? 'none'));
        $message = match ($http) {
            401, 403 => 'Paddle denied this discount operation. Check the API key and discount permissions.',
            429 => 'Paddle rate-limited the discount sync. Try again shortly.',
            default => 'Paddle could not confirm the discount.',
        };
        $reason = $code ?? ($http > 0 ? 'HTTP ' . $http : null);
        throw new InputError($message . ($reason === null ? '' : ' Paddle response (' . $reason . ').'), 503);
    }
    return $response['data'];
}

function discountCampaignMode(): string
{
    return billingCheckoutSettings(paddleSandboxConfiguration())['mode'];
}

function discountCampaignHasTargets(array $campaign): bool
{
    return (bool) json_decode($campaign['offer_ids'], true, flags: JSON_THROW_ON_ERROR)
        && ($campaign['eligibility'] !== 'selected' || json_decode($campaign['member_ids'], true, flags: JSON_THROW_ON_ERROR));
}

function discountCampaignPublicWindowOpen(array $campaign): bool
{
    $now = gmdate('Y-m-d H:i:s');
    return $campaign['starts_at'] <= $now && ($campaign['expires_at'] === null || $campaign['expires_at'] > $now);
}

function discountCampaignConfirmMapping(int $id, string $env, int $version, string $discountId, array $fields, array $record): void
{
    if (!paddleSandboxId($discountId, 'dsc') || ($record['id'] ?? null) !== $discountId
        || !discountCampaignMatchesProvider($record, $fields)) {
        throw new InputError('The Paddle discount does not match this campaign’s rules or checkout visibility.', 409);
    }
    $count = (int) ($record['times_used'] ?? 0);
    if (query('SELECT 1 FROM discount_campaign_mappings WHERE campaign_id=? AND environment=?', [$id, $env])->fetchColumn()) {
        query("UPDATE discount_campaign_mappings SET discount_id=?,verified_version=?,provider_state='active',times_used=?,
            verified_at=UTC_TIMESTAMP() WHERE campaign_id=? AND environment=?", [$discountId, $version, $count, $id, $env]);
    } else {
        query("INSERT INTO discount_campaign_mappings (campaign_id,environment,discount_id,verified_version,provider_state,times_used,verified_at)
            VALUES (?,?,?,?,'active',?,UTC_TIMESTAMP())", [$id, $env, $discountId, $version, $count]);
    }
}

function discountCampaignSync(int $id, string $env, ?int $expectedVersion = null, ?callable $provider = null): string
{
    $provider ??= 'discountCampaignProvider';
    $prepared = transaction(static function () use ($id, $env, $expectedVersion, $provider): array|string {
        $campaign = query('SELECT * FROM discount_campaigns WHERE id=? FOR UPDATE', [$id])->fetch();
        if (!$campaign || $campaign['archived'] || ($expectedVersion !== null && $expectedVersion !== (int) $campaign['version'])) {
            throw new InputError('This campaign changed. Reload before syncing.', 409);
        }
        if (!discountCampaignHasTargets($campaign)) {
            return 'Add eligible offers and any required members to sync with Paddle.';
        }
        if ($campaign['eligibility'] === 'anyone' && !discountCampaignPublicWindowOpen($campaign)) {
            return 'Public codes sync when saved during their campaign dates.';
        }
        $mapping = query('SELECT * FROM discount_campaign_mappings WHERE campaign_id=? AND environment=?', [$id, $env])->fetch();
        if (($mapping['provider_state'] ?? null) === 'creating') {
            throw new InputError('Paddle creation is unconfirmed. Check Paddle and verify the existing Discount ID before retrying.', 409);
        }
        $fields = discountCampaignProviderFields($campaign, $env);
        $version = (int) $campaign['version'];
        if (isset($mapping['discount_id'])) {
            $discountId = $mapping['discount_id'];
            $path = '/discounts/' . $discountId;
            $record = $provider($env, $path, 'GET');
            // Changes to the selected members are stored in Quotes and do not change Paddle's discount terms.
            if (($record['id'] ?? null) !== $discountId) {
                throw new InputError('Paddle returned a different discount than the saved mapping.', 409);
            }
            if (($record['description'] ?? null) !== $fields['description'] || !discountCampaignMatchesProvider($record, $fields)) {
                $record = $provider($env, $path, 'PATCH', $fields);
            }
            discountCampaignConfirmMapping($id, $env, $version, $discountId, $fields, $record);
            return 'Synced with Paddle ' . ucfirst($env) . '.';
        }
        query("INSERT INTO discount_campaign_mappings (campaign_id,environment,provider_state) VALUES (?,?,'creating')
            ON DUPLICATE KEY UPDATE provider_state='creating'", [$id, $env]);
        return [$version, $fields];
    });
    if (is_string($prepared)) {
        return $prepared;
    }
    [$version, $fields] = $prepared;
    // Keep the persisted reservation after a timeout so a later save cannot create a duplicate.
    $rejected = static fn() => query("UPDATE discount_campaign_mappings SET provider_state='rejected'
        WHERE campaign_id=? AND environment=? AND discount_id IS NULL AND provider_state='creating'", [$id, $env]);
    $record = $provider($env, '/discounts', 'POST', $fields, $rejected);
    $discountId = $record['id'] ?? '';
    transaction(static function () use ($id, $env, $version, $discountId, $fields, $record): void {
        query('SELECT id FROM discount_campaigns WHERE id=? FOR UPDATE', [$id]);
        $mapping = query('SELECT discount_id FROM discount_campaign_mappings WHERE campaign_id=? AND environment=?', [$id, $env])->fetch();
        if (isset($mapping['discount_id'])) {
            if ($mapping['discount_id'] !== $discountId) {
                throw new InputError('Paddle returned a different discount than the one linked to this campaign.', 409);
            }
            return;
        }
        discountCampaignConfirmMapping($id, $env, $version, $discountId, $fields, $record);
    });
    return 'Synced with Paddle ' . ucfirst($env) . '.';
}

function adminDiscountsPage(array $actor,string $method): array
{
    if (($actor['role'] ?? null) !== 'administrator') {
        throw new InputError('Administrator access is required.',403);
    }
    $id = isset($_GET['campaign']) ? positiveId($_GET['campaign']) : null;
    $selected = $id === null ? null : query('SELECT * FROM discount_campaigns WHERE id=?',[$id])->fetch();
    if ($id !== null && !$selected) {
        throw new InputError('Campaign not found.',404);
    }
    $complimentary = ($selected['campaign_type'] ?? ($_GET['type'] ?? null)) === 'complimentary';
    if ($method === 'GET' && isset($_GET['member_view'])) {
        if (!$selected) {
            throw new InputError('Choose a campaign.', 404);
        }
        adminDiscountMembersResponse($selected, input($_GET, 'member_view', 8, true));
    }
    $available = discountCampaignAvailableOffers();
    $duplicate = isset($_GET['duplicate']);
    $new = isset($_GET['new']);
    $edit = isset($_GET['edit']);
    $term = input($_GET, 'q', 120);
    $statusFilter = input($_GET, 'status', 16);
    $url = '/dashboard/?section=admin-discounts';
    if ($term !== '' || $statusFilter !== '') {
        $url .= '&' . http_build_query(['q' => $term, 'status' => $statusFilter], '', '&', PHP_QUERY_RFC3986);
    }
    $notice = $_SESSION['admin_discounts_notice'] ?? null;
    unset($_SESSION['admin_discounts_notice']);
    $syncError = $_SESSION['admin_discount_sync_error'] ?? null;
    unset($_SESSION['admin_discount_sync_error']);
    $mode = discountCampaignMode();
    $error = null;
    if ($method === 'POST') {
        try {
            adminVerifyForm();
            $action = input($_POST,'intent',12,true);
            $version = 0;
            $syncNotice = '';
            if ($action === 'save' && ($selected === null || $duplicate)) {
                if ($complimentary) {
                    complimentaryCampaignCreate($_POST);
                } else {
                    $fields = discountCampaignInput($_POST, $available, $selected ?: []);
                    query('INSERT INTO discount_campaigns (label,code,kind,amount,currency,offer_ids,recurring,recurring_intervals,
                        starts_at,expires_at,usage_limit,eligibility,member_ids) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',$fields);
                }
                $id = (int)db()->lastInsertId();
            } elseif ($action === 'publish' && $selected && !$duplicate && !$complimentary) {
                if (input($_POST, 'environment', 7, true) !== $mode) {
                    throw new InputError('Sync discounts in the environment selected in Admin Billing.', 409);
                }
                if (input($_POST, 'discount_id', 30) !== '' && !query('SELECT discount_id FROM discount_campaign_mappings
                    WHERE campaign_id=? AND environment=?', [$id, $mode])->fetchColumn()) {
                    throw new InputError('Verify the existing Paddle discount before syncing it.', 409);
                }
                $syncNotice = discountCampaignSync($id, $mode, positiveId($_POST['version'] ?? ''));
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
                        if ($action === 'targets') {
                            complimentaryCampaignSaveTargets($current, $_POST);
                            return;
                        }
                        if ($action !== 'save') {
                            throw new InputError('Complimentary access does not use a Paddle mapping.', 409);
                        }
                        $fields = complimentaryCampaignInput($_POST);
                        $count = (int) query('SELECT COUNT(*) FROM complimentary_access_claims WHERE campaign_id=?', [$id])->fetchColumn();
                        if ($fields[5] !== null && $fields[5] < $count) {
                            throw new InputError('The claim limit cannot be lower than the number of claims already made.');
                        }
                        query('UPDATE discount_campaigns SET label=?,code=?,access_months=?,starts_at=?,expires_at=?,
                            usage_limit=?,eligibility=?,version=version+1 WHERE id=?', [...$fields, $id]);
                        return;
                    }
                    if ($action === 'archive') {
                        discountCampaignArchive($id);
                        return;
                    }
                    $mappings = query('SELECT environment,discount_id,provider_state FROM discount_campaign_mappings WHERE campaign_id=?',[$id])
                        ->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
                    if (in_array($action, ['save', 'targets'], true)) {
                        if (in_array('creating', array_column($mappings, 'provider_state'), true)) {
                            throw new InputError('Verify the unconfirmed Paddle Discount ID before changing this campaign.', 409);
                        }
                        if (query("SELECT 1 FROM discount_campaign_redemptions WHERE campaign_id=? AND state='reserved'",[$id])->fetchColumn()) {
                            throw new InputError('There are pending checkouts for this campaign.',409);
                        }
                        if ($action === 'targets') {
                            [$offers, $members] = discountCampaignTargets($_POST, $available, $current['eligibility']);
                            if ($current['eligibility'] !== 'selected') {
                                $members = $current['member_ids'];
                            }
                            query('UPDATE discount_campaigns SET offer_ids=?,member_ids=?,version=version+1 WHERE id=?',
                                [$offers, $members, $id]);
                            return;
                        }
                        $fields = discountCampaignInput($_POST, $available, $current);
                        $linked = array_filter(array_column($mappings, 'discount_id'));
                        if ($linked && (($current['eligibility'] === 'anyone') !== ($fields[11] === 'anyone'))) {
                            throw new InputError('Duplicate this campaign to change between public and restricted codes.', 409);
                        }
                        if ($linked && $current['eligibility'] === 'anyone' && discountCampaignPublicWindowOpen($current)
                            && !discountCampaignPublicWindowOpen(['starts_at' => $fields[8], 'expires_at' => $fields[9]])) {
                            throw new InputError('Archive the active Paddle code before changing its campaign window to inactive dates.', 409);
                        }
                        query('UPDATE discount_campaigns SET label=?,code=?,kind=?,amount=?,currency=?,offer_ids=?,recurring=?,
                            recurring_intervals=?,starts_at=?,expires_at=?,usage_limit=?,eligibility=?,member_ids=?,version=version+1
                            WHERE id=?',[...$fields,$id]);
                        return;
                    }
                    if ($action !== 'verify') {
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
                    if (isset($mapping['discount_id']) && $discountId !== $mapping['discount_id']) {
                        throw new InputError('Archive and duplicate this campaign before changing its Paddle ID.',409);
                    }
                    if ($current['eligibility'] === 'anyone' && !discountCampaignPublicWindowOpen($current)) {
                        throw new InputError('Publish or verify a public code during its active window. Paddle has no start-date field.',409);
                    }
                    $fields = discountCampaignProviderFields($current,$env);
                    if ($discountId === '') {
                        throw new InputError('Enter the Paddle discount ID to verify.');
                    }
                    $record = discountCampaignProvider($env, '/discounts/' . $discountId, 'GET');
                    discountCampaignConfirmMapping($id, $env, $version, $discountId, $fields, $record);
                });
            }
            if (!$complimentary && in_array($action, ['save', 'targets'], true)) {
                try {
                    $syncNotice = discountCampaignSync($id, $mode, $version + 1);
                } catch (InputError $syncFailure) {
                    $_SESSION['admin_discount_sync_error'] = 'Paddle ' . ucfirst($mode) . ' sync: ' . $syncFailure->getMessage();
                } catch (Throwable $syncFailure) {
                    error_log('Campaign Paddle sync: ' . get_class($syncFailure) . ' [' . $syncFailure->getCode() . ']');
                    $_SESSION['admin_discount_sync_error'] = 'Paddle ' . ucfirst($mode) . ' sync could not be confirmed.';
                }
            }
            $_SESSION['admin_discounts_notice'] = match ($action) {
                'archive' => 'Campaign archived.', 'verify' => 'Paddle mapping verified.', 'publish' => $syncNotice,
                'targets' => trim('Campaign targeting saved. ' . $syncNotice),
                default => trim('Campaign saved. ' . $syncNotice),
            };
            $location = $url . '&campaign=' . $id;
            if (adminModalRequest()) {
                reply(['ok' => true, 'location' => $location]);
            }
            header('Location: ' . $location, true, 303);
            exit;
        } catch (InputError $e) {
            if (adminModalRequest()) {
                reply(['error' => $e->getMessage()], $e->status);
            }
            http_response_code($e->status);
            $error = $e->getMessage();
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? null) !== 1062) {
                throw $e;
            }
            $error = 'This code is already in use.';
            if (adminModalRequest()) {
                reply(['error' => $error], 409);
            }
            http_response_code(409);
        }
    }
    $campaigns = $selected && !$duplicate ? [] : query("SELECT c.*,
        (SELECT COUNT(*) FROM complimentary_access_claims g WHERE g.campaign_id=c.id) AS complimentary_uses,
        (SELECT COALESCE(SUM(m.times_used),0) FROM discount_campaign_mappings m WHERE m.campaign_id=c.id) AS provider_uses,
        (SELECT COUNT(*) FROM discount_campaign_redemptions r WHERE r.campaign_id=c.id AND r.state='redeemed') AS restricted_uses
        FROM discount_campaigns c ORDER BY c.archived,c.starts_at DESC,c.id DESC")->fetchAll();
    $mappings = $id === null ? [] : query('SELECT environment,discount_id,verified_version,provider_state,times_used
        FROM discount_campaign_mappings WHERE campaign_id=?',[$id])->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
    return compact('selected','duplicate','new','edit','url','term','statusFilter','available','campaigns','mappings','notice','error','syncError','mode','complimentary');
}

/** Called while the campaign row is locked by the admin action. */
function discountCampaignArchive(int $id, ?callable $provider = null): void
{
    if (query("SELECT 1 FROM discount_campaign_redemptions WHERE campaign_id=? AND state='reserved'", [$id])->fetchColumn()) {
        throw new InputError('Resolve outstanding discounted checkouts before archiving.', 409);
    }
    $mappings = query('SELECT environment,discount_id,provider_state FROM discount_campaign_mappings WHERE campaign_id=?', [$id])
        ->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
    if (in_array('creating', array_column($mappings, 'provider_state'), true)) {
        throw new InputError('Verify the unconfirmed Paddle Discount ID before archiving this campaign.', 409);
    }
    $active = array_filter($mappings, static fn(array $mapping): bool => $mapping['discount_id'] !== null && $mapping['provider_state'] !== 'archived');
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
