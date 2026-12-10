<?php
declare(strict_types=1);

require_once __DIR__ . '/billing-mail.php';
require_once __DIR__ . '/admin-paddle-customer.php';
require_once __DIR__ . '/admin-discounts.php';
require_once __DIR__ . '/admin-product-pricing.php';
require_once __DIR__ . '/admin-catalog-sync.php';
require_once __DIR__ . '/admin-product-list.php';
require_once __DIR__ . '/admin-feature-library.php';
require_once __DIR__ . '/admin-plan-features.php';
require_once __DIR__ . '/admin-plan-addons.php';
require_once __DIR__ . '/admin-regional-pricing.php';
require_once __DIR__ . '/admin-product-copy.php';
require_once __DIR__ . '/admin-plan-capabilities.php';

const QUOTES_ACCOUNT_ROLES = [
    'administrator' => 'Administrator', 'reviewer' => 'Reviewer', 'publisher' => 'Publisher', 'customer' => 'Customer',
];

function adminNavigation(?array $user): ?array
{
    if (($user['role'] ?? null) !== 'administrator') {
        return null;
    }
    return [
        ['id' => 'admin-users', 'label' => 'Users & Roles', 'path' => '/dashboard/?section=admin-users'],
        ['id' => 'admin-products', 'label' => 'Products', 'path' => '/dashboard/?section=admin-products'],
        ['id' => 'admin-discounts', 'label' => 'Discounts', 'path' => '/dashboard/?section=admin-discounts'],
        ['id' => 'admin-feature-library', 'label' => 'Feature Library', 'path' => '/dashboard/?section=admin-feature-library'],
        ['id' => 'admin-system-settings', 'label' => 'System Settings', 'path' => '/dashboard/?section=admin-system-settings'],
    ];
}

