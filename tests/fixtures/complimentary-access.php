<?php
declare(strict_types=1);

require_once $site . '/app/admin-discounts.php';
require_once $site . '/app/http.php';

$planIds = commercePlanDetailProducts();
$plus = $planIds['plus'] ?? '';
$pro = $planIds['pro'] ?? '';
$plusOffer = complimentaryPlans()[$plus] ?? null;
checkPaddle($plusOffer !== null, 'Expected the existing Plus catalog plan.');

$providerRows = static function (): array {
    $rows = [];
    foreach (['paddle_live_accounts', 'paddle_live_customer_bindings', 'paddle_sandbox_accounts',
        'discount_campaign_mappings', 'discount_campaign_redemptions'] as $table) {
        $rows[$table] = (int) query("SELECT COUNT(*) FROM $table")->fetchColumn();
    }
    return $rows;
};
$providerBefore = $providerRows();
$create = static function (string $code, array $overrides = []) use ($plus): int {
    complimentaryCampaignCreate($overrides + [
        'label' => 'Synthetic complimentary Plus', 'code' => $code, 'access_months' => '12',
        'starts_at' => gmdate('Y-m-d\TH:i', time() - 3600), 'eligibility' => 'anyone',
    ]);
    $id = (int) db()->lastInsertId();
    if (empty($overrides['draft'])) {
        transaction(static function () use ($id, $overrides, $plus): void {
            $campaign = query('SELECT * FROM discount_campaigns WHERE id=? FOR UPDATE', [$id])->fetch();
            complimentaryCampaignSaveTargets($campaign, $overrides + ['plans' => [$plus]]);
        });
    }
    return $id;
};
$denied = static function (callable $operation, string $message, ?int $status = null): void {
    try {
        $operation();
    } catch (InputError $error) {
        checkPaddle(str_contains($error->getMessage(), $message) && ($status === null || $error->status === $status),
            'Unexpected rejection: ' . $error->getMessage());
        return;
    }
    throw new RuntimeException('Expected rejection: ' . $message);
};

$campaign = $create('COMPPLUS12', ['eligibility' => 'selected', 'members' => '1,4', 'usage_limit' => '1']);
$targeted = query('SELECT * FROM discount_campaigns WHERE id=?', [$campaign])->fetch();
$listed = adminDiscountMemberList($targeted, null, 0);
checkPaddle(array_column($listed['rows'], 'id') === ['1', '4']
    && array_column($listed['rows'], 'redeemed') === [false, false],
    'Selected complimentary members must appear before claiming.');
$draft = $create('COMPDRAFT', ['eligibility' => 'selected', 'draft' => true]);
$draftRecord = query('SELECT * FROM discount_campaigns WHERE id=?', [$draft])->fetch();
checkPaddle($draftRecord['access_plan_id'] === null && json_decode($draftRecord['member_ids'], true) === [],
    'A new complimentary campaign must start without an access plan or selected members.');
$denied(static fn() => complimentaryClaim(1, 'COMPDRAFT'), 'unavailable');
transaction(static function () use ($draft, $plus): void {
    $record = query('SELECT * FROM discount_campaigns WHERE id=? FOR UPDATE', [$draft])->fetch();
    complimentaryCampaignSaveTargets($record, ['plans' => [$plus]]);
});
$denied(static fn() => complimentaryClaim(1, 'COMPDRAFT'), 'unavailable');
$multi = $create('COMPCHOICE', ['plans' => [$plus, $pro]]);
$legacy = $create('COMPLEGACY', ['draft' => true]);
query('UPDATE discount_campaigns SET access_plan_id=? WHERE id=?', [$plus, $legacy]);
$legacyRecord = query('SELECT * FROM discount_campaigns WHERE id=?', [$legacy])->fetch();
checkPaddle(isset(complimentaryCampaignPlans($legacyRecord, complimentaryPlans())[$plus]), 'Existing single-plan targeting was lost.');
$denied(static fn() => complimentaryClaim(2, 'COMPPLUS12'), 'unavailable');
$denied(static fn() => complimentaryClaim(3, 'COMPPLUS12'), 'active customer', 403);
$denied(static fn() => $create('BADMONTH', ['access_months' => '121']), 'positive campaign limit');

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$view = static function (string $path, array $context): string {
    extract($context, EXTR_SKIP);
    ob_start();
    require $path;
    return ob_get_clean();
};
$_GET = ['type' => 'complimentary', 'new' => '1'];
$adminForm = $view($root . '/app/views/admin-discounts.php', [
    'adminPage' => adminDiscountsPage(['role' => 'administrator'], 'GET'),
]);
$_GET = [];
checkPaddle(str_contains($adminForm, 'name="access_months"') && str_contains($adminForm, 'name="usage_limit"')
    && !str_contains($adminForm, 'name="amount"') && !str_contains($adminForm, 'name="access_plan"')
    && !str_contains($adminForm, 'name="members"'), 'Expected the complimentary admin form without targeting fields.');
