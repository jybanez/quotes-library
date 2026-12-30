<?php
declare(strict_types=1);

if (is_file(dirname(__DIR__) . '/config/maintenance.flag')) {
    http_response_code(503);
    header('Cache-Control: no-store');
    header('Retry-After: 60');
    header('Content-Type: text/plain; charset=UTF-8');
    exit('The Quotes back office is temporarily paused for maintenance.');
}

$action = $_GET['action'] ?? null;
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if ($action === null && ($_GET['page'] ?? null) === 'api-manual'
    && in_array($method, ['GET', 'HEAD'], true)) {
    header('Location: /api-manual/', true, 301);
    exit;
}

[$requestPath, $queryString] = array_pad(explode('?', $_SERVER['REQUEST_URI'] ?? '', 2), 2, '');
$cleanPage = match ($requestPath) {
    '/index.php' => '/',
    '/dashboard/index.php' => '/dashboard/',
    default => null,
};
if ($action === null && $cleanPage !== null && in_array($method, ['GET', 'HEAD'], true)
    && strtolower($_SERVER['HTTP_HOST'] ?? '') === 'quotes.wizaya.com'
    && strtolower($_SERVER['HTTPS'] ?? '') === 'on') {
    header('Location: ' . $cleanPage . ($queryString !== '' ? '?' . $queryString : ''), true, 308);
    exit;
}
if ($action === null && !defined('QUOTES_DASHBOARD_PAGE')
    && $requestPath === '/'
    && in_array($method, ['GET', 'HEAD'], true)
    && strtolower($_SERVER['HTTP_HOST'] ?? '') === 'quotes.wizaya.com'
    && strtolower($_SERVER['HTTPS'] ?? '') === 'on') {
    require __DIR__ . '/library/index.php';
    return;
}

require dirname(__DIR__) . '/app/common.php';
require dirname(__DIR__) . '/app/intake.php';
require dirname(__DIR__) . '/app/review.php';
require dirname(__DIR__) . '/app/publisher.php';
require dirname(__DIR__) . '/app/catalog-signing.php';
require dirname(__DIR__) . '/app/catalog.php';
require dirname(__DIR__) . '/app/http.php';
require dirname(__DIR__) . '/app/api-keys.php';
require dirname(__DIR__) . '/app/team-library.php';
require dirname(__DIR__) . '/app/research-library.php';
require dirname(__DIR__) . '/app/website-publication.php';
require dirname(__DIR__) . '/app/quote-engagement.php';
require dirname(__DIR__) . '/app/reflection-reports.php';
require dirname(__DIR__) . '/app/public-collection-comments.php';
require dirname(__DIR__) . '/app/public-library.php';
require_once dirname(__DIR__) . '/app/public-sources.php';
require dirname(__DIR__) . '/app/customer-area.php';
require dirname(__DIR__) . '/app/customer-billing.php';
require dirname(__DIR__) . '/app/customer-google.php';
require dirname(__DIR__) . '/app/customer-collections.php';
require dirname(__DIR__) . '/app/customer-media.php';
require dirname(__DIR__) . '/app/customer-music.php';
require dirname(__DIR__) . '/app/admin-area.php';

ini_set('display_errors', '0');
ini_set('zend.exception_ignore_args', '1');
startQuotesSession();
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
$dashboardPolicy = "default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; media-src 'self' blob:; object-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'";
header('Content-Security-Policy: ' . $dashboardPolicy . "; script-src 'self';");