function adminUsersPage(array $actor, string $method): array
{
    $id = isset($_GET['user']) ? positiveId($_GET['user']) : null;
    $term = input($_GET, 'q', 254);
    $page = isset($_GET['page']) ? min(100000, positiveId($_GET['page'])) : 1;
    $url = static fn(array $params = []): string => '/dashboard/?' . http_build_query(
        $params + ['section' => 'admin-users', 'q' => $term, 'page' => $page], '', '&', PHP_QUERY_RFC3986);
    $selected = $id === null ? null : query('SELECT u.id, u.email, u.full_name, u.role, u.active, u.access_version,
        EXISTS (SELECT 1 FROM rights_reviewers r WHERE r.user_id = u.id) AS rights_authority
        FROM users u WHERE u.id = ?', [$id])->fetch();
    if ($id !== null && !$selected) {
        throw new InputError('Account not found.', 404);
    }
    $notice = $_SESSION['admin_users_notice'] ?? null;
    unset($_SESSION['admin_users_notice']);
    $error = null;
    if ($method === 'POST') {
        try {
            adminVerifyForm();
            if (($_POST['intent'] ?? null) === 'link-paddle-customer') {
                if (!$selected || $selected['role'] !== 'customer' || !$selected['active']) {
                    throw new InputError('Choose an active customer account.', 404);
                }
                $environment = input($_POST, 'environment', 7, true);
                $customerId = input($_POST, 'paddle_customer_id', 30);
                $linked = adminLinkPaddleCustomer($actor, $selected, $environment, $customerId);
                $_SESSION['admin_users_notice'] = $linked ? 'Paddle customer verified and synced.'
                    : 'No Paddle customer matched the Quotes email.';
                $location = $url(['user' => $id]);
                if (adminModalRequest()) {
                    reply(['ok' => true, 'location' => $location]);
                }
                header('Location: ' . $location, true, 303);
                exit;
            }
            $role = input($_POST, 'role', 16, true);
            $active = input($_POST, 'active', 1, true);
            $rights = ($_POST['rights_authority'] ?? null) === '1';
            $version = filter_var($_POST['access_version'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($id === null || $version === false || !isset(QUOTES_ACCOUNT_ROLES[$role]) || !in_array($active, ['0', '1'], true)) {
                throw new InputError('Choose a valid account role and status.');
            }
            if ($rights && ($role !== 'reviewer' || $active !== '1')) {
                throw new InputError('Rights authority requires an active reviewer account. Clear the rights grant to change this role or deactivate the account.');
            }
            $result = transaction(static function () use ($actor, $id, $version, $role, $active, $rights): string {
                $change = query('CALL quotes_admin_update_user(?, ?, ?, ?, ?, ?, ?)',
                    [(int) $actor['id'], (int) $actor['access_version'], $id, $version, $role, (int) $active, (int) $rights]);
                $status = $change->fetchColumn();
                $change->closeCursor();
                return $status;
            });
            $_SESSION['admin_users_notice'] = match ($result) {
                'updated' => 'Account access updated.',
                'unchanged' => 'Account access is already up to date.',
                'stale' => throw new InputError('Account access changed. Review the current values and try again.', 409),
                default => throw new InputError('You can’t change your own access or update this account.', 403),
            };
            if (adminModalRequest()) {
                reply(['ok' => true, 'location' => $url()]);
            }
            header('Location: ' . $url(['user' => $id]), true, 303);
            exit;
        } catch (InputError $exception) {
            if (adminModalRequest()) {
                reply(['error' => $exception->getMessage()], $exception->status);
            }
            http_response_code($exception->status);
            $error = $exception->getMessage();
        }
    }
    $offset = ($page - 1) * 25;
    $rows = query("SELECT id, email, full_name, role, active FROM users
        WHERE (? = '' OR LOCATE(?, email) > 0 OR LOCATE(?, full_name) > 0)
        ORDER BY id DESC LIMIT 26 OFFSET $offset", [$term, strtolower($term), $term])->fetchAll();
    $events = $selected ? query('SELECT e.created_at, e.previous_access, e.new_access, u.email AS actor_email
        FROM admin_user_events e JOIN users u ON u.id = e.actor_id WHERE e.user_id = ? ORDER BY e.id DESC LIMIT 10', [$id])->fetchAll() : [];
    $paddleLinks = $selected && $selected['role'] === 'customer' && $selected['active']
        ? adminPaddleCustomerLinks((int) $selected['id']) : null;
    $paddleCustomerMode = billingCheckoutSettings(paddleSandboxConfiguration())['mode'];
    return compact('selected', 'rows', 'events', 'term', 'page', 'url', 'error', 'notice', 'paddleLinks', 'paddleCustomerMode');
}

function adminVerifyForm(): void
{
    $token = $_POST['csrf'] ?? null;
    if (!is_string($token) || !hash_equals(csrf(), $token)) {
        throw new InputError('This session changed. Reload the page and try again.', 403);
    }
}

function adminModalRequest(): bool
{
    return ($_SERVER['HTTP_ACCEPT'] ?? null) === 'application/json';
}

function adminAccessSummary(string $json): string
{
    $access = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    return QUOTES_ACCOUNT_ROLES[$access['role']] . ' · ' . ($access['active'] ? 'Active' : 'Inactive')
        . ($access['rights'] ? ' · Rights authority' : '');
}

function adminProductsPage(array $actor, string $method): array
{
    $path = '/dashboard/?section=admin-products';
    $productId = input($_GET, 'product', 20);
    if ($productId !== '' && !commerceProductId($productId)) {
        throw new InputError('Product not found.', 404);
    }
    $error = null;
    $formValues = null;
    $settings = paddleSandboxSettings();
    if ($settings !== null && !paddleSandboxRequestOriginMatches($settings)) {
        $settings = null;
    }
    $fixtureIds = sandboxCatalogFixtureIds();
    if (($_GET['features'] ?? null) === '1') {
        adminPlanFeaturesRequest($actor, $productId, $method, $settings !== null);
    }
    if (($_GET['addons'] ?? null) === '1') {
        adminPlanAddonRequest($actor, $productId, $method, $settings !== null);
    }
    if (($_GET['subscription_plans'] ?? null) === '1') {
        adminAddonPlansRequest($actor, $productId, $method, $settings !== null);
    }
    if (($_GET['pricing'] ?? null) === '1') {
        adminRegionalPricingRequest($actor, $productId, $method, $settings, $fixtureIds);
    }
    if (($_GET['copy'] ?? null) === '1') {
        adminProductCopyRequest($actor, $productId, $method, $settings !== null, $fixtureIds);
    }
    if (($_GET['capabilities'] ?? null) === '1') {
        adminPlanCapabilitiesRequest($actor, $productId, $method, $settings, $fixtureIds);
    }
    if (($_GET['catalog'] ?? null) === '1') {
        if ($method === 'POST') {
            adminProductOrderRequest($actor, $settings === null ? $fixtureIds : []);
        }
        if ($method !== 'GET') {
            throw new InputError('Method not allowed.', 405);
        }
        session_write_close();
        reply(transaction(fn() => adminProductCatalogBatch($settings !== null, $fixtureIds)));
    }
    $notice = $_SESSION['admin_products_notice'] ?? null;
    unset($_SESSION['admin_products_notice']);
    $editDraft = ($_GET['draft'] ?? null) === '1';
    $newKind = ($_GET['kind'] ?? null) === 'addon' ? 'addon' : 'subscription';
    if ($method === 'POST') {
        try {
            adminVerifyForm();
            $label = input($_POST, 'label', 100, true);
            $version = filter_var($_POST['version'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($version === false || ($productId === '' ? $version !== 0 : $version === 0)) {
                throw new InputError('Enter a valid product version.');
            }
            if ($settings === null && in_array($productId, $fixtureIds, true)) {
                throw new InputError('Product not found.', 404);
            }
            $submittedKind = input($_POST, 'kind', 16);
            $base = $productId === '' ? null : adminProductEditorVersionRecord($productId, $version);
            if ($productId !== '' && $base === null) {
                throw new InputError('This product version is unavailable. Reopen the editor.', 409);
            }
            $kind = $base['kind'] ?? input($_GET, 'kind', 16);
            if ($kind === '') {
                $kind = $submittedKind ?: 'subscription';
            }
            if (!in_array($kind, ['subscription', 'addon'], true) || ($submittedKind !== '' && $submittedKind !== $kind)) {
                throw new InputError('Open the editor for this product type and try again.');
            }
            $editSource = $editorPricing = $subtype = null;
            if ($kind === 'subscription' || $base !== null) {
                [$current, $published] = adminProductCurrentEntries($settings !== null);
                $editSource = adminProductEditorSource($productId, $base, $current[$productId] ?? null, $editDraft);
                $editorPricing = adminProductEditorPricing($editSource, $published[$productId] ?? null);
            }
            if ($kind === 'subscription') {
                [$gb, $pricing] = adminSubscriptionEditorPricing($_POST, $editSource, $editorPricing);
            } else {
                [$subtype,$gb,$pricing] = adminAddonEditorPricing($_POST, $base, $editorPricing);
            }
            $status = input($_POST, 'status', 8, true);
            $previousStatus = input($_POST, 'previous_status', 8, true);
            if (!in_array($status, ['active', 'inactive', 'retired'], true)
                || !in_array($previousStatus, ['active', 'inactive', 'retired'], true)) {
                throw new InputError('Choose a product status.');
            }
            $terms = null;
            if ($kind === 'subscription' && !commerceUsesDefaultPlan($productId)) {
                if ($editSource === null) {
                    $options = $_POST['capabilities'] ?? [];
                    $allowed = array_keys(ADMIN_PLAN_CAPABILITY_LABELS);
                    if (!is_array($options) || array_filter($options, static fn($value): bool => !in_array($value, $allowed, true))) {
                        throw new InputError('Choose valid capabilities.');
                    }
                    $terms = ['capabilities' => array_values(array_intersect($allowed, $options)), 'upgrade_product_id' => null];
                } else {
                    $storedTerms = adminEditablePlanTerms($productId, (int) $editSource['id']);
                    $terms = ['capabilities' => commercePlanCapabilities($storedTerms), 'upgrade_product_id' => $storedTerms['upgrade_product_id'] ?? null];
                }
            }
            $copy = commerceProductCopy($editSource ?? null);
            $copy['caption'] = str_replace(["\r\n", "\r", "\n"], ' ', input($_POST, 'caption', 120));
            $copyGuard = null;
            if ($base !== null) {
                $copyRevision = input($_POST, 'copy_revision', 64);
                if (!hash_equals(adminCopyRevision((int) ($editSource['id'] ?? 0), commerceProductCopy($editSource)), $copyRevision)) {
                    throw new InputError('Product copy changed. Reopen the editor before saving.', 409);
                }
                $copyGuard = static function () use ($productId, $base, $settings, $editDraft, $copyRevision): void {
                    if ($settings !== null) {
                        sandboxCatalog(refresh: true);
                    } else {
                        currentProducts(refresh: true);
                    }
                    [$current] = adminProductCurrentEntries($settings !== null);
                    $record = adminProductEditorSource($productId,
                        adminProductEditorVersionRecord($productId, (int) $base['id']), $current[$productId] ?? null, $editDraft);
                    if (!hash_equals(adminCopyRevision((int) ($record['id'] ?? 0), commerceProductCopy($record)), $copyRevision)) {
                        throw new InputError('Product copy changed. Reopen the editor before saving.', 409);
                    }
                };
            }
            $publish = $kind !== 'addon' || $pricing['billing_cycle'] !== null;
            $savedId = $productId;
            if ($savedId === '') {
                if ($publish && $settings === null) {
                    throw new InputError('The payment provider is unavailable here. Open the configured Sandbox site and retry.', 503);
                }
                [$savedId, $version] = adminCreateCatalogDraft($actor, input($_POST, 'create_token', 32, true),
                    $kind, $label, $gb, $pricing);
            }
            $savedNotice = adminSaveCatalogProduct($actor, $savedId, $kind, $version, $label, $gb,
                $pricing, $settings, terms: $terms, status: $status, previousStatus: $previousStatus,
                publish: $publish, copy: $copy, automatic: $publish,
                copyGuard: $copyGuard, addonSubtype: $subtype);
            $destination = $path . '&product=' . rawurlencode($savedId);
            $saved = ['ok' => true, 'id' => $savedId, 'location' => $destination];
            if ($productId !== '' && adminModalRequest() && ($_POST['product_overlay'] ?? null) === '1') {
                reply($saved + ['notice' => $savedNotice]);
            }
            $_SESSION['admin_products_notice'] = $savedNotice;
            if (adminModalRequest()) {
                reply($saved);
            }
            header('Location: ' . $destination, true, 303);
            exit;
        } catch (InputError $exception) {
            if (adminModalRequest()) {
                reply(['error' => $exception->getMessage()], $exception->status);
            }
            http_response_code($exception->status);
            $error = $exception->getMessage();
            if ($exception->status === 422 || ($productId === '' && $exception->status === 503)) {
                $formValues = array_filter($_POST, 'is_string');
                $formValues['capabilities'] = (array) ($_POST['capabilities'] ?? []);
            }
        }
    }
    $products = $productId === '' ? [] : query("SELECT CAST(p.id AS CHAR) AS product_id, p.is_default_free, p.kind, p.sub_kind, p.status AS product_status, v.id, v.label, v.state, v.monthly_usd_cents, v.storage_gb, v.pricing, c.caption, c.summary, c.details
        FROM commerce_products p JOIN commerce_product_versions v ON v.id = (
            SELECT MAX(latest.id) FROM commerce_product_versions latest WHERE latest.product_id = p.id)
        LEFT JOIN commerce_product_copy c ON c.version_id=v.id
        ORDER BY p.kind, v.label, p.id")->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
    if ($productId !== '' && !isset($products[$productId])) {
        throw new InputError('Product not found.', 404);
    }
    $selected = $products[$productId] ?? null;
    $isDefaultFree = !empty($selected['is_default_free']);
    if (($selected['kind'] ?? null) === 'license' || ($settings === null && in_array($productId, $fixtureIds, true))) {
        throw new InputError('Product not found.', 404);
    }
    $new = $productId === '' && (($_GET['new'] ?? null) === '1' || $formValues !== null);
    $edit = $selected !== null && (($_GET['edit'] ?? null) === '1' || $method === 'POST');
    if ($edit && ($selected['sub_kind'] ?? null) === 'license') {
        throw new InputError('This License is available for history only.', 409);
    }
    $editorProduct = $selected;
    if ($edit) {
        [$current] = adminProductCurrentEntries($settings !== null);
        $editorProduct = adminProductEditorSource($productId, $selected, $current[$productId] ?? null, $editDraft);
    }
    $addonSubtypeLocked = $edit && $selected['kind'] === 'addon' && adminAddonHasOfferHistory($productId);
    $sync = $selected === null ? [] : query('SELECT version_id,status,error_message FROM commerce_sandbox_sync WHERE product_id=CAST(CAST(? AS CHAR) AS UNSIGNED)',
        [$productId])->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
    $history = $selected === null ? [] : query('SELECT id, label, state, created_at FROM commerce_product_versions
        WHERE product_id=CAST(CAST(? AS CHAR) AS UNSIGNED) ORDER BY id DESC', [$productId])->fetchAll();
    $sandboxEnabled = $settings !== null;
    $productId = $selected === null ? null : $productId;
    return compact('path', 'productId', 'isDefaultFree', 'products', 'selected', 'new', 'edit', 'formValues', 'error', 'notice',
        'sandboxEnabled', 'sync', 'fixtureIds', 'newKind', 'history', 'editDraft', 'editorProduct', 'addonSubtypeLocked');
}

function adminProductEditorVersionRecord(string $productId, int $version): ?array
{
    return query('SELECT v.*, p.kind, p.sub_kind, c.caption, c.summary, c.details FROM commerce_product_versions v
        JOIN commerce_products p ON p.id=v.product_id
        LEFT JOIN commerce_product_copy c ON c.version_id=v.id WHERE v.product_id=CAST(CAST(? AS CHAR) AS UNSIGNED) AND v.id=?',
        [$productId, $version])->fetch() ?: null;
}

function adminProductEditorSource(string $productId, ?array $version, ?array $listing, bool $editDraft): ?array
{
    $publishedVersion = (int) ($listing['presentation_version'] ?? $listing['source_version'] ?? 0);
    if ($editDraft || $publishedVersion === 0 || $version === null || $publishedVersion >= (int) $version['id']
        || $version['state'] !== 'draft') {
        return $version;
    }
    $job = query('SELECT status FROM commerce_sandbox_sync WHERE version_id=?', [(int) $version['id']])->fetch() ?: null;
    return adminProductHasDraft($version, $listing, $job)
        ? adminProductEditorVersionRecord($productId, $publishedVersion) ?? $version
        : $version;
}

function adminSystemSettingsPage(array $actor, string $method): array
{
    $path = '/dashboard/?section=admin-system-settings';
    $settings = systemSettings();
    $managed = managedServerConfiguration();
    $smtp = billingSmtpSettings();
    $edit = $_GET['edit'] ?? null;
    $googleClient = quotesGoogleCredentials();
    $googleReady = $googleClient !== null;
    $paddle = null;
    try {
        $paddle = paddleSandboxConfiguration();
        $paddleStatus = ($paddle['enabled'] ?? false) ? 'Configured' : 'Off';
    } catch (RuntimeException) {
        $paddleStatus = 'Needs attention';
    }
    $checkout = billingCheckoutSettings($paddle);
    $paddleLive = json_decode(managedServerCredential('paddle_live') ?? '{}', true, flags: JSON_THROW_ON_ERROR);
    $notice = $_SESSION['admin_system_settings_notice'] ?? null;
    unset($_SESSION['admin_system_settings_notice']);
    $error = null;
    if ($method === 'POST') {
        try {
            adminVerifyForm();
            if ($edit !== 'server') {
                throw new InputError('Reopen System Settings to use the current editor.', 409);
            }
            if (($_GET['unlock'] ?? null) === '1') {
                adminUnlockServerConfiguration($actor);
            }
            if (($_GET['test_mail'] ?? null) === '1') {
                adminSendTestMail($actor, (int) $managed['version']);
            }
            if (isset($_GET['reveal'])) {
                adminRevealServerCredential($actor, $googleClient, $paddle, $paddleLive, (int) $managed['version']);
            }
            adminSaveServerConfiguration($actor, $googleClient, $paddle, $paddleLive);
        } catch (InputError $exception) {
            if (adminModalRequest()) {
                reply(['error' => $exception->getMessage()], $exception->status);
            }
            http_response_code($exception->status);
            $error = $exception->getMessage();
        }
    }
    $server = [
        'Database' => 'Connected',
        'Google OAuth client' => $googleReady ? 'Configured' : 'Unavailable',
        'Checkout environment' => billingCheckoutLabel($checkout),
        'Paddle Sandbox connection' => $paddleStatus,
        'Billing email sender' => $managed['billing_sender_email'] ?? 'Sender setup required',
        'Billing SMTP' => $smtp['host'] !== '' ? 'Connection settings saved' : 'Host setup required',
        'Catalog signing key' => $managed['catalog_signing'] !== null || is_readable(catalogKeyLocation()) ? 'Present' : 'Unavailable',
        'Back-office and API maintenance' => $managed['maintenance_enabled'] ? 'On' : 'Off',
    ];
    $googleEnabled = $googleReady && systemGoogleSignInEnabled();
    $history = adminSystemSettingsHistory();
    $serverVersion = (int) $managed['version'];
    $maintenance = (bool) $managed['maintenance_enabled'];
    $integrations = [
        'google_client_id' => $googleClient['client_id'] ?? '',
        'checkout' => $checkout,
        'paddle_api_key_saved' => !empty($paddle['api_key']),
        'paddle_client_token_saved' => !empty($paddle['client_token']),
        'paddle_webhook_secret_saved' => !empty($paddle['webhook_secret']),
        'paddle_live_api_key_saved' => !empty($paddleLive['api_key']),
        'paddle_live_client_token_saved' => !empty($paddleLive['client_token']),
        'paddle_live_webhook_secret_saved' => !empty($paddleLive['webhook_secret']),
        'billing_sender_email' => $managed['billing_sender_email'] ?? '',
        'billing_sender_name' => $managed['billing_sender_name'] ?? '',
        'smtp_password_saved' => $managed['billing_smtp_password'] !== null,
    ];
    return compact('path', 'settings', 'googleEnabled', 'googleReady', 'notice', 'error', 'server', 'history',
        'edit', 'serverVersion', 'maintenance', 'integrations', 'smtp');
}

function adminServerConfigurationUpload(string $field): ?string
{
    $upload = $_FILES[$field] ?? null;
    if ($upload === null || ($upload['error'] ?? null) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (($upload['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($upload['tmp_name'] ?? null)
        || !is_uploaded_file($upload['tmp_name'])) {
        throw new InputError('The configuration file could not be uploaded.');
    }
    $bytes = file_get_contents($upload['tmp_name'], false, null, 0, 32769);
    if (!is_string($bytes) || $bytes === '' || strlen($bytes) > 32768) {
        throw new InputError('Choose a non-empty configuration file up to 32 KB.');
    }
    return $bytes;
}

function adminGoogleConfiguration(?array $existing): ?string
{
    $clientId = input($_POST, 'google_client_id', 256);
    $secret = input($_POST, 'google_client_secret', 512);
    if ($clientId === ($existing['client_id'] ?? '') && ($secret === '' || $secret === ($existing['client_secret'] ?? null))) {
        return null;
    }
    if (!preg_match('/\A[a-z0-9-]+\.apps\.googleusercontent\.com\z/iD', $clientId) || $secret === '') {
        throw new InputError('In Authentication, enter a Google OAuth client ID and its client secret.');
    }
    return protectServerConfiguration('google_oauth', jsonValue(['web' => [
        'client_id' => $clientId, 'client_secret' => $secret, 'redirect_uris' => [QUOTES_GOOGLE_CALLBACK],
    ]]));
}

function adminBillingCheckoutInput(array $input): array
{
    $gateway = $input['checkout_gateway'] ?? null;
    $mode = $input['checkout_mode'] ?? null;
    $enabled = $input['checkout_enabled'] ?? null;
    if ($gateway !== 'paddle' || !in_array($mode, ['sandbox', 'live'], true) || !in_array($enabled, ['0', '1'], true)) {
        throw new InputError('In Billing, choose a payment gateway, mode, and checkout status.');
    }
    return ['gateway' => $gateway, 'mode' => $mode, 'enabled' => $enabled === '1'];
}

function adminPaddleConfiguration(?array $existing, bool $enableSandbox): ?string
{
    $settings = $existing ?? ['enabled' => false];
    $next = $settings;
    // Keep the Sandbox connection available for subscriptions and webhooks after pausing new checkout.
    $next['enabled'] = (bool) ($settings['enabled'] ?? false) || $enableSandbox;
    unset($next['test_user_ids']);
    foreach (['api_key', 'client_token', 'webhook_secret'] as $field) {
        $value = input($_POST, 'paddle_' . $field, 1024);
        if ($value !== '') {
            if (($field === 'api_key' && !str_starts_with($value, 'pdl_sdbx_apikey_'))
                || ($field === 'client_token' && !str_starts_with($value, 'test_'))
                || ($field === 'webhook_secret' && strlen($value) < 16)) {
                throw new InputError('In Billing, provide valid Sandbox credentials in the Sandbox column.');
            }
            $next[$field] = $value;
        }
    }
    if ($next === $settings) {
        return null;
    }
    $next['checkout_origin'] ??= 'https://quotes.wizaya.com';
    try {
        paddleSandboxParseConfiguration(jsonValue($next));
    } catch (RuntimeException) {
        throw new InputError('In Billing, provide the Sandbox API key, client token and webhook secret.');
    }
    return protectServerConfiguration('paddle_sandbox', jsonValue($next));
}

function adminPaddleLiveConfiguration(array $existing): ?string
{
    $next = $existing;
    foreach (['api_key', 'client_token', 'webhook_secret'] as $field) {
        $value = input($_POST, 'paddle_live_' . $field, 1024);
        if ($value === '') {
            continue;
        }
        $valid = match ($field) {
            'api_key' => str_starts_with($value, 'pdl_live_apikey_') && strlen($value) > strlen('pdl_live_apikey_'),
            'client_token' => str_starts_with($value, 'live_') && strlen($value) > strlen('live_'),
            'webhook_secret' => strlen($value) >= 16,
        };
        if (!$valid) {
            throw new InputError('In Billing, provide valid Live credentials in the Live column.');
        }
        $next[$field] = $value;
    }
    return $next === $existing ? null : protectServerConfiguration('paddle_live', jsonValue($next));
}

function adminRequireSecureServerConfiguration(): void
{
    if (strtolower($_SERVER['HTTPS'] ?? '') !== 'on') {
        throw new InputError('Editing System Settings requires HTTPS.', 403);
    }
}

function adminBillingEmailSender(array $managed): array
{
    if (!array_key_exists('billing_sender_email', $_POST) && !array_key_exists('billing_sender_name', $_POST)) {
        return [null, null];
    }
    $address = input($_POST, 'billing_sender_email', 254);
    $name = input($_POST, 'billing_sender_name', 100);
    if (($address !== '' || $name !== '') && !filter_var($address, FILTER_VALIDATE_EMAIL)) {
        throw new InputError('In Mail, enter a valid sender email address.');
    }
    if (preg_match('/\p{Cc}/u', $name)) {
        throw new InputError('In Mail, enter a sender name on one line.');
    }
    if ($address === ($managed['billing_sender_email'] ?? '') && $name === ($managed['billing_sender_name'] ?? '')) {
        return [null, null];
    }
    return [$address, $name];
}

function adminBillingSmtpConfiguration(array $managed): array
{
    if (!array_key_exists('smtp_host', $_POST)) {
        return [null, 0, null];
    }
    $host = input($_POST, 'smtp_host', 253);
    if ($host !== '' && !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
        && !filter_var($host, FILTER_VALIDATE_IP)) {
        throw new InputError('In Mail, enter a hostname or IP address for the SMTP host.');
    }
    $port = filter_var($_POST['smtp_port'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
    $timeout = filter_var($_POST['smtp_timeout'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 120]]);
    $encryption = $_POST['smtp_encryption'] ?? null;
    if ($port === false || $timeout === false || !in_array($encryption, ['starttls', 'tls'], true)) {
        throw new InputError('In Mail, choose an encryption method, a port from 1 to 65535, and a timeout from 1 to 120 seconds.');
    }
    $username = input($_POST, 'smtp_username', 254);
    $replyTo = input($_POST, 'smtp_reply_to', 254);
    if ($replyTo !== '' && !filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
        throw new InputError('In Mail, enter a valid reply-to email address.');
    }
    $next = ['host' => $host, 'port' => $port, 'encryption' => $encryption, 'username' => $username,
        'reply_to' => $replyTo, 'timeout' => $timeout];
    $password = $_POST['smtp_password'] ?? '';
    $removePassword = ($_POST['smtp_remove_password'] ?? null) === '1';
    if (!is_string($password) || strlen($password) > 1024 || strpbrk($password, "\0\r\n") !== false) {
        throw new InputError('In Mail, enter a valid SMTP password up to 1024 bytes.');
    }
    if ($removePassword && $password !== '') {
        throw new InputError('In Mail, choose whether to replace or remove the saved SMTP password.');
    }
    $passwordChanged = $password !== '' || ($removePassword && $managed['billing_smtp_password'] !== null);
    $protectedPassword = $password === '' ? null : protectServerConfiguration('billing_smtp_password', $password);
    return [$next == billingSmtpSettings() ? null : jsonValue($next), (int) $passwordChanged, $protectedPassword];
}

function adminUnlockServerConfiguration(array $actor): never
{
    adminRequireSecureServerConfiguration();
    $hash = query("SELECT password_hash FROM users WHERE id = ? AND active = TRUE AND role = 'administrator'
        AND access_version = ?", [$actor['id'], $actor['access_version']])->fetchColumn();
    if ($hash === false || !password_verify(inputPassword($_POST, 'confirm_password'), $hash)) {
        throw new InputError('The administrator password is incorrect.', 403);
    }
    $token = bin2hex(random_bytes(32));
    $_SESSION['server_configuration_unlock'] = [
        'hash' => hash('sha256', $token),
        'actor' => (int) $actor['id'],
        'access_version' => (int) $actor['access_version'],
        'expires' => time() + 15 * 60,
    ];
    header('Cache-Control: no-store');
    reply(['token' => $token]);
}

function adminRequireServerConfigurationUnlock(array $actor): void
{
    adminRequireSecureServerConfiguration();
    $unlock = $_SESSION['server_configuration_unlock'] ?? null;
    $token = $_POST['unlock_token'] ?? null;
    if (!$unlock || $unlock['expires'] <= time() || $unlock['actor'] !== (int) $actor['id']
        || $unlock['access_version'] !== (int) $actor['access_version']
        || !is_string($token) || !hash_equals($unlock['hash'], hash('sha256', $token))) {
        throw new InputError('Open System Settings again to confirm your administrator password.', 403);
    }
}

function adminRevealServerCredential(array $actor, ?array $google, ?array $paddle, array $paddleLive, int $version): never
{
    adminRequireServerConfigurationUnlock($actor);
    if (filter_var($_POST['version'] ?? null, FILTER_VALIDATE_INT) !== $version) {
        throw new InputError('System settings changed. Reopen the editor to review the latest settings.', 409);
    }
    $field = $_GET['reveal'];
    $value = match ($field) {
        'google_client_secret' => $google['client_secret'] ?? null,
        'paddle_api_key' => $paddle['api_key'] ?? null,
        'paddle_client_token' => $paddle['client_token'] ?? null,
        'paddle_webhook_secret' => $paddle['webhook_secret'] ?? null,
        'paddle_live_api_key' => $paddleLive['api_key'] ?? null,
        'paddle_live_client_token' => $paddleLive['client_token'] ?? null,
        'paddle_live_webhook_secret' => $paddleLive['webhook_secret'] ?? null,
        'smtp_password' => managedServerCredential('billing_smtp_password'),
        default => null,
    };
    if (!is_string($value) || $value === '') {
        throw new InputError('No saved credential is available for this field.', 404);
    }
    error_log('Quotes server configuration field ' . $field . ' viewed by administrator ' . (int) $actor['id']);
    header('Cache-Control: no-store');
    reply(['value' => $value]);
}

function adminSendTestMail(array $actor, int $version): never
{
    adminRequireServerConfigurationUnlock($actor);
    if (filter_var($_POST['version'] ?? null, FILTER_VALIDATE_INT) !== $version) {
        throw new InputError('System settings changed. Reopen the editor to use the latest settings.', 409);
    }
    $recipient = input($_POST, 'recipient', 254, true);
    $subject = input($_POST, 'subject', 150, true);
    $body = input($_POST, 'body', 10000, true);
    if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
        throw new InputError('Enter one valid recipient email address.');
    }
    if (preg_match('/\p{Cc}/u', $subject)) {
        throw new InputError('Enter a subject on one line.');
    }
    session_write_close();
    sendQuotesMail($recipient, $subject, $body);
    reply(['ok' => true]);
}

function adminSaveServerConfiguration(array $actor, ?array $googleClient, ?array $paddleConfig, array $paddleLiveConfig): never
{
    adminRequireServerConfigurationUnlock($actor);
    $version = filter_var($_POST['version'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
    $maintenance = $_POST['maintenance'] ?? null;
    if ($version === false || !in_array($maintenance, ['0', '1'], true)) {
        throw new InputError('Choose a valid maintenance setting.');
    }
    $google = adminGoogleConfiguration($googleClient);
    $googleSignIn = match ($_POST['google_sign_in'] ?? null) {
        'server' => null, 'enabled' => 1, 'disabled' => 0,
        default => throw new InputError('In Authentication, choose a Google sign-in setting.'),
    };
    if ($googleSignIn === 1 && $googleClient === null && $google === null) {
        throw new InputError('In Authentication, configure a Google OAuth client to turn on Google sign-in.');
    }
    $runtimeVersion = filter_var($_POST['runtime_version'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
    $image = filter_var($_POST['image_limit_mb'] ?? null, FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1, 'max_range' => SYSTEM_IMAGE_LIMIT_MB]]);
    $mp3 = filter_var($_POST['mp3_limit_mb'] ?? null, FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1, 'max_range' => SYSTEM_MP3_LIMIT_MB]]);
    if ($runtimeVersion === false) {
        throw new InputError('Reopen System Settings to use the current editor.', 409);
    }
    if ($image === false || $mp3 === false) {
        throw new InputError('In General, enter whole-number upload limits within the ranges shown.');
    }
    $checkout = adminBillingCheckoutInput($_POST);
    $previousCheckout = billingCheckoutSettings($paddleConfig);
    $checkoutSave = $checkout === $previousCheckout ? null : jsonValue($checkout);
    $paddle = adminPaddleConfiguration($paddleConfig, $checkout['mode'] === 'sandbox' && $checkout['enabled']);
    $paddleLive = adminPaddleLiveConfiguration($paddleLiveConfig);
    if ($checkout['mode'] === 'live' && $checkout['enabled']) {
        $live = $paddleLive === null ? $paddleLiveConfig : json_decode(
            openServerConfigurationCredential('paddle_live', $paddleLive), true, flags: JSON_THROW_ON_ERROR
        );
        if (paddleLiveCheckoutCredentials($live) === null) {
            throw new InputError('In Billing, configure the Live API key, client token, and webhook secret before turning checkout on.');
        }
    }
    $managed = managedServerConfiguration();
    $billingSender = adminBillingEmailSender($managed);
    $smtp = adminBillingSmtpConfiguration($managed);
    $catalog = adminServerConfigurationUpload('catalog_file');
    if ($catalog !== null) {
        try {
            if (!preg_match('/\A-----BEGIN (?:RSA )?PRIVATE KEY-----\s/', $catalog)) {
                throw new RuntimeException('Invalid catalog key format.');
            }
            $candidate = openssl_pkey_get_private($catalog, '');
            if ($candidate === false) {
                throw new RuntimeException('Invalid catalog key.');
            }
            $details = rsaKeyDetails($candidate);
        } catch (RuntimeException) {
            throw new InputError('Choose an unencrypted PEM file with a 3072-bit or stronger RSA private key.');
        }
        if ($managed['catalog_signing'] !== null || is_readable(catalogKeyLocation())) {
            if (!hash_equals(catalogSigner()['key_id'], $details['key_id'])) {
                throw new InputError('This file must match the current catalog signing key. A new signing identity requires a key rotation.');
            }
        } elseif (query('SELECT 1 FROM catalog_releases LIMIT 1')->fetchColumn()) {
            throw new InputError('Existing catalog releases require recovery of their signing key.');
        }
        $catalog = protectServerConfiguration('catalog_signing', $catalog);
    }
    [$serverChanged, $runtimeChanged] = transaction(static function () use (
        $actor, $version, $google, $paddle, $paddleLive, $checkoutSave, $catalog, $maintenance, $billingSender, $smtp, $runtimeVersion, $googleSignIn, $image, $mp3
    ): array {
        $actorId = (int) $actor['id'];
        $accessVersion = (int) $actor['access_version'];
        $serverChanged = adminSettingsChanged(query('CALL quotes_admin_save_system_configuration_v3(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$actorId, $accessVersion, $version, $google, $paddle, $catalog, (int) $maintenance, ...$billingSender, ...$smtp, $paddleLive, $checkoutSave]));
        $runtimeChanged = adminSettingsChanged(query('CALL quotes_admin_update_system_settings(?, ?, ?, ?, ?, ?)',
            [$actorId, $accessVersion, $runtimeVersion, $googleSignIn, $image, $mp3]));
        return [$serverChanged, $runtimeChanged];
    });
    $path = '/dashboard/?section=admin-system-settings';
    $notice = $serverChanged || $runtimeChanged ? 'System settings saved.' : 'System settings are already up to date.';
    if (adminModalRequest() && ($_POST['keep_open'] ?? null) === '1') {
        reply(['ok' => true, 'location' => $path, 'notice' => $notice,
            'version' => (string) ($version + (int) $serverChanged),
            'runtime_version' => (string) ($runtimeVersion + (int) $runtimeChanged)]);
    }
    $_SESSION['admin_system_settings_notice'] = $notice;
    unset($_SESSION['server_configuration_unlock']);
    if (adminModalRequest()) {
        reply(['ok' => true, 'location' => $path]);
    }
    header('Location: ' . $path, true, 303);
    exit;
}

function adminSettingsChanged(PDOStatement $update): bool
{
    $status = $update->fetchColumn();
    $update->closeCursor();
    return match ($status) {
        'updated' => true,
        'unchanged' => false,
        'stale' => throw new InputError('System settings changed. Reopen the editor to review the latest values.', 409),
        default => throw new InputError('Administrator access is required.', 403),
    };
}

function adminSystemSettingsHistory(): array
{
    $runtime = query('SELECT e.created_at, e.previous_settings, e.new_settings, u.email AS actor_email
        FROM system_settings_events e JOIN users u ON u.id = e.actor_id ORDER BY e.id DESC LIMIT 10')->fetchAll();
    $server = query('SELECT e.*, u.email AS actor_email FROM server_configuration_events e
        JOIN users u ON u.id = e.actor_id ORDER BY e.id DESC LIMIT 10')->fetchAll();

    $history = [];
    $googleLabel = static fn(mixed $value): string => $value === null ? 'Server default' : ($value ? 'On' : 'Off');
    foreach ($runtime as $event) {
        $previous = json_decode($event['previous_settings'], true, flags: JSON_THROW_ON_ERROR);
        $saved = json_decode($event['new_settings'], true, flags: JSON_THROW_ON_ERROR);
        $changes = [];
        if ($googleLabel($previous['google_sign_in']) !== $googleLabel($saved['google_sign_in'])) {
            $changes[] = 'Google sign-in · ' . $googleLabel($previous['google_sign_in']) . ' → ' . $googleLabel($saved['google_sign_in']);
        }
        foreach (['image_limit_mb' => 'Image upload limit', 'mp3_limit_mb' => 'MP3 upload limit'] as $key => $label) {
            if ((int) $previous[$key] !== (int) $saved[$key]) {
                $changes[] = "$label · {$previous[$key]} MB → {$saved[$key]} MB";
            }
        }
        $history[] = ['created_at' => $event['created_at'], 'actor_email' => $event['actor_email'], 'changes' => $changes];
    }

    foreach ($server as $event) {
        $changes = [];
        foreach ([
            'google_replaced' => 'Google OAuth client replaced',
            'paddle_replaced' => 'Paddle Sandbox configuration replaced',
            'paddle_live_replaced' => 'Paddle Live credentials updated',
            'billing_checkout_changed' => 'Checkout environment or availability changed',
            'catalog_replaced' => 'Catalog signing key replaced',
            'billing_sender_changed' => 'Billing email sender changed',
            'billing_smtp_changed' => 'Billing SMTP settings changed',
        ] as $key => $label) {
            if ($event[$key]) {
                $changes[] = $label;
            }
        }
        if ((bool) $event['old_maintenance'] !== (bool) $event['new_maintenance']) {
            $changes[] = 'Maintenance ' . ($event['new_maintenance'] ? 'enabled' : 'disabled');
        }
        $history[] = ['created_at' => $event['created_at'], 'actor_email' => $event['actor_email'], 'changes' => $changes];
    }

    usort($history, static fn(array $a, array $b): int => strcmp($b['created_at'], $a['created_at']));
    return $history;
}