$_GET = ['campaign' => (string) $campaign];
$adminDetails = $view($root . '/app/views/admin-discounts.php', [
    'adminPage' => adminDiscountsPage(['role' => 'administrator'], 'GET'),
]);
$_GET = [];
checkPaddle(str_contains($adminDetails, 'Eligible plans') && str_contains($adminDetails, 'name="plans[]"')
    && str_contains($adminDetails, 'data-pressed="true"') && str_contains($adminDetails, 'data-discount-add-member')
    && !str_contains($adminDetails, 'data-discount-members-environment') && !str_contains($adminDetails, 'Paddle mappings'),
    'Expected the complimentary details page to manage targeting locally.');

$admin->exec('ALTER TABLE users ADD COLUMN avatar_version BIGINT UNSIGNED NOT NULL DEFAULT 0');
$admin->exec('CREATE TABLE rights_reviewers (user_id BIGINT UNSIGNED PRIMARY KEY)');
$claimDir = $site . '/public/complimentary';
mkdir($claimDir, 0700, true);
copy($root . '/public/complimentary/index.php', $claimDir . '/index.php');
$runner = $site . '/app/claim-fixture.php';
$scheduled = $create('COMPNOTICELATER', ['eligibility' => 'selected', 'members' => '4',
    'starts_at' => gmdate('Y-m-d\TH:i', time() + 3600)]);
syncCustomerCampaignNotifications(1);
syncCustomerCampaignNotifications(1);
syncCustomerCampaignNotifications(3);
syncCustomerCampaignNotifications(4);
$notice = query('SELECT id, read_at FROM customer_notifications WHERE recipient_id=1 AND campaign_id=?', [$campaign])->fetchAll();
checkPaddle(count($notice) === 1 && $notice[0]['read_at'] === null, 'An eligible unread notification must be issued once.');
$noticeId = (string) $notice[0]['id'];
checkPaddle(!query('SELECT 1 FROM customer_notifications WHERE recipient_id=3 OR campaign_id=?', [$scheduled])->fetchColumn(),
    'An ineligible member or a scheduled campaign was notified early.');
query('UPDATE discount_campaigns SET starts_at=UTC_TIMESTAMP() WHERE id=?', [$scheduled]);
syncCustomerCampaignNotifications(4);
checkPaddle((bool) query('SELECT 1 FROM customer_notifications WHERE recipient_id=4 AND campaign_id=?', [$scheduled])->fetchColumn(),
    'A scheduled campaign did not produce a notification once it opened.');