try {
    $user = currentUser();
    if (($user['role'] ?? null) !== 'administrator' && !in_array($action, ['login', 'logout', 'account-avatar'], true)
        && ($user !== null || $action !== null) && managedServerConfiguration()['maintenance_enabled']) {
        header('Retry-After: 60');
        if ($action !== null) {
            reply(['error' => 'The Quotes back office is temporarily paused for maintenance.'], 503);
        }
        http_response_code(503);
        exit('The Quotes back office is temporarily paused for maintenance.');
    }
    if ($action !== null) {
        dispatch(input($_GET, 'action', 30, true), $user);
    }
    if (!$user && defined('QUOTES_DASHBOARD_PAGE')) {
        header('Location: /?auth=sign-in', true, 302);
        exit;
    }
    if (defined('QUOTES_DASHBOARD_PAGE') && ($user['role'] ?? null) !== 'customer'
        && ($_GET['section'] ?? null) === 'api-keys' && in_array($method, ['GET', 'HEAD'], true)) {
        header('Location: /pricing/pro/', true, 302);
        exit;
    }
    $customerSection = 'dashboard';
    $adminSection = null;
    if (defined('QUOTES_DASHBOARD_PAGE') && ($user['role'] ?? null) === 'administrator') {
        $adminSection = input($_GET, 'section', 24) ?: 'admin-users';
        $adminPage = match ($adminSection) {
            'admin-users' => adminUsersPage($user, $method),
            'admin-products' => adminProductsPage($user, $method),
            'admin-discounts' => adminDiscountsPage($user, $method),
            'admin-feature-library' => adminFeatureLibraryPage($user, $method),
            'admin-system-settings' => adminSystemSettingsPage($user, $method),
            default => throw new InputError('Admin page not found.', 404),
        };
    } elseif (defined('QUOTES_DASHBOARD_PAGE') && in_array($_GET['section'] ?? null, ['admin-users', 'admin-products', 'admin-discounts', 'admin-feature-library', 'admin-system-settings'], true)) {
        throw new InputError('Administrator access is required.', 403);
    } elseif ($user && $user['role'] === 'customer') {
        $customerId = (int) $user['id'];
        $customerSection = input($_GET, 'section', 24) ?: 'dashboard';
        if (!in_array($customerSection, ['dashboard', 'reacted', 'reflections', 'notifications', 'collections', 'personal-quotes', 'quote-cards', 'api-keys', 'media-storage', 'billing'], true)) {
            throw new InputError('Customer page not found.', 404);
        }
        $customerMenu = customerAreaMenu($customerId);
        $accountPlan = customerPlan($customerId);
        $showBillingHistory = $accountPlan !== 'free' || customerSandboxBillingBinding($customerId) !== null;
        $hasLiveBillingPortal = customerLiveBillingCustomer($customerId) !== null;
        $hasSandboxBillingPortal = customerSandboxPortalBinding($customerId) !== null;
        $hasBillingPortal = $hasLiveBillingPortal || $hasSandboxBillingPortal;
        $customerNavigation = customerAreaNavigation($customerMenu, $accountPlan, $showBillingHistory, $hasBillingPortal);
        if ($accountPlan === 'free' && in_array($method, ['GET', 'HEAD'], true)) {
            if ($customerSection === 'media-storage') {
                header('Location: /dashboard/', true, 302);
                exit;
            }
            if ($customerSection === 'billing' && !$showBillingHistory && !$hasBillingPortal && !customerSignupPlan(input($_GET, 'plan', 48))) {
                header('Location: /pricing/', true, 302);
                exit;
            }
        }
        $customerPageLocked = $customerMenu[$customerSection]['locked'];
        $unreadOnly = $customerSection === 'notifications' && ($_GET['filter'] ?? '') === 'unread';
        $activityScope = customerActivityScope();
        $customerPage = min(1000, positiveId($_GET['page'] ?? 1));
        if ($customerSection === 'collections') {
            $canCreateCollections = !$customerPageLocked;
            if ($canCreateCollections || $method === 'POST' || isset($_GET['collection'])) {
                $collectionPage = prepareCustomerCollections($activityScope, $customerId, $customerPage, $method);
            } elseif (in_array($method, ['GET', 'HEAD'], true)) {
                $customerPageLocked = false;
                $collectionPage = ['collection' => null, 'rows' => [], 'errorMessage' => ''];
            } else {
                throw new InputError('Method not allowed.', 405);
            }
        } elseif ($method === 'POST') {
            $intent = $_POST['intent'] ?? null;
            if ($customerSection !== 'notifications' || !in_array($intent, ['mark-read', 'open-notification'], true)) {
                throw new InputError('Method not allowed.', 405);
            }
            $provided = $_POST['csrf'] ?? null;
            if (!is_string($provided) || !hash_equals(csrf(), $provided)) {
                throw new InputError('This session changed. Reload the page and try again.', 403);
            }
            if ($intent === 'open-notification') {
                $id = positiveId($_POST['notification_id'] ?? null);
                $notice = customerNotificationRows($activityScope, $customerId, id: $id)[0] ?? null;
                if ($notice === null) {
                    throw new InputError('Notification not found.', 404);
                }
                markCustomerNotificationsRead($customerId, $id);
                header('Location: ' . customerNotificationTarget($notice), true, 303);
            } else {
                markCustomerNotificationsRead($customerId);
                header('Location: /dashboard/?section=notifications' . ($unreadOnly ? '&filter=unread' : ''), true, 303);
            }
            exit;
        }
        $customerCounts = customerActivityCounts($activityScope, $customerId);
        if ($customerSection === 'billing') {
            $billingCheckoutLive = customerLivePurchasePlans($customerId) ? paddleLiveNewCheckoutSettings() : null;
            $billingCheckoutSandbox = commerceUsesDefaultPlan(customerBasePlan($customerId)) ? paddleSandboxNewCheckoutSettings() : null;
            if ($billingCheckoutSandbox !== null && !paddleSandboxRequestOriginMatches($billingCheckoutSandbox)) {
                $billingCheckoutSandbox = null;
            }
            try {
                $sandboxBilling = customerSandboxBilling($customerId, input($_GET, 'billing_after', 30));
                $paddle = isset($sandboxBilling['actions']['payment-method']) && defined('QUOTES_DASHBOARD_PAGE')
                    ? paddleSandboxSettings() : null;
                if ($paddle !== null && paddleSandboxRequestOriginMatches($paddle)) {
                    $billingPaddleToken = $paddle['client_token'];
                }
            } catch (InputError $error) {
                if ($error->status !== 503) {
                    throw $error;
                }
                $billingNotice = $error->getMessage();
            }
            if ($billingCheckoutLive !== null) {
                header('Content-Security-Policy: ' . $dashboardPolicy . paddleLiveOverlayPolicy(isset($billingPaddleToken)));
            } elseif ($billingCheckoutSandbox !== null || isset($billingPaddleToken)) {
                header('Content-Security-Policy: ' . $dashboardPolicy . paddleSandboxOverlayPolicy());
            }
        }
        if ($customerSection === 'media-storage') {
            $mediaStorage = customerMediaOverview($customerId);
        }
        $customerRows = match ($customerSection) {
            'reacted', 'reflections' => customerActivityRows($activityScope, $customerId, $customerSection, $customerPage),
            'notifications' => customerNotificationRows($activityScope, $customerId, $customerPage, $unreadOnly),
            default => [],
        };
        if ($customerPageLocked) {
            http_response_code(403);
        }
    } elseif (defined('QUOTES_DASHBOARD_PAGE') && isset($_GET['section'])) {
        throw new InputError('Customer access is required.', 403);
    }
    $categories = isReviewer($user) ? categoryList() : [];
} catch (InputError $error) {
    reply(['error' => $error->getMessage()], $error->status);
} catch (Throwable $error) {
    error_log('Quotes back office: ' . get_class($error) . ' [' . $error->getCode() . ']');
    if ($action !== null) {
        reply(['error' => 'The back office could not complete the request.'], 500);
    }
    http_response_code(503);
    exit('The back office is temporarily unavailable.');
}

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!doctype html>
<html lang="en" class="quotes-theme" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf()) ?>">
    <title><?= e(match ($adminSection) {
        'admin-users' => 'Users & Roles', 'admin-products' => 'Products',
        'admin-discounts' => 'Discounts', 'admin-feature-library' => 'Feature Library', 'admin-system-settings' => 'System Settings',
        default => $customerMenu[$customerSection]['label'] ?? 'Dashboard',
    }) ?> | Wizaya Quotes Library</title>
    <link rel="modulepreload" href="/assets/helpers/helpers.ui.bundle.min.js?v=0.21.349">
    <link rel="stylesheet" href="/assets/helpers/helpers.ui.bundle.min.css?v=0.21.349" data-ui-bundle="ui">
    <link rel="stylesheet" href="/assets/office.css?v=543">
    <?php require __DIR__ . '/../app/views/quotation-head.php'; ?>
    <link rel="stylesheet" href="/assets/customer-area.css?v=personal-quotes-layout">
    <?php if (($customerSection ?? null) === 'collections'): ?>
        <link rel="stylesheet" href="/assets/collection-cover.css?v=1">
    <?php endif ?>
    <?php if ($adminSection !== null): ?><link rel="stylesheet" href="/assets/admin-area.css?v=discount-member-remove"><?php endif ?>
    <?php if ($adminSection === 'admin-feature-library'): ?>
        <link rel="stylesheet" href="/assets/admin-feature-library.css?v=7">
        <script type="module" src="/assets/admin-feature-library.js?v=0.21.349-navbar"></script>
    <?php endif ?>
    <?php if ($customerSection === 'billing'): ?><script type="module" src="/assets/customer-billing.js?v=shared-checkout-helper347"></script><?php endif ?>
    <?php if (isset($collectionPage)): ?>
        <link rel="stylesheet" href="/assets/quote-player.css?v=12">
        <script type="module" src="/assets/collection-slideshow.js?v=0.21.349-navbar"></script>
    <?php endif ?>
    <?php if ($customerSection === 'media-storage'): ?><link rel="stylesheet" href="/assets/sandbox-upgrade.css?v=1"><?php endif ?>
    <script type="module" src="/assets/office.js?v=personal-quotes-layout"></script>
    <script type="module" src="/assets/complimentary-claim.js?v=1-helper347"></script>
