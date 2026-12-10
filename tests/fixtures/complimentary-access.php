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
        'label' => 'Synthetic complimentary Plus', 'code' => $code, 'access_plan' => $plus, 'access_months' => '12',
        'starts_at' => gmdate('Y-m-d\TH:i', time() - 3600), 'eligibility' => 'anyone',
    ]);
    return (int) db()->lastInsertId();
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
$_GET = ['type' => 'complimentary'];
$adminForm = $view($root . '/app/views/admin-discounts.php', [
    'adminPage' => adminDiscountsPage(['role' => 'administrator'], 'GET'),
]);
$_GET = [];
checkPaddle(str_contains($adminForm, 'name="access_months"') && str_contains($adminForm, 'name="usage_limit"')
    && !str_contains($adminForm, 'name="amount"'), 'Expected the complimentary admin form.');

$admin->exec('ALTER TABLE users ADD COLUMN avatar_version BIGINT UNSIGNED NOT NULL DEFAULT 0');
$admin->exec('CREATE TABLE rights_reviewers (user_id BIGINT UNSIGNED PRIMARY KEY)');
$claimDir = $site . '/public/complimentary';
mkdir($claimDir, 0700, true);
copy($root . '/public/complimentary/index.php', $claimDir . '/index.php');
$runner = $site . '/app/claim-fixture.php';
file_put_contents($runner, <<<'PHP'
<?php
session_save_path(dirname(__DIR__) . '/config');
session_name('quotes_review');
session_start();
if ($argv[2] === 'member') {
    $_SESSION = ['user_id' => 1, 'access_version' => 1, 'csrf' => 'fixture-claim-token'];
}
$session = session_id();
session_write_close();
$_COOKIE['quotes_review'] = $session;
$_SERVER['REQUEST_METHOD'] = $argv[1];
$_POST = ['csrf' => $argv[3], 'code' => 'COMPPLUS12'];
require dirname(__DIR__) . '/public/complimentary/index.php';
PHP
);
$renderClaim = static function (string $method, string $actor, string $csrf = 'fixture-claim-token') use ($runner): string {
    $process = proc_open([PHP_BINARY, '-d', 'disable_functions=curl_init,curl_exec',
        '-d', 'display_errors=stderr', $runner, $method, $actor, $csrf], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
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
    $form = $renderClaim('GET', 'member');
    checkPaddle(str_contains($form, 'name="code"') && str_contains($form, 'No payment details are required')
        && !str_contains($form, '<script'), 'Claim form should require only a campaign code.');
    checkPaddle(str_contains($renderClaim('POST', 'member', 'wrong-token'), 'This session changed'), 'Expected CSRF rejection.');
    checkPaddle($renderClaim('POST', 'member') === '', 'Expected a successful claim redirect.');
    $current = complimentaryCurrentAccess(1);
    checkPaddle($current !== null, 'Claim page POST did not create access.');
    $endLabel = complimentaryAccessEndLabel($current['ends_at']);
    checkPaddle(str_contains($renderClaim('GET', 'member'), $endLabel), 'The claim page did not show the access end date.');
    $billing = $view($root . '/app/views/customer-billing.php', ['customerId' => 1, 'showBillingHistory' => false]);
    checkPaddle(str_contains($billing, $endLabel), 'Billing did not show the same access end date.');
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

$paidGrant = complimentaryClaim(4, 'COMPOVERLAP');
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