file_put_contents($runner, <<<'PHP'
<?php
session_save_path(dirname(__DIR__) . '/config');
session_name('quotes_review');
session_start();
if ($argv[2] !== 'guest') {
    $_SESSION = ['user_id' => $argv[2] === 'choice' ? 2 : 1, 'access_version' => 1, 'csrf' => 'fixture-claim-token'];
}
$session = session_id();
session_write_close();
$_COOKIE['quotes_review'] = $session;
$_SERVER['REQUEST_METHOD'] = $argv[1];
$_POST = ['csrf' => $argv[3], 'code' => $argv[2] === 'choice' ? 'COMPCHOICE' : 'COMPPLUS12',
    'plan' => $argv[4], 'intent' => $argv[5], 'notification' => $argv[6]];
require dirname(__DIR__) . '/public/complimentary/index.php';
PHP
);
$renderClaim = static function (string $method, string $actor, string $csrf = 'fixture-claim-token',
    string $plan = '', string $intent = 'claim', string $notification = '') use ($runner): string {
    $process = proc_open([PHP_BINARY, '-d', 'disable_functions=curl_init,curl_exec',
        '-d', 'display_errors=stderr', $runner, $method, $actor, $csrf, $plan, $intent, $notification],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $body = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    checkPaddle(proc_close($process) === 0 && $errors === '', 'Claim page handler failed: ' . $errors);
    return $body;
};
try {
    $guest = $renderClaim('POST', 'guest');
    checkPaddle(str_contains($guest, 'Sign in with a customer account') && !str_contains($guest, '<form'), 'Guest claim was not denied.');
    checkPaddle($renderClaim('GET', 'member') === '', 'Old claim URL should redirect to Pricing.');
    checkPaddle(str_contains($renderClaim('POST', 'choice', intent: 'preview', notification: $noticeId), 'unavailable'),
        'A notification must belong to the signed-in member.');
    $preview = json_decode($renderClaim('POST', 'member', intent: 'preview', notification: $noticeId), true, flags: JSON_THROW_ON_ERROR);
    checkPaddle(count($preview['choices']) === 1 && $preview['months'] === 12 && complimentaryCurrentAccess(1) === null,
        'Opening the notification should preview the campaign without granting access.');
    syncCustomerCampaignNotifications(1);
    checkPaddle((bool) query('SELECT read_at FROM customer_notifications WHERE id=?', [$noticeId])->fetchColumn(),
        'The opened notification must stay read after eligibility is refreshed.');
    checkPaddle(str_contains($renderClaim('POST', 'member', 'wrong-token'), 'This session changed'), 'Expected CSRF rejection.');
    $confirmation = $renderClaim('POST', 'member', plan: $plus, notification: $noticeId);
    $current = complimentaryCurrentAccess(1);
    checkPaddle($current !== null, 'Claim page POST did not create access.');
    $endLabel = complimentaryAccessEndLabel($current['ends_at']);
    checkPaddle(str_contains($confirmation, $endLabel), 'The modal claim confirmation did not show the access end date.');
    $billing = $view($root . '/app/views/customer-billing.php', ['customerId' => 1, 'showBillingHistory' => false]);
    checkPaddle(str_contains($billing, $endLabel), 'Billing did not show the same access end date.');
    $planChoice = json_decode($renderClaim('POST', 'choice', intent: 'preview'), true, flags: JSON_THROW_ON_ERROR);
    checkPaddle(count($planChoice['choices']) === 2
        && complimentaryCurrentAccess(2) === null, 'The multi-plan campaign must show choices without granting access.');
    checkPaddle(str_contains($renderClaim('POST', 'choice', plan: '0'), 'no longer available')
        && complimentaryCurrentAccess(2) === null, 'A plan outside the choices must be rejected.');
    checkPaddle(str_contains($renderClaim('POST', 'choice', plan: $pro), 'Pro') && complimentaryCurrentAccess(2)['plan_id'] === $pro,
        'The chosen Pro plan was not granted.');
    transaction(static function () use ($multi, $plus): void {
        $record = query('SELECT * FROM discount_campaigns WHERE id=? FOR UPDATE', [$multi])->fetch();
        complimentaryCampaignSaveTargets($record, ['plans' => [$plus]]);
    });
    $denied(static fn() => complimentaryClaim(4, 'COMPCHOICE', $pro), 'no longer available', 409);
    $repeat = complimentaryClaim(2, 'COMPCHOICE', $plus);
    checkPaddle($repeat['plan_id'] === $pro && $repeat['already_claimed'],
        'Retargeting must affect future grants only.');
} finally {
    unlink($claimDir . '/index.php');
    rmdir($claimDir);
    rmdir($site . '/public');
}

$grant = complimentaryClaim(1, ' compplus12 ');
checkPaddle($grant['already_claimed'] && $grant['plan_id'] === $plus, 'Expected to find the existing Plus grant.');
checkPaddle($grant['ends_at'] === query('SELECT DATE_ADD(claimed_at, INTERVAL 12 MONTH)
    FROM complimentary_access_claims WHERE campaign_id=? AND user_id=1', [$campaign])->fetchColumn(),
    'Expected exactly 12 calendar months.');
checkPaddle(customerPlan(1) === $plus && customerPlanLabel($plus, 1) === $plusOffer['label'], 'Plus is effective and labeled.');
checkPaddle(customerMediaQuotaBytes(1) === commercePlanIncludedStorage($plus, $plusOffer) * 1_000_000_000, 'Plus storage is effective.');
foreach (commercePlanCapabilities($plusOffer) as $feature) {
    checkPaddle(customerHasCapability(1, $feature), 'A Plus feature was not granted.');
}
$retry = complimentaryClaim(1, 'COMPPLUS12');
checkPaddle($retry['already_claimed'] && $retry['ends_at'] === $grant['ends_at'], 'Duplicate claim altered the original access term.');
$denied(static fn() => complimentaryClaim(4, 'COMPPLUS12'), 'unavailable');
$create('COMPOVERLAP');
$denied(static fn() => complimentaryClaim(1, 'COMPOVERLAP'), 'already has', 409);
$create('COMPFUTURE', ['starts_at' => gmdate('Y-m-d\TH:i', time() + 3600)]);
$denied(static fn() => complimentaryClaim(4, 'COMPFUTURE'), 'unavailable');
$create('COMPEXPIRED', ['expires_at' => gmdate('Y-m-d\TH:i', time() - 1800)]);
$denied(static fn() => complimentaryClaim(4, 'COMPEXPIRED'), 'unavailable');
$archived = $create('COMPARCHIVED');
query('UPDATE discount_campaigns SET archived=TRUE WHERE id=?', [$archived]);
$denied(static fn() => complimentaryClaim(4, 'COMPARCHIVED'), 'unavailable');

$admin->query("SELECT GET_LOCK('quotes-complimentary-4', 0)")->fetchColumn();
try {
    $denied(static fn() => complimentaryClaim(4, 'COMPOVERLAP'), 'already being processed', 409);
} finally {
    $admin->query("SELECT RELEASE_LOCK('quotes-complimentary-4')")->fetchColumn();
}
$denied(static fn() => paddleIssueCheckout(4, $plus, 'sandbox', request: static function (): never {
    throw new RuntimeException('A complimentary code reached the provider.');
}, discountCode: 'COMPPLUS12'), 'Claim complimentary access');
checkPaddle($providerRows() === $providerBefore, 'Complimentary operations changed provider-facing records.');

$paidGrant = complimentaryClaim(4, 'COMPCHOICE');
$proOffer = paddleCommerceCatalog('live')['plans'][$pro] ?? null;
checkPaddle($proOffer !== null && $paidGrant['plan_id'] === $plus, 'Expected a Plus grant and a separate Live Pro offer.');
query("INSERT INTO paddle_live_accounts (user_id, subscription_id, subscription_customer, subscription_status, plan_offer_id, base_storage_gb)
    VALUES (4,?,?,'active',?,5)", ['sub_' . str_repeat('e', 26), 'ctm_' . str_repeat('e', 26), $proOffer]);
checkPaddle(customerPlan(4) === $pro && customerMediaQuotaBytes(4) === 5_000_000_000, 'Paid Pro did not take precedence.');
$admin->exec('UPDATE complimentary_access_claims SET claimed_at=UTC_TIMESTAMP()-INTERVAL 13 MONTH, ends_at=UTC_TIMESTAMP()-INTERVAL 1 MONTH');
checkPaddle(customerPlan(1) === commerceDefaultPlanId() && complimentaryCurrentAccess(1) === null, 'The unpaid member did not revert to Free.');
checkPaddle(customerPlan(4) === $pro && complimentaryCurrentAccess(4) === null, 'Expiry affected the paid Pro plan.');
$denied(static fn() => complimentaryClaim(1, 'COMPPLUS12'), 'already claimed', 409);
query('DELETE FROM paddle_live_accounts WHERE user_id=4');
fwrite(STDOUT, "Complimentary fixture: Admin form, signed-in claim page, Billing end date, 12-month Plus, eligibility, windows, cap, same-member lock, idempotency, expiry, paid precedence and zero provider writes passed\n");