</head>
<body data-access="<?= !$user ? 'guest' : e($user['role']) ?>"
    <?php if ($user): ?>data-account-name="<?= e($user['full_name'] ?? '') ?>" data-account-email="<?= e($user['email']) ?>"
        data-account-avatar-version="<?= e($user['avatar_version'] ?? '') ?>"
        data-account-plan="<?= e(customerPlanLabel($accountPlan ?? customerPlan((int) $user['id']), (int) $user['id'])) ?>"
        <?php if ($user['role'] === 'customer'): ?>
            <?php if ($accountPlan !== 'free'): ?>
                data-account-media-quota-bytes="<?= customerMediaQuotaBytes((int) $user['id']) ?>"
            <?php endif ?>
            <?php $planActions = customerPlanActions($customerId); ?>
            data-account-can-upgrade="<?= $planActions['canUpgrade'] ? '1' : '0' ?>"
            data-account-can-manage-subscription="<?= $planActions['canManageSubscription'] ? '1' : '0' ?>"
            data-account-google-connection="<?= e(quotesGoogleConnection($user) ?? '') ?>"
            data-account-member-profile-path="<?= e(enabledMemberProfilePath((int) $user['id']) ?? '') ?>"
        <?php endif ?>
    <?php endif ?>
    data-rights-authority="<?= isReviewer($user) && $user['rights_authority'] ? 'yes' : 'no' ?>">
