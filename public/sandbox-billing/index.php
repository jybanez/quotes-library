<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('zend.exception_ignore_args', '1');
$root = dirname(__DIR__, 2);
require $root . '/app/common.php';
require $root . '/app/http.php';
require $root . '/app/customer-area.php';
require $root . '/app/customer-billing.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && array_key_exists('_ptxn', $_GET)) {
    $legacyPaymentEnvironment = 'sandbox';
    require $root . '/app/views/paddle-payment-link.php';
    return;
}
header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin');
$pagePolicy = "default-src 'self'; style-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'";
header('Content-Security-Policy: ' . $pagePolicy);

try {
    $settings = paddleSandboxSettings();
    if ($settings === null || !paddleSandboxRequestOriginMatches($settings)) {
        throw new InputError('Page not found.', 404);
    }
    session_cache_limiter('');
    startQuotesSession();
    $user = currentUser();
    if (($user['role'] ?? null) !== 'customer') {
        throw new InputError('Page not found.', 404);
    }
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    $userId = (int) $user['id'];
    if (($_GET['activation'] ?? null) === '1') {
        if ($method !== 'GET') {
            header('Allow: GET');
            throw new InputError('Method not allowed.', 405);
        }
        if (!hash_equals(csrf(), $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
            throw new InputError('This session changed. Reload the page and try again.', 403);
        }
        session_write_close();
        $entitlement = paddleSandboxEntitlement($userId);
        reply(['plan' => $entitlement['plan_product_id'] ?? null, 'storageUnits' => (int) ($entitlement['storage_units'] ?? 0),
            'storageGB' => (int) ($entitlement['storage_gb'] ?? 0)]);
    }
    $planKey = customerPlan($userId);
    $change = input($_GET, 'change', 8);
    if ($change === '' && !isset($_GET['recover']) && paddleSandboxNewCheckoutSettings() === null) {
        throw new InputError('New checkout is currently unavailable.', 404);
    }
    $plans = sandboxPlanOffers();
    $planLabels = sandboxPlanLabels();
    $parent = customerSandboxPlanOfferId($userId);
    $storageOffers = $change === 'storage' ? sandboxStorageOffers($planKey, $parent) : [];
    if (in_array($change, ['upgrade', 'storage'], true) && ($_GET['modal'] ?? null) === '1') {
        if ($method !== 'POST') {
            header('Allow: POST');
            throw new InputError('Method not allowed.', 405);
        }
        if (!hash_equals(csrf(), $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
            throw new InputError('This session changed. Reload the page and try again.', 403);
        }
        $intent = input($_POST, 'intent', 8, true);
        if ($intent === 'preview') {
            $quantity = $change === 'storage' ? paddleSandboxAdditionalStorage($_POST) : 0;
            $offer = $change === 'storage' ? paddleSandboxStorageOfferInput($_POST) : null;
            $target = $change === 'upgrade' ? input($_POST, 'plan', 48, true) : null;
            [$quote, $token] = paddleSandboxStoreQuote($userId, $settings, $change, $quantity, $offer, $target);
            $preview = ['token' => $token, 'rows' => paddleSandboxQuoteDisplay($quote), 'scheduled' => $quote['schedule'] !== null];
            if ($change === 'upgrade') {
                $preview['offerLabel'] = $quote['offer_label'];
                $preview['offerPlan'] = $quote['offer_plan'];
            }
            if ($change === 'storage') {
                $preview['additionalGB'] = $quote['additional_gb'];
                $preview['storageUnits'] = $quote['storage_units'];
                $preview['storageGB'] = $quote['storage_gb'];
            }
            reply($preview);
        }
        if ($intent === 'confirm') {
            paddleSandboxSubmitQuote($userId, $settings, $change, input($_POST, 'quote', 64, true));
            reply(['ok' => true]);
        }
        throw new InputError('Choose preview or confirm.');
    }
    if ($method === 'POST' && $change === '') {
        if (!hash_equals(csrf(), $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
            throw new InputError('This session changed. Reload the page and try again.', 403);
        }
        if (!commerceUsesDefaultPlan($planKey)) {
            throw new InputError('Your plan already includes a subscription. Use Billing to manage it.', 409);
        }
        reply(paddleSandboxCheckout($userId, input($_POST, 'plan', 48, true), country: commercePricingCountry($_POST['country'] ?? null)));
    }
    if (!in_array($method, ['GET', 'POST'], true)) {
        header('Allow: GET, POST');
        throw new InputError('Method not allowed.', 405);
    }
    $escape = static fn(string|int $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $plan = customerPlanLabel($planKey, $userId);
    $recovering = isset($_GET['recover']);
    $chosenPlan = input($_GET, 'plan', 48);
    $upgradeOffers = $change === 'upgrade' && $method === 'GET' ? customerSandboxUpgradeOffers($userId, $settings) : [];
    $upgradePlan = isset($upgradeOffers[$chosenPlan]) ? $chosenPlan : (count($upgradeOffers) === 1 ? (string) array_key_first($upgradeOffers) : null);
    $pricingCountry = commercePricingCountry($_GET['country'] ?? null);
    $autoCheckout = commerceUsesDefaultPlan($planKey) && isset($plans[$chosenPlan]);
    $quote = $token = $changeNotice = $changeError = null;
    if ($change !== '') {
        if (!in_array($change, ['upgrade', 'storage'], true) || $recovering) {
            throw new InputError('Page not found.', 404);
        }
        try {
            paddleSandboxChangeAccount($userId, $settings);
            if ($change === 'upgrade' && $method === 'GET' && !$upgradeOffers) {
                throw new InputError('This subscription has no available upgrade.', 403);
            }
            if ($method === 'POST') {
                if (!hash_equals(csrf(), input($_POST, 'csrf', 128, true))) {
                    throw new InputError('This session changed. Reload the page and try again.', 403);
                }
                $intent = input($_POST, 'intent', 8, true);
                if ($intent === 'preview') {
                    $quantity = $change === 'storage' ? paddleSandboxAdditionalStorage($_POST) : 0;
                    $offer = $change === 'storage' ? paddleSandboxStorageOfferInput($_POST) : null;
                    $target = $change === 'upgrade' ? input($_POST, 'plan', 48, true) : null;
                    [$quote, $token] = paddleSandboxStoreQuote($userId, $settings, $change, $quantity, $offer, $target);
                } elseif ($intent === 'confirm') {
                    paddleSandboxSubmitQuote($userId, $settings, $change, input($_POST, 'quote', 64, true));
                    $changeNotice = 'Paddle Sandbox accepted the change. Billing will reflect it after verification.';
                } else {
                    throw new InputError('Choose preview or confirm.');
                }
            }
        } catch (InputError $error) {
            http_response_code($error->status);
            $changeError = $error->getMessage();
        }
    }
    $recoveryId = $recoveryError = null;
    if ($recovering) {
        try {
            $recoveryId = customerSandboxRecoveryTransaction($userId, input($_GET, 'recover', 30, true));
        } catch (InputError $error) {
            http_response_code($error->status);
            $recoveryError = $error->getMessage();
        }
    }
    $hasOverlay = $recoveryId !== null || (!$recovering && $change === '' && commerceUsesDefaultPlan($planKey));
    if ($hasOverlay) {
        header('Content-Security-Policy: ' . $pagePolicy . paddleSandboxOverlayPolicy());
    }
    $title = match (true) {
        $recovering => 'Pay subscription invoice',
        $change === 'upgrade' => $quote !== null ? 'Upgrade to ' . $quote['offer_label'] : 'Subscription upgrade',
        $change === 'storage' => 'Add Extra Storage',
        default => 'Paddle Sandbox checkout',
    };
    header('Content-Type: text/html; charset=UTF-8');
} catch (InputError $error) {
    reply(['error' => $error->getMessage()], $error->status);
} catch (Throwable $error) {
    error_log('Quotes Paddle Sandbox checkout: ' . get_class($error));
    reply(['error' => 'Sandbox checkout is unavailable.'], 503);
}
?>
<!doctype html>
<html lang="en" class="quotes-theme" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $escape($title) ?> | Quotes Library</title>
    <link rel="stylesheet" href="/assets/helpers/helpers.ui.bundle.min.css?v=0.21.343" data-ui-bundle="ui">
    <link rel="stylesheet" href="/assets/public-library.css">
    <?php require dirname(__DIR__, 2) . '/app/views/quotation-head.php'; ?>
    <link rel="stylesheet" href="/assets/paddle-sandbox.css?v=2">
    <?php if ($hasOverlay): ?>
        <script defer src="/assets/paddle-sandbox.js?v=0.21.343-navbar"></script>
    <?php endif ?>
</head>
<body>
    <main class="sandbox-billing-page">
    <section class="sandbox-billing-card" aria-labelledby="sandbox-billing-title" data-sandbox-checkout
        <?php if ($hasOverlay): ?>
            data-client-token="<?= $escape($settings['client_token']) ?>"
            data-csrf="<?= $escape(csrf()) ?>" data-pricing-country="<?= $escape($pricingCountry) ?>"<?= $autoCheckout ? ' data-auto-plan="' . $escape($chosenPlan) . '"' : '' ?>
        <?php endif ?>>
        <div class="sandbox-billing-brand">
            <img src="/assets/quotation/quotation-app-icon-180.png" width="36" height="36" alt="">
            <span>Quotes Library</span>
        </div>
        <h1 id="sandbox-billing-title"><?= $escape($title) ?></h1>
        <p class="sandbox-billing-test"><strong>Test mode.</strong> Use only Paddle Sandbox test cards.</p>
        <p class="sandbox-billing-plan">Current plan <strong><?= $escape($plan) ?></strong></p>
        <?php if ($change !== ''): ?>
            <?php if ($changeError !== null): ?><p class="sandbox-billing-feedback" role="alert"><?= $escape($changeError) ?></p><?php endif ?>
            <?php if ($changeNotice !== null): ?>
                <p class="sandbox-billing-feedback" role="status"><?= $escape($changeNotice) ?></p>
            <?php elseif ($quote !== null): ?>
                <?php if ($change === 'storage'): ?><p><?= $quote['additional'] * 5 ?> GB additional storage for this subscription.</p><?php endif ?>
                <dl class="sandbox-billing-totals">
                    <?php foreach (paddleSandboxQuoteDisplay($quote) as $label => $value): ?>
                        <div><dt><?= $escape($label) ?></dt><dd><?= $escape($value) ?></dd></div>
                    <?php endforeach ?>
                </dl>
                <form method="post">
                    <input type="hidden" name="csrf" value="<?= $escape(csrf()) ?>">
                    <input type="hidden" name="quote" value="<?= $escape($token) ?>">
                    <button class="ui-button ui-button-primary" name="intent" value="confirm">Confirm subscription change</button>
                </form>
            <?php elseif (in_array(http_response_code(), [200, 409, 422, 503], true)): ?>
                <?php if ($change === 'upgrade' && $method === 'POST') $upgradeOffers = customerSandboxUpgradeOffers($userId, $settings); ?>
                <?php if ($change !== 'upgrade' || $upgradeOffers): ?>
                <form method="post">
                    <input type="hidden" name="csrf" value="<?= $escape(csrf()) ?>">
                    <?php if ($change === 'upgrade'): ?>
                        <label class="sandbox-billing-quantity">Plan
                            <select name="plan" required>
                                <?php foreach ($upgradeOffers as $key => $offer): ?>
                                    <option value="<?= $escape($key) ?>"<?= $upgradePlan === $key ? ' selected' : '' ?>><?= $escape($offer['label']) ?></option>
                                <?php endforeach ?>
                            </select>
                        </label>
                    <?php elseif ($change === 'storage'): ?>
                        <label class="sandbox-billing-quantity">Storage size
                            <select name="offer" required>
                                <?php foreach ($storageOffers as $offer): ?>
                                    <option value="<?= (int) $offer['id'] ?>"><?= $escape($offer['gb'] . ' GB · ' . $offer['price']) ?></option>
                                <?php endforeach ?>
                            </select>
                        </label>
                        <label class="sandbox-billing-quantity">Extra Storage units
                            <input type="number" name="quantity" min="1" max="<?= PADDLE_SANDBOX_STORAGE_MAX ?>" value="1" required>
                        </label>
                    <?php endif ?>
                    <button class="ui-button ui-button-primary" name="intent" value="preview">Preview subscription change</button>
                </form>
                <?php endif ?>
            <?php endif ?>
        <?php elseif ($recovering): ?>
            <?php if ($recoveryId !== null): ?>
                <button class="ui-button ui-button-primary" type="button" data-checkout-recovery="<?= $escape($recoveryId) ?>">Open payment checkout</button>
            <?php else: ?>
                <p class="sandbox-billing-feedback" role="alert"><?= $escape($recoveryError) ?></p>
            <?php endif ?>
        <?php elseif (commerceUsesDefaultPlan($planKey)): ?>
            <div class="sandbox-billing-choices">
            <?php foreach (array_keys($plans) as $key):
                $price = commerceOfferUnitPrice(sandboxPlanOffer((string) $key), $pricingCountry);
            ?>
                <button class="ui-button<?= $key === $chosenPlan ? ' ui-button-primary' : '' ?>" type="button" data-checkout-plan="<?= $escape($key) ?>">
                    Test <?= $escape($planLabels[$key]) ?> checkout
                    (<?= $escape(commerceMoneyLabel($price['currency_code'], $price['amount'])) ?> per month)
                </button>
            <?php endforeach ?>
            </div>
        <?php else: ?>
            <p>Use Billing to change or manage your Sandbox subscription.</p>
        <?php endif ?>
        <?php if ($hasOverlay): ?><p class="sandbox-billing-feedback" role="status" data-checkout-status></p><?php endif ?>
        <nav class="sandbox-billing-links" aria-label="Billing navigation">
            <a href="/pricing/">View Pricing</a>
            <a href="/dashboard/?section=billing">View Billing</a>
        </nav>
    </section>
    </main>
</body>
</html>