<header id="navbar" class="quotes-office-header"<?php if (isset($customerMenu)): ?>
    data-customer-nav="<?= e(jsonValue(['customerMenu' => $customerNavigation, 'customerSection' => $customerSection,
        'unread' => (int) $customerCounts['unread'], 'collections' => '/collections/', 'sources' => webSourcesPath()])) ?>"<?php endif ?>
    <?php if ($adminSection !== null): ?>data-admin-nav="<?= e(jsonValue(['adminMenu' => adminNavigation($user),
        'adminSection' => $adminSection])) ?>"<?php endif ?>></header>
<main class="workspace<?= match ($adminSection) {
    'admin-system-settings' => ' workspace--system-settings',
    'admin-feature-library' => ' workspace--feature-library',
    'admin-discounts' => empty($adminPage['selected']) || $adminPage['duplicate'] ? ' workspace--admin-records' : ' workspace--discount-details',
    'admin-products' => ($adminPage['selected'] ?? null) === null ? ' workspace--products-catalog' : ' workspace--product-details',
    default => '',
} ?>">
    <noscript><p class="form-error" role="alert">JavaScript is required to load the dashboard controls.</p></noscript>
    <?php $showStaffResources = defined('QUOTES_DASHBOARD_PAGE') && teamLibraryAuthorized($user)
        && !in_array($adminSection, ['admin-system-settings', 'admin-feature-library', 'admin-products'], true); ?>
    <?php if ($showStaffResources && ($researchGeneration = researchLibraryGeneration()) !== null): ?>
        <section aria-label="Library research preview">
            <?php if (researchLibraryActive($user, $researchGeneration)): ?>
                <a class="portal-link" href="/">Return to staff research preview</a>
            <?php else: ?>
                <form method="post" action="/research-mode/">
                    <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
                    <button type="submit" class="primary" name="mode" value="enter">Enter staff research preview</button>
                </form>
            <?php endif ?>
        </section>
    <?php endif ?>
    <?php if ($showStaffResources && teamLibraryEnabled()): ?>
        <nav aria-label="Team resources"><a class="portal-link" href="/team-preview/">Open team test catalog</a></nav>
    <?php endif ?>
    <?php if (!$user): ?>
        <section class="intro">
            <h1>Wizaya Quotes Library</h1>
            <p>Editorial back office</p>
            <button type="button" id="sign-in" class="primary" data-auth="sign-in">Sign in</button>
        </section>
    <?php elseif ($adminSection !== null): ?>
        <?php require dirname(__DIR__) . '/app/views/' . $adminSection . '.php'; ?>
    <?php elseif ($user['role'] === 'publisher'): ?>
        <section class="intro"><div><h1>Publisher eligibility preview</h1><p>Wizaya Quotes Library</p></div></section>
        <section id="website-publication" class="panel">
            <h2>Website publication</h2>
            <p>A Publisher can publish after a Reviewer verifies the source and attribution and approves the quote editorially.
                A Reviewer with the rights grant must also record current <strong>Public website display</strong> rights for the selected territory.</p>
            <p>Choose <strong>Eligible to publish</strong> to show quotes that meet all three requirements. Choose <strong>All quotes</strong> to see each blocker and who can address it.</p>
            <form class="office-form preview-scope">
                <label>Website territory<select name="country" required>
                    <?php foreach (WEBSITE_TERRITORIES as $code => $label): ?>
                        <option value="<?= e($code) ?>"><?= e($label) ?> · English</option>
                    <?php endforeach ?>
                </select></label>
                <label>Show<select name="result">
                    <option value="all">All quotes</option>
                    <option value="eligible">Eligible to publish</option>
                    <option value="excluded">Ineligible</option>
                </select></label>
                <button class="primary" disabled>Check website eligibility</button>
            </form>
            <p data-website-status role="status"></p>
            <p data-website-delivery></p>
            <div data-website-results></div>
        </section>
        <section id="publisher-preview" class="panel">
            <form id="preview-scope" class="office-form preview-scope">
                <label>Country<select name="country" required></select></label>
                <label>Language<select name="language" required></select></label>
                <label>Distribution use<select name="use" required></select></label>
                <label>Show<select name="result">
                    <option value="all">All quotes</option>
                    <option value="eligible">Eligible</option>
                    <option value="excluded">Excluded</option>
                </select></label>
                <button class="primary" disabled>Run preview</button>
            </form>
            <p id="preview-total" aria-live="polite"></p>
            <h2>Coverage by category</h2>
            <div id="preview-coverage" class="report-scroll"></div>
            <h2>Quote eligibility</h2>
            <div id="preview-quotes"></div>
            <section id="catalog-operations">
                <h2>Catalog releases</h2>
                <p id="catalog-scope"></p>
                <div class="catalog-actions">
                    <button type="button" class="primary" id="create-release" disabled>Create signed release</button>
                    <a id="download-feed" hidden>Download signed revocation feed</a>
                </div>
                <div id="release-list" class="report-scroll"></div>
                <h3>Corrections and withdrawals</h3>
                <form id="revocation-form" class="office-form">
                    <label>Released quote number<input name="quote_id" required pattern="[0-9]+" inputmode="numeric" maxlength="20"></label>
                    <label>Catalog action<select name="event_type" required>
                        <option value="corrected">Correction</option>
                        <option value="restricted">Restriction</option>
                        <option value="withdrawn">Withdrawal</option>
                    </select></label>
                    <label>Internal reason<textarea name="reason" rows="2" maxlength="5000" required></textarea></label>
                    <label>Client-facing notice<textarea name="notice" rows="2" maxlength="500" required></textarea></label>
                    <button class="primary" disabled>Record catalog event</button>
                </form>
                <p id="catalog-feedback" aria-live="polite"></p>
                <ul id="catalog-audit"></ul>
            </section>
        </section>
    <?php elseif ($user['role'] === 'customer'): ?>
        <?php require dirname(__DIR__) . '/app/views/customer-area.php'; ?>
    <?php elseif (!isReviewer($user)): ?>
        <section class="intro">
            <h1>This account has no back-office workflow</h1>
            <p>You are signed in as <?= e($user['email']) ?>.</p>
        </section>
    <?php else: ?>
        <section class="intro">
            <div><h1>Candidate review</h1><p>Wizaya Quotes Library</p></div>
            <button type="button" id="new-candidate" class="primary" disabled>New candidate</button>
        </section>
        <div id="workspace-tabs"></div>
        <section class="panel" aria-labelledby="personal-quote-review-heading" data-personal-quote-review>
            <h2 id="personal-quote-review-heading">Personal quote submissions</h2>
            <button type="button" class="ui-button" data-review-refresh>Refresh submissions</button>
            <p role="status" data-review-status></p>
            <div data-review-list></div>
            <button type="button" class="ui-button" data-review-more hidden>Load more</button>
            <template data-review-fields>
                <label>Category<select name="category" class="ui-input">
                    <option value="">Choose a category</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= e($category['id']) ?>"><?= e($category['label']) ?></option>
                    <?php endforeach ?>
                </select></label>
                <label>Language tag<input name="language" class="ui-input" maxlength="12" value="en"></label>
            </template>
        </section>
        <section class="panel" aria-labelledby="reflection-reports-heading" data-reflection-reports>
            <h2 id="reflection-reports-heading">Reflection reports</h2>
            <button type="button" class="primary" data-refresh-reports>Refresh reports</button>
            <p role="status" data-report-feedback></p>
            <ol id="reflection-report-list"></ol>
        </section>
        <section class="panel" aria-labelledby="collection-comment-reports-heading" data-collection-comment-reports>
            <h2 id="collection-comment-reports-heading">Collection comment reports</h2>
            <button type="button" class="primary" data-refresh-reports>Refresh reports</button>
            <p role="status" data-report-feedback></p>
            <ol></ol>
        </section>
        <template id="queue-panel"><div id="queue-grid"></div></template>
        <template id="import-panel">
            <div class="panel">
                <h2>Import an annual catalog</h2>
                <p>Upload one research Markdown catalog to preview its candidate IDs, original authors and row errors.</p>
                <div id="catalog-uploader"></div>
                <div id="import-report" aria-live="polite"></div>
                <h3>Recent import reports</h3>
                <ul id="batch-history"></ul>
            </div>
        </template>
        <template id="new-form">
            <form class="office-form">
                <label>Exact quote wording<textarea name="exact_text" required maxlength="10000" rows="4"></textarea></label>
                <label>Research author label<input name="research_author_label" maxlength="255"></label>
                <label>Category<select name="category" required><option value="">Choose a category</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= e($category['id']) ?>"><?= e($category['label']) ?></option>
                    <?php endforeach ?>
                </select></label>
                <label>Language tag<input name="language" required maxlength="12" value="en"></label>
                <p class="form-error" role="alert"></p>
                <button class="primary">Save candidate</button>
            </form>
        </template>
    <?php endif ?>
    <p id="office-error" class="form-error" role="alert"></p>
</main>
<?php
$footerSignedIn = $user !== null;
$footerCompact = true;
require dirname(__DIR__) . '/app/views/quotation-footer.php';
?>
</body>
</html>
