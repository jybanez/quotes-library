<?php
declare(strict_types=1);

ini_set('zend.exception_ignore_args', '1');
$dsn = getenv('QUOTES_TEST_DSN') ?: '';
if (PHP_SAPI !== 'cli' || !str_starts_with($dsn, 'mysql:')) {
    throw new RuntimeException('Set QUOTES_TEST_DSN to a MySQL test server with disposable schema permissions.');
}

function expectSandbox(mixed $actual, mixed $expected, string $label): void
{
    if ($actual !== $expected) {
        throw new RuntimeException("$label did not match the expected result.");
    }
}

function expectSandboxError(callable $operation, int $status): void
{
    try {
        $operation();
    } catch (InputError $error) {
        expectSandbox($error->status, $status, 'Request denial');
        return;
    }
    throw new RuntimeException('Expected the operation to be denied.');
}

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$root = dirname(__DIR__);
$suffix = bin2hex(random_bytes(8));
$schema = 'quotes_paddle_test_' . $suffix;
$stage = sys_get_temp_dir() . '/quotes-paddle-' . $suffix;
$site = $stage . '/site';
$dbUser = getenv('QUOTES_TEST_DB_USER') ?: 'root';
$dbPassword = getenv('QUOTES_TEST_DB_PASSWORD') ?: '';
$admin = new PDO($dsn, $dbUser, $dbPassword, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$created = false;
$paths = ['common', 'server-configuration', 'product-catalog', 'plan-features', 'commerce-prices', 'paddle-sandbox', 'paddle-sandbox-changes', 'admin-catalog-sync', 'admin-product-pricing', 'admin-product-list', 'admin-product-identity', 'admin-plan-addons',
    'customer-area', 'customer-billing', 'customer-media', 'api-keys'];
try {
    $admin->exec("CREATE DATABASE `$schema` CHARACTER SET utf8mb4");
    $created = true;
    $admin->exec("USE `$schema`");
    $admin->exec("CREATE TABLE users (id BIGINT UNSIGNED PRIMARY KEY, email VARCHAR(254), role VARCHAR(24),
        active BOOLEAN, access_version BIGINT UNSIGNED NOT NULL DEFAULT 1) ENGINE=InnoDB");
    $admin->exec('CREATE TABLE catalog_revocations (environment VARCHAR(12)) ENGINE=InnoDB');
    $admin->exec("CREATE TABLE commerce_products (code VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
        kind VARCHAR(16)) ENGINE=InnoDB");
    $admin->exec("INSERT INTO commerce_products VALUES ('free','subscription'),('plus','subscription'),
        ('pro','subscription'),('extra_storage','addon')");
    $admin->exec("CREATE TABLE commerce_product_versions (id INT AUTO_INCREMENT PRIMARY KEY, product_code VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin,
        label VARCHAR(100), monthly_usd_cents INT, storage_gb INT, state VARCHAR(20), actor_id BIGINT UNSIGNED)");
    $admin->exec("INSERT INTO commerce_product_versions (id,product_code,label,monthly_usd_cents,storage_gb,state) VALUES
        (1,'free','Free',0,0,'current'),(2,'plus','Plus',399,5,'current'),(3,'pro','Pro',999,15,'current'),
        (4,'extra_storage','Extra Storage',250,5,'current')");
    $admin->exec('CREATE TABLE managed_server_configuration (id INT PRIMARY KEY, version INT, google_oauth BLOB,
        paddle_sandbox BLOB, catalog_signing BLOB, maintenance_enabled BOOLEAN, billing_sender_email VARCHAR(254),
        billing_sender_name VARCHAR(150), billing_smtp BLOB, billing_smtp_password BLOB)');
    $admin->exec('INSERT INTO managed_server_configuration (id) VALUES (1)');
    $admin->exec('CREATE TABLE customer_images (user_id BIGINT, kind VARCHAR(20), byte_size BIGINT)');
    $admin->exec('CREATE TABLE customer_music (user_id BIGINT, byte_size BIGINT)');
    $admin->exec("INSERT INTO users (id,email,role,active) VALUES (1,'plus@example.com','customer',TRUE),(2,'pro@example.com','customer',TRUE),
        (3,'ordinary@example.com','customer',TRUE),(4,'inactive@example.com','customer',FALSE),
        (5,'staff@example.com','reviewer',TRUE),(6,'switch@example.com','customer',TRUE),(7,'admin@example.com','administrator',TRUE)");
    $admin->exec(file_get_contents($root . '/database/migrations/053_regional_product_pricing.sql'));
    $admin->exec(file_get_contents($root . '/database/migrations/041_paddle_sandbox_billing.sql'));
    $admin->exec(file_get_contents($root . '/database/migrations/053_paddle_sandbox_subscription_changes.sql'));
    $admin->exec(file_get_contents($root . '/database/migrations/054_paddle_sandbox_cancellation_dates.sql'));
    (require $root . '/database/migrations/042_paddle_sandbox_customer_binding.php')($admin);
    $admin->exec(file_get_contents($root . '/database/migrations/041_paddle_sandbox_billing.sql'));
    $admin->exec(file_get_contents($root . '/database/migrations/055_commerce_offers.sql'));
    $admin->exec(file_get_contents($root . '/database/migrations/056_sandbox_catalog_sync.sql'));
    $admin->exec(file_get_contents($root . '/database/migrations/058_sandbox_catalog_fixtures.sql'));
    $admin->exec(file_get_contents($root . '/database/migrations/059_sandbox_display_plans.sql'));
    $admin->exec(file_get_contents($root . '/database/migrations/060_sandbox_fixture_visibility.sql'));
    $admin->exec(file_get_contents($root . '/database/migrations/061_catalog_plan_terms.sql'));
    $admin->exec("INSERT INTO commerce_sandbox_catalog_fixtures (product_code) VALUES ('sandbox_onetime_fixture')");
    $retiredPrice = 'pri_' . str_repeat('r', 26);
    $admin->exec("INSERT INTO commerce_products VALUES ('fixture_storage_10','addon')");
    $admin->exec("INSERT INTO commerce_variants (product_code, source_version, label)
        VALUES ('fixture_storage_10', 5, 'Retired Storage')");
    $variant = (int) $admin->lastInsertId();
    $admin->exec("INSERT INTO commerce_variant_fulfillment (variant_id, kind, capacity_gb)
        VALUES ($variant,'storage',10)");
    $admin->exec("INSERT INTO commerce_offers (variant_id, channel, state, currency, amount_minor, billing_interval, billing_frequency)
        VALUES ($variant,'billing','retired','USD',500,'month',1)");
    $retiredOffer = (int) $admin->lastInsertId();
    $admin->prepare("INSERT INTO commerce_offer_mappings (offer_id, provider, environment, provider_price)
        VALUES (?,'paddle','sandbox',?)")->execute([$retiredOffer, $retiredPrice]);
    $admin->exec("INSERT INTO commerce_addon_eligibility (addon_offer_id,parent_offer_id,attachment_scope,min_quantity,max_quantity)
        SELECT $retiredOffer,o.id,'subscription',1,100 FROM commerce_offers o JOIN commerce_variants v ON v.id=o.variant_id
        WHERE v.product_code IN ('plus','pro')");
    $admin->exec(file_get_contents($root . '/database/migrations/062_commerce_product_status.sql'));
    $admin->exec(file_get_contents($root . '/database/migrations/063_commerce_product_copy.sql'));
    $admin->exec(file_get_contents($root . '/database/migrations/070_publish_free_plan.sql'));
    $admin->exec(file_get_contents($root . '/database/migrations/064_feature_library.sql'));
    $admin->exec(file_get_contents($root . '/database/migrations/071_plan_features.sql'));
    $admin->exec(file_get_contents($root . '/database/migrations/072_plan_addon_rules.sql'));
    $admin->exec(file_get_contents($root . '/database/migrations/073_sandbox_country_prices.sql'));
    $admin->exec(file_get_contents($root . '/database/migrations/075_plan_capability_publication.sql'));
    $admin->exec(file_get_contents($root . '/database/migrations/076_explicit_storage_addon_publication.sql'));
    $admin->exec("INSERT INTO commerce_products (code,kind,status) VALUES
        ('legacy_license_backfill','addon','retired'),('legacy_unknown_backfill','addon','inactive')");
    $admin->exec("INSERT INTO commerce_sandbox_catalog_fixtures (product_code) VALUES ('legacy_license_backfill')");
    $admin->exec("INSERT INTO commerce_variants (product_code,source_version,label) VALUES ('legacy_license_backfill',99,'Legacy license')");
    $licenseVariant = (int) $admin->lastInsertId();
    $admin->exec("INSERT INTO commerce_variant_fulfillment (variant_id,kind) VALUES ($licenseVariant,'instruction')");
    $admin->exec("INSERT INTO commerce_offers (variant_id,channel,state,currency,amount_minor) VALUES ($licenseVariant,'billing','retired','USD',400)");
    $catalogTables = ['commerce_product_versions','commerce_offers','commerce_addon_eligibility','commerce_offer_mappings'];
    $catalogCounts = static fn() => array_map(static fn($table) => (int) $admin->query("SELECT COUNT(*) FROM $table")->fetchColumn(), $catalogTables);
    $beforeTypes = $catalogCounts();
    $admin->exec(file_get_contents($root . '/database/migrations/078_addon_subtypes.sql'));
    $reverseAddonMigration = file_get_contents($root . '/database/migrations/079_reverse_plan_addon_assignments.sql');
    $reverseAddonProcedures = strpos($reverseAddonMigration,'DROP PROCEDURE');
    $admin->exec(substr($reverseAddonMigration,0,$reverseAddonProcedures));
    expectSandbox($catalogCounts(), $beforeTypes, 'Subtype backfill leaves existing catalog rows intact');
    expectSandbox($admin->query("SELECT code,sub_kind FROM commerce_products WHERE code IN
        ('extra_storage','fixture_storage_10','legacy_license_backfill','legacy_unknown_backfill','plus') ORDER BY code")->fetchAll(PDO::FETCH_KEY_PAIR),
        ['extra_storage'=>'storage','fixture_storage_10'=>'storage','legacy_license_backfill'=>'license',
         'legacy_unknown_backfill'=>null,'plus'=>null], 'Backfill covers known active and retired add-ons and preserves unknowns');
    (require $root . '/database/migrations/006_customer_api.php')($admin);
    mkdir("$site/app", 0700, true);
    mkdir("$site/config", 0700);
    foreach ($paths as $file) {
        copy("$root/app/$file.php", "$site/app/$file.php");
    }
    $settings = [
        'enabled' => true, 'api_key' => 'pdl_sdbx_apikey_' . bin2hex(random_bytes(16)),
        'client_token' => 'test_' . bin2hex(random_bytes(16)), 'webhook_secret' => bin2hex(random_bytes(32)),
        'checkout_origin' => 'https://test.example', 'test_user_ids' => [2, 4],
    ];
    file_put_contents("$stage/sandbox.json", json_encode($settings, JSON_THROW_ON_ERROR));
    $config = [
        'dsn' => preg_replace('/;?dbname=[^;]*/i', '', $dsn) . ';dbname=' . $schema,
        'user' => $dbUser, 'password' => $dbPassword, 'paddle_sandbox_file' => "$stage/sandbox.json",
        'customer_area' => ['account_plans' => [3 => 'pro']],
    ];
    file_put_contents("$site/config/local.php", '<?php return ' . var_export($config, true) . ';');
    require "$site/app/common.php";
    require "$site/app/customer-area.php";
    require "$site/app/customer-billing.php";
    require "$site/app/customer-media.php";
    require "$site/app/api-keys.php";
    require "$site/app/admin-catalog-sync.php";
    require "$site/app/admin-product-list.php";
    require "$site/app/admin-plan-addons.php";
    define('PADDLE_SANDBOX_PRICES', [
        'plus' => ['id' => 'pri_01m8mbteaes0nd658hnyengte2', 'cents' => 399],
        'pro' => ['id' => 'pri_01m8mbtfz1a55adkh09ejv2e66', 'cents' => 999],
    ]);
    define('PADDLE_SANDBOX_STORAGE_PRICE', 'pri_01m8ps1hb0gmtejfavz577vd3e');
    expectSandbox(sandboxPlanOffers(), PADDLE_SANDBOX_PRICES, 'Legacy plan checkout prices');

    $keyPrefix = bin2hex(random_bytes(12));
    $bearer = 'qk_' . $keyPrefix . '_' . bin2hex(random_bytes(32));
    query("INSERT INTO api_keys (user_id,prefix,secret_hash,label) VALUES (2,?,UNHEX(?),'Fixture')",
        [$keyPrefix, hash('sha256', $bearer)]);
    $authorize = static fn() => requireCustomerBearer('Bearer ' . $bearer);
    expectSandboxError($authorize, 403);
    expectSandbox(customerPlan(3), 'pro', 'Regular customer plan');
    $emptyBilling = customerSandboxBilling(3, '');
    expectSandbox([$emptyBilling['payments'], $emptyBilling['actions']], [[], []], 'Non-Sandbox billing state');
    expectSandboxError(static fn() => customerSandboxBillingLink(3, 'manage', ''), 404);
    $customerId = 3;
    $sandboxBilling = $emptyBilling;
    ob_start();
    require $root . '/app/views/customer-billing.php';
    $emptyPage = ob_get_clean();
    expectSandbox(str_contains($emptyPage, 'No payments yet.'), true, 'Empty payment history copy');
    expectSandbox(str_contains($emptyPage, 'data-billing-intent'), false, 'Empty history has no invoice or portal actions');
    $withoutLegacyList = $settings;
    unset($withoutLegacyList['test_user_ids']);
    expectSandbox(paddleSandboxParseConfiguration(json_encode($withoutLegacyList, JSON_THROW_ON_ERROR)),
        $withoutLegacyList, 'Sandbox config does not require test account IDs');
    $_SERVER['HTTPS'] = 'on';
    $_SERVER['HTTP_HOST'] = 'test.example';
    expectSandbox(array_keys(customerSandboxPurchasePaths('free')), ['plus', 'pro'], 'Free Sandbox paths on development origin');
    expectSandbox(array_keys(customerSandboxPurchasePaths('plus')), ['@storage'], 'Paid upgrade paths require a subscriber');
    expectSandbox(array_keys(customerSandboxPurchasePaths('pro')), ['@storage'], 'Pro Sandbox paths');
    $_SERVER['HTTP_HOST'] = 'other.example';
    expectSandbox(customerSandboxPurchasePaths('free'), [], 'Purchase links restricted to development origin');
    expectSandboxError(static fn() => paddleSandboxCheckout(5, 'pro'), 404);
    expectSandboxError(static fn() => paddleSandboxCheckout(4, 'pro'), 404);
    expectSandboxError(static fn() => paddleSandboxCheckout(1, 'free'), 422);
    expectSandboxError(static fn() => paddleSandboxChangeAccount(1, $settings), 403);
    expectSandboxError(static fn() => paddleSandboxChangeAccount(3, $settings), 403);

    $entities = [];
    $get = static function (string $kind, string $id) use (&$entities): array {
        return $entities[$kind][$id] ?? throw new RuntimeException('Unexpected Paddle fixture read.');
    };
    $eventNumber = 0;
    $clock = time();
    $event = static function (string $type, array $data, bool $fresh = true) use (&$eventNumber, $get, $settings): string {
        $id = 'evt_' . str_pad(dechex(++$eventNumber), 26, '0', STR_PAD_LEFT);
        $body = jsonValue(['event_id' => $id, 'event_type' => $type, 'data' => $data]);
        $time = time() - ($fresh ? 0 : 120);
        $sig = 'ts=' . $time . ';h1=' . hash_hmac('sha256', "$time:$body", $settings['webhook_secret']);
        return paddleSandboxReceive($body, $sig, $settings, $get);
    };
    $purchase = static function (int $user, string $plan) use (&$entities, $clock, $event): string {
        $sub = 'sub_' . str_repeat((string) $user, 26);
        $txn = 'txn_' . str_repeat((string) $user, 26);
        $customer = 'ctm_' . str_repeat((string) $user, 26);
        $price = PADDLE_SANDBOX_PRICES[$plan]['id'];
        $payload = null;
        $request = static function ($path, $settings, $body) use (&$payload, $txn): array {
            if ($path === '/transactions/' . $txn) {
                return [200, ['data' => ['id' => $txn, 'status' => 'draft', 'origin' => 'api',
                    'collection_mode' => 'automatic', 'currency_code' => 'USD', 'subscription_id' => null, 'payments' => [],
                    'custom_data' => $payload['custom_data'],
                    'items' => [['price' => ['id' => $payload['items'][0]['price_id']], 'quantity' => 1]]]]];
            }
            expectSandbox($payload, null, 'One transaction creation');
            expectSandbox($path, '/transactions', 'Checkout endpoint');
            $payload = $body;
            return [201, ['data' => ['id' => $txn]]];
        };
        $checkout = paddleSandboxCheckout($user, $plan, $request);
        expectSandbox($checkout, ['transactionId' => $txn, 'customer' => ['email' => $plan . '@example.com']],
            'Owned checkout transaction and authenticated email');
        expectSandbox(paddleSandboxCheckout($user, $plan, $request), $checkout, 'Repeated checkout binding');
        expectSandbox($payload['items'], [['price_id' => $price, 'quantity' => 1]], 'Server-selected price');
        expectSandbox($payload['currency_code'], 'USD', 'Approved Sandbox currency');
        $base = ['customer_id' => $customer, 'currency_code' => 'USD', 'custom_data' => $payload['custom_data'],
            'items' => [['price' => ['id' => $price], 'quantity' => 1]]];
        $entities['subscriptions'][$sub] = $base + ['id' => $sub, 'status' => 'active', 'updated_at' => gmdate('Y-m-d\TH:i:s\Z', $clock)];
        $entities['transactions'][$txn] = $base + ['id' => $txn, 'status' => 'completed', 'origin' => 'api',
            'subscription_id' => $sub, 'created_at' => gmdate('Y-m-d\TH:i:s\Z', $clock)];
        expectSandbox($event('subscription.activated', ['id' => $sub]), 'ignored', 'Payment required');
        expectSandbox(customerPlan($user), 'free', 'Plan before verified payment');
        $data = ['id' => $txn, 'custom_data' => $payload['custom_data']];
        $entities['transactions'][$txn]['items'][0]['quantity'] = 2;
        expectSandbox($event('transaction.completed', $data), 'ignored', 'Mismatched payment');
        $entities['transactions'][$txn]['items'][0]['quantity'] = 1;
        if ($user === 2) {
            $otherCustomer = 'ctm_' . str_repeat('1', 26);
            $entities['transactions'][$txn]['customer_id'] = $otherCustomer;
            $entities['subscriptions'][$sub]['customer_id'] = $otherCustomer;
            expectSandbox($event('transaction.completed', $data), 'ignored', 'Paddle customer cannot bind to another Quotes account');
            $entities['transactions'][$txn]['customer_id'] = $customer;
            $entities['subscriptions'][$sub]['customer_id'] = $customer;
        }
        expectSandboxError(static fn() => $event('transaction.completed', $data, false), 401);
        expectSandbox($event('transaction.completed', $data), 'applied', 'Verified payment');
        expectSandbox(customerPlan($user), $plan, 'Plan after verified payment');
        expectSandboxError(static fn() => paddleSandboxCheckout($user, $plan), 409);
        return $sub;
    };
    $plus = $purchase(1, 'plus');
    $pro = $purchase(2, 'pro');
    $authorize();
    expectSandboxError(static fn() => paddleSandboxReceive('{}', '', $settings, $get), 401);
    expectSandboxError(static fn() => paddleSandboxVerify('changed', 'ts=' . time() . ';h1=' . str_repeat('0', 64),
        $settings['webhook_secret'], time()), 401);

    $older = $entities['subscriptions'][$pro];
    $entities['subscriptions'][$pro]['items'][0]['price']['id'] = PADDLE_SANDBOX_PRICES['plus']['id'];
    $entities['subscriptions'][$pro]['updated_at'] = gmdate('Y-m-d\TH:i:s\Z', $clock + 1);
    expectSandbox($event('subscription.updated', ['id' => $pro]), 'applied', 'Downgrade');
    expectSandbox(customerPlan(2), 'plus', 'Current downgraded plan');
    expectSandboxError($authorize, 403);
    $entities['subscriptions'][$pro] = $older;
    expectSandbox($event('subscription.updated', ['id' => $pro]), 'stale', 'Out-of-order update');
    expectSandbox(customerPlan(2), 'plus', 'Downgrade survives stale event');
    $entities['subscriptions'][$pro]['status'] = 'canceled';
    $entities['subscriptions'][$pro]['updated_at'] = gmdate('Y-m-d\TH:i:s\Z', $clock + 2);
    expectSandbox($event('subscription.canceled', ['id' => $pro]), 'applied', 'Cancellation');
    expectSandbox(customerPlan(2), 'free', 'Canceled account plan');
    expectSandboxError($authorize, 403);
    $eventNumber--;
    expectSandbox($event('subscription.canceled', ['id' => $pro]), 'duplicate', 'Webhook replay');
    expectSandbox(customerPlan(1), 'plus', 'Other subscriber unaffected');
    expectSandbox(customerPlan(3), 'pro', 'Regular customer unaffected');
    $returning = paddleSandboxCheckout(2, 'plus', static function ($path, $settings, $body) use ($older): array {
        expectSandbox($body['customer_id'], $older['customer_id'], 'Canceled customer preserves its Paddle history binding');
        return [201, ['data' => ['id' => 'txn_' . str_repeat('5', 26)]]];
    });
    expectSandbox($returning, ['transactionId' => 'txn_' . str_repeat('5', 26)], 'Returning buyer uses Paddle customer binding');
    $payment = customerSandboxPayment(['customer_id' => $older['customer_id'],
        'id' => 'txn_' . str_repeat('2', 26), 'currency_code' => 'USD', 'status' => 'completed',
        'items' => $older['items'], 'details' => ['totals' => ['grand_total' => '1088']]], $older['customer_id']);
    expectSandbox([$payment['plan'], $payment['status'], $payment['invoice']], ['Pro', 'Paid', true], 'Canceled plan keeps paid invoice');
    expectSandboxError(static fn() => customerSandboxBillingUrl('https://customer-portal.paddle.com/example?token=fixture', false), 503);
    expectSandbox(query('SELECT COUNT(*) FROM api_key_windows WHERE hits = 1')->fetchColumn(), 1, 'Denied quota unchanged');
    expectSandbox(query('SELECT COUNT(*) FROM paddle_sandbox_events')->fetchColumn(), 5, 'Exactly five processed events');
    $entities['subscriptions'][$plus]['collection_mode'] = 'automatic';
    $entities['subscriptions'][$plus]['next_billed_at'] = gmdate('Y-m-d\TH:i:s\Z', $clock + 86400);
    $requests = 0;
    $reject = true;
    $request = static function ($path, $settings, $body, $timeout, $method) use ($plus, &$requests, &$reject, $clock): array {
        expectSandbox($method, 'PATCH', 'Subscription change uses PATCH');
        expectSandbox($body['proration_billing_mode'], 'prorated_immediately', 'Immediate proration');
        expectSandbox($body['on_payment_failure'], 'prevent_change', 'Payment failure leaves subscription intact');
        if ($path === "/subscriptions/$plus") {
            $requests++;
            return $reject ? [402, []] : [200, ['data' => ['id' => $plus]]];
        }
        expectSandbox($path, "/subscriptions/$plus/preview", 'Owned subscription preview');
        return [200, ['data' => ['next_billed_at' => gmdate('Y-m-d\TH:i:s\Z', $clock + 86400),
            'immediate_transaction' => ['details' => ['totals' => ['grand_total' => '250', 'currency_code' => 'USD']]],
            'recurring_transaction_details' => ['totals' => ['grand_total' => '649', 'currency_code' => 'USD']]]]];
    };
    $storage = paddleSandboxChangePreview(1, $settings, 'storage', 1, $get, $request);
    expectSandboxError(static fn() => paddleSandboxConfirmChange(2, $settings, $storage, $get, $request), 403);
    expectSandboxError(static fn() => paddleSandboxConfirmChange(1, $settings, $storage, $get, $request), 422);
    expectSandbox(customerMediaStorage(1)['limitBytes'], 5_000_000_000, 'No storage grant on payment decline');
    $reject = false;
    paddleSandboxConfirmChange(1, $settings, $storage, $get, $request);
    expectSandboxError(static fn() => paddleSandboxConfirmChange(1, $settings, $storage, $get, $request), 409);
    expectSandbox($requests, 2, 'Replays do not reach the provider mutation');
    expectSandbox(customerMediaStorage(1)['limitBytes'], 5_000_000_000, 'No storage grant before verification');
    $entities['subscriptions'][$plus]['items'][] = ['price' => ['id' => PADDLE_SANDBOX_STORAGE_PRICE], 'quantity' => 1];
    $entities['subscriptions'][$plus]['updated_at'] = gmdate('Y-m-d\TH:i:s\Z', $clock + 1);
    expectSandbox($event('subscription.updated', ['id' => $plus]), 'applied', 'Verified Extra Storage update');
    expectSandbox(customerMediaStorage(1)['limitBytes'], 10_000_000_000, 'Upload check sees paid storage limit');
    expectSandbox(customerMediaOverview(1)['labels']['total'], '0 B used of 10 GB', 'Storage display shows paid limit');
    $eventNumber--;
    expectSandbox($event('subscription.updated', ['id' => $plus]), 'duplicate', 'Storage delivery deduplication');
    expectSandbox(customerMediaStorage(1)['limitBytes'], 10_000_000_000, 'Storage delivery did not double quota');
    expectSandboxError(static fn() => paddleSandboxChangePreview(1, $settings, 'upgrade', 0, $get, $request), 422);
    expectSandboxError(static fn() => paddleSandboxChangePreview(1, $settings, 'upgrade', 0, $get, $request, targetPlan: 'plus'), 409);
    $account = paddleSandboxChangeAccount(1, $settings);
    $selection = paddleSandboxCurrentChange($account, $entities['subscriptions'][$plus]);
    expectSandbox(array_keys(paddleSandboxUpgradeOffers($account, $selection)), ['pro'], 'One eligible upgrade using the purchased offer');
    $admin->exec("INSERT INTO commerce_products (code,kind,status) VALUES ('upgrade_fixture','subscription','active')");
    $admin->exec("INSERT INTO commerce_product_versions (product_code,label,state,storage_gb) VALUES ('upgrade_fixture','Upgrade fixture','current',8)");
    $fixtureVersion = (int) $admin->lastInsertId();
    $admin->exec("INSERT INTO commerce_variants (product_code,source_version,label) VALUES ('upgrade_fixture',$fixtureVersion,'Upgrade fixture')");
    $fixtureVariant = (int) $admin->lastInsertId();
    $admin->exec("INSERT INTO commerce_variant_fulfillment (variant_id,kind,capacity_gb) VALUES ($fixtureVariant,'plan',8)");
    $admin->exec("INSERT INTO commerce_plan_terms (source_version,capabilities) VALUES ($fixtureVersion,JSON_ARRAY('collections','storage-addons'))");
    $admin->exec("INSERT INTO commerce_offers (variant_id,channel,state,currency,amount_minor,billing_interval,billing_frequency)
        VALUES ($fixtureVariant,'billing','published','USD',1250,'month',1)");
    $fixtureOffer = (int) $admin->lastInsertId();
    $fixturePrice = 'pri_' . bin2hex(random_bytes(13));
    $admin->prepare("INSERT INTO commerce_offer_mappings (offer_id,provider,environment,provider_price)
        VALUES (?,'paddle','sandbox',?)")->execute([$fixtureOffer, $fixturePrice]);
    $upgradeChoices = static function () use ($account, $selection): array {
        sandboxCatalog(refresh: true);
        return array_keys(paddleSandboxUpgradeOffers($account, $selection));
    };
    expectSandbox($upgradeChoices(), ['pro'], 'An upgrade must keep the purchased add-on');
    $storageOffer = sandboxCatalog()['prices'][PADDLE_SANDBOX_STORAGE_PRICE];
    $admin->exec("INSERT INTO commerce_addon_eligibility (addon_offer_id,parent_offer_id,attachment_scope,min_quantity,max_quantity)
        VALUES ($storageOffer,$fixtureOffer,'subscription',1,5)");
    expectSandbox($upgradeChoices(), ['pro', 'upgrade_fixture'], 'New storage-only upgrade appears among multiple targets');
    $admin->exec("UPDATE commerce_offers SET billing_interval='year' WHERE id=$fixtureOffer");
    expectSandbox($upgradeChoices(), ['pro'], 'Cadence mismatch excludes the target');
    $admin->exec("UPDATE commerce_offers SET billing_interval='month' WHERE id=$fixtureOffer");
    $admin->exec("UPDATE commerce_plan_terms SET capabilities=JSON_ARRAY('storage-addons') WHERE source_version=$fixtureVersion");
    expectSandbox($upgradeChoices(), ['pro'], 'A target cannot trade an existing capability for storage');
    $admin->exec("UPDATE commerce_plan_terms SET capabilities=JSON_ARRAY('collections') WHERE source_version=$fixtureVersion");
    expectSandbox($upgradeChoices(), ['pro', 'upgrade_fixture'], 'A missing legacy storage flag does not prevent a storage upgrade');
    $admin->exec("UPDATE commerce_variant_fulfillment SET capacity_gb=5 WHERE variant_id=$fixtureVariant");
    expectSandbox($upgradeChoices(), ['pro'], 'The legacy storage flag and price cannot make a lateral plan an upgrade');
    $admin->exec("UPDATE commerce_plan_terms SET capabilities=JSON_ARRAY('collections','storage-addons','api-keys') WHERE source_version=$fixtureVersion");
    expectSandbox($upgradeChoices(), ['pro', 'upgrade_fixture'], 'Additional runtime capability is an upgrade at the same quota');
    expectSandbox(array_keys(paddleSandboxUpgradeOffers(array_replace($account, ['base_storage_gb' => 16]), $selection)), [],
        'Historical quota can make all current targets ineligible');
    $fixtureQuote = paddleSandboxChangePreview(1, $settings, 'upgrade', 0, $get, $request, targetPlan: 'upgrade_fixture');
    expectSandbox(array_column($fixtureQuote['body']['items'], 'quantity', 'price_id'), [PADDLE_SANDBOX_STORAGE_PRICE => 1, $fixturePrice => 1],
        'Selected alternative keeps the exact purchased price and quantity');
    $readRegionalUpgrade = static fn(...$args) => array_replace($get(...$args), ['currency_code' => 'GBP']);
    $previewRegionalUpgrade = static fn($path, $settings, $body, $timeout, $method) => [200, ['data' => [
        'next_billed_at' => gmdate('Y-m-d\TH:i:s\Z', $clock + 86400),
        'recurring_transaction_details' => ['totals' => ['grand_total' => '950', 'currency_code' => 'GBP']],
    ]]];
    $regionalUpgrade = paddleSandboxChangePreview(1, $settings, 'upgrade', 0, $readRegionalUpgrade, $previewRegionalUpgrade,
        targetPlan: 'upgrade_fixture');
    expectSandbox([$regionalUpgrade['currency'], $regionalUpgrade['amounts']['renewal'], $regionalUpgrade['body']],
        ['GBP', '950', $fixtureQuote['body']], 'Upgrade uses the subscription currency without replacing purchased prices');
    $confirmationReads = 0;
    $readWhileEditing = static function (...$args) use ($admin, $fixtureVersion, $get, &$confirmationReads): array {
        if (++$confirmationReads === 2) {
            $admin->exec("UPDATE commerce_plan_terms SET capabilities=JSON_ARRAY('storage-addons') WHERE source_version=$fixtureVersion");
        }
        return $get(...$args);
    };
    expectSandboxError(static fn() => paddleSandboxConfirmChange(1, $settings, $fixtureQuote, $readWhileEditing, $request), 409);
    expectSandbox($confirmationReads, 2, 'Catalog changes after the confirmation preview are checked');
    expectSandbox(paddleSandboxChangeAccount(1, $settings)['change_pending'], null, 'Denied confirmation releases its pending change');
    $admin->exec("UPDATE commerce_plan_terms SET capabilities=JSON_ARRAY('collections','storage-addons','api-keys') WHERE source_version=$fixtureVersion");
    $admin->exec("UPDATE commerce_products SET status='retired' WHERE code='upgrade_fixture'");
    expectSandbox($upgradeChoices(), ['pro'], 'Retiring the target removes it without editing another product');
    expectSandboxError(static fn() => paddleSandboxConfirmChange(1, $settings, $fixtureQuote, $get, $request), 409);
    expectSandbox($requests, 2, 'A stale selected upgrade never reaches provider mutation');
    $upgrade = paddleSandboxChangePreview(1, $settings, 'upgrade', 0, $get, $request, targetPlan: 'pro');
    expectSandbox(array_column($upgrade['body']['items'], 'quantity', 'price_id'), [
        PADDLE_SANDBOX_STORAGE_PRICE => 1, PADDLE_SANDBOX_PRICES['pro']['id'] => 1,
    ], 'Pro upgrade retains paid storage');
    paddleSandboxConfirmChange(1, $settings, $upgrade, $get, $request);
    $entities['subscriptions'][$plus]['items'][0]['price']['id'] = PADDLE_SANDBOX_PRICES['pro']['id'];
    $entities['subscriptions'][$plus]['updated_at'] = gmdate('Y-m-d\TH:i:s\Z', $clock + 2);
    expectSandbox($event('subscription.updated', ['id' => $plus]), 'applied', 'Verified same-subscription upgrade');
    expectSandbox(customerMediaStorage(1)['limitBytes'], 20_000_000_000, 'Pro keeps paid limit');
    $additional = paddleSandboxChangePreview(1, $settings, 'storage', 2, $get, $request);
    expectSandbox(array_column($additional['body']['items'], 'quantity', 'price_id')[PADDLE_SANDBOX_STORAGE_PRICE], 3,
        'Pro Extra Storage accumulates paid units');
    paddleSandboxConfirmChange(1, $settings, $additional, $get, $request);
    $entities['subscriptions'][$plus]['items'][1]['quantity'] = 3;
    $entities['subscriptions'][$plus]['updated_at'] = gmdate('Y-m-d\TH:i:s\Z', $clock + 3);
    expectSandbox($event('subscription.updated', ['id' => $plus]), 'applied', 'Verified Extra Storage purchase on Pro');
    expectSandbox(customerMediaStorage(1)['limitBytes'], 30_000_000_000, 'Each paid Pro unit adds 5 GB');
    expectSandbox(isset(sandboxStorageOffers('plus')[$retiredOffer]) || isset(sandboxStorageOffers('pro')[$retiredOffer]),
        false, 'Retired mappings do not appear in purchasable offers');
    expectSandboxError(static fn() => paddleSandboxChangePreview(1, $settings, 'storage', 1, $get, $request, $retiredOffer), 422);
    $unknownPrice = 'pri_' . str_repeat('u', 26);
    $entities['subscriptions'][$plus]['items'][] = ['price' => ['id' => $retiredPrice], 'quantity' => 2];
    $entities['subscriptions'][$plus]['items'][] = ['price' => ['id' => $unknownPrice], 'quantity' => 1];
    $entities['subscriptions'][$plus]['updated_at'] = gmdate('Y-m-d\TH:i:s\Z', $clock + 4);
    expectSandbox($event('subscription.updated', ['id' => $plus]), 'applied', 'Mixed historical and unknown storage update');
    expectSandbox(customerMediaStorage(1)['limitBytes'], 50_000_000_000, 'Retired storage retains its verified capacity');
    expectSandbox(customerSandboxBillingBinding(1)['catalog_reconciliation'], true, 'Unmapped storage requires reconciliation');
    expectSandboxError(static fn() => paddleSandboxChangePreview(1, $settings, 'storage', 1, $get, $request), 409);
    $eventNumber--;
    expectSandbox($event('subscription.updated', ['id' => $plus]), 'duplicate', 'Mixed item replay is idempotent');
    expectSandbox(customerMediaStorage(1)['limitBytes'], 50_000_000_000, 'Mixed item replay does not add quota again');
    $mixedPayment = customerSandboxPayment([
        'customer_id' => $entities['subscriptions'][$plus]['customer_id'], 'currency_code' => 'USD',
        'id' => 'txn_' . str_repeat('b', 26), 'status' => 'completed',
        'items' => $entities['subscriptions'][$plus]['items'], 'details' => ['totals' => ['grand_total' => '1250']],
    ], $entities['subscriptions'][$plus]['customer_id']);
    expectSandbox($mixedPayment['plan'], 'Pro / Extra Storage • 5 GB / Retired Storage • 10 GB / Unrecognized item',
        'Billing labels preserve retired capacity and flag unrecognized lines');
    expectSandbox($mixedPayment['invoice'], true, 'Mixed historical transactions preserve invoice access');
    $entities['subscriptions'][$plus]['status'] = 'canceled';
    $entities['subscriptions'][$plus]['updated_at'] = gmdate('Y-m-d\TH:i:s\Z', $clock + 5);
    expectSandbox($event('subscription.canceled', ['id' => $plus]), 'applied', 'Effective cancellation with mixed add-ons');
    expectSandbox(customerMediaStorage(1)['limitBytes'], 0, 'Effective cancellation releases storage entitlement');
    $transactions = [];
    $cancellations = 0;
    $respond = true;
    $cancelReplyLost = false;
    $settlesOnCancel = false;
    $switchRequest = static function ($path, $settings, $body, $timeout, $method = 'POST')
        use (&$transactions, &$cancellations, &$respond, &$cancelReplyLost, &$settlesOnCancel): array {
        if ($path === '/transactions') {
            $id = 'txn_' . str_pad((string) (100 + count($transactions)), 26, '0', STR_PAD_LEFT);
            $transactions[$id] = ['id' => $id, 'status' => 'draft', 'origin' => 'api',
                'collection_mode' => 'automatic', 'currency_code' => 'USD', 'subscription_id' => null, 'payments' => [],
                'custom_data' => $body['custom_data'], 'items' => [['price' => ['id' => $body['items'][0]['price_id']], 'quantity' => 1]]];
            return [201, ['data' => ['id' => $id]]];
        }
        $id = basename($path);
        if ($method === 'PATCH') {
            $cancellations++;
            expectSandbox($body, ['status' => 'canceled'], 'Cancel only the existing Sandbox checkout');
            if ($settlesOnCancel) {
                $transactions[$id]['status'] = 'paid';
                $transactions[$id]['payments'] = [['status' => 'captured']];
                return [400, ['error' => ['code' => 'transaction_invalid_status_change']]];
            }
            $transactions[$id]['status'] = 'canceled';
            if ($cancelReplyLost) {
                return [0, []];
            }
        }
        return $respond ? [200, ['data' => $transactions[$id]]] : [0, []];
    };
    $selected = static fn() => query('SELECT checkout_transaction FROM paddle_sandbox_accounts WHERE user_id = 6')->fetchColumn();
    $oldPlus = paddleSandboxCheckout(6, 'plus', $switchRequest)['transactionId'];
    expectSandbox(paddleSandboxCheckout(6, 'plus', $switchRequest)['transactionId'], $oldPlus, 'Same plan reuses unpaid checkout');
    $respond = false;
    expectSandboxError(static fn() => paddleSandboxCheckout(6, 'pro', $switchRequest), 503);
    expectSandbox($selected(), $oldPlus, 'Unreachable provider keeps the prior binding');
    $respond = true;
    foreach (['action_required', 'pending_no_action_required', 'captured', 'unknown'] as $payment) {
        $transactions[$oldPlus]['status'] = 'ready';
        $transactions[$oldPlus]['payments'] = [['status' => $payment]];
        expectSandboxError(static fn() => paddleSandboxCheckout(6, 'pro', $switchRequest), 409);
        expectSandbox($selected(), $oldPlus, 'Payment attempt preserves existing transaction');
    }
    expectSandbox([count($transactions), $cancellations], [1, 0], 'No mutation for a pending or uncertain payment');
    $transactions[$oldPlus]['payments'] = [['status' => 'error']];
    $newPro = paddleSandboxCheckout(6, 'pro', $switchRequest)['transactionId'];
    expectSandbox([$transactions[$oldPlus]['status'], $selected()], ['canceled', $newPro], 'Unpaid Plus replaced by Pro');
    $oldEvent = ['id' => $oldPlus, 'custom_data' => $transactions[$oldPlus]['custom_data']];
    expectSandbox($event('transaction.completed', $oldEvent), 'ignored', 'Late signed event cannot claim canceled checkout');
    $cancelReplyLost = true;
    expectSandboxError(static fn() => paddleSandboxCheckout(6, 'plus', $switchRequest), 409);
    expectSandbox([count($transactions), $selected()], [2, $newPro], 'Lost cancel response leaves local binding intact');
    $cancelReplyLost = false;
    $newPlus = paddleSandboxCheckout(6, 'plus', $switchRequest)['transactionId'];
    expectSandbox([$transactions[$newPro]['status'], $selected()], ['canceled', $newPlus], 'Unpaid Pro replaced by Plus');
    $settlesOnCancel = true;
    expectSandboxError(static fn() => paddleSandboxCheckout(6, 'pro', $switchRequest), 409);
    expectSandboxError(static fn() => paddleSandboxCheckout(6, 'plus', $switchRequest), 409);
    expectSandbox([count($transactions), $cancellations, $selected()], [3, 3, $newPlus],
        'Provider payment winning the race prevents replacement');
    $actor = ['id' => 7, 'access_version' => 1];
    $monthly = ['unit_price' => ['currency_code' => 'USD', 'amount' => '459'],
        'billing_cycle' => ['interval' => 'month', 'frequency' => 1], 'unit_price_overrides' => []];
    $planFields = ['usd_price' => '4.59', 'billing_frequency' => '1', 'billing_interval' => 'month'];
    $region = ['country_codes' => ['GB'], 'unit_price' => ['currency_code' => 'GBP', 'amount' => '410']];
    $regionalPlanPrice = array_replace($monthly, ['unit_price_overrides' => [$region]]);
    expectSandbox(adminSubscriptionEditorPricing($planFields, ['storage_gb' => 7], $regionalPlanPrice),
        [7, $regionalPlanPrice], 'Subscription edit preserves stored storage and regional amounts');
    expectSandbox(adminSubscriptionEditorPricing($planFields, null, productDraftPricing([])), [0, $monthly],
        'A new subscription defaults to recurring pricing and zero storage');
    expectSandboxError(static fn() => adminSubscriptionEditorPricing($planFields + ['charge_type' => 'one-time'],
        ['storage_gb' => 7], $regionalPlanPrice), 422);
    $oneTime = $monthly;
    $oneTime['billing_cycle'] = null;
    expectSandbox(adminSandboxSupported('sandbox_onetime_fixture', 'addon', null, $oneTime), false, 'Legacy one-time fixtures cannot publish from the catalog editor');
    expectSandbox(adminSandboxSupported('sandbox_onetime_fixture', 'addon', 5, $monthly), false, 'Fixture cannot become recurring storage');
    expectSandbox(adminSandboxSupported('extra_storage', 'addon', 5, $oneTime), false, 'Storage stays recurring');
    $productId = 'pro_' . str_repeat('a', 26);
    $priceId = 'pri_' . str_repeat('c', 26);
    $nextProduct = 'pro_' . str_repeat('b', 26);
    $nextPrice = 'pri_' . str_repeat('d', 26);
    $paddleProducts = [$productId => ['id' => $productId, 'status' => 'active', 'name' => 'Plus']];
    $paddlePrices = [PADDLE_SANDBOX_PRICES['plus']['id'] => ['product_id' => $productId]];
    $pricePosts = $productPosts = 0;
    $rejectPrice = true;
    $reveal = false;
    $badQuantity = false;
    $catalogRequest = static function (string $path, array $settings, ?array $body) use (&$paddleProducts, &$paddlePrices,
        &$pricePosts, &$productPosts, &$rejectPrice, &$reveal, &$badQuantity, $priceId, $nextPrice, $productId, $nextProduct): array {
        if ($path === '/products' && $body !== null) {
            $productPosts++;
            $paddleProducts[$nextProduct] = ['id' => $nextProduct, 'status' => 'active'] + $body;
            return [201, []]; // Paddle created the product but the response body was unavailable.
        }
        if ($path === '/prices' && $body !== null) {
            $pricePosts++;
            if ($rejectPrice) {
                return [403, ['error' => ['code' => 'forbidden']]];
            }
            $id = $body['product_id'] === $productId ? $priceId : $nextPrice;
            $paddlePrices[$id] = ['id' => $id, 'status' => 'active', 'type' => 'standard'] + $body;
            return $id === $priceId ? [0, []] : [201, ['data' => $paddlePrices[$id]]];
        }
        if (str_starts_with($path, '/prices?')) {
            return [200, ['data' => $reveal ? array_values($paddlePrices) : []]];
        }
        if (str_starts_with($path, '/products?')) {
            return [200, ['data' => array_values($paddleProducts)]];
        }
        $items = str_starts_with($path, '/products/') ? $paddleProducts : $paddlePrices;
        $item = $items[basename($path)];
        if ($badQuantity && basename($path) === $nextPrice) {
            $item['quantity']['maximum'] = 2;
        }
        return [200, ['data' => $item]];
    };
    $emptyCopy = ['caption' => '', 'summary' => '', 'details' => ''];
    $licenseForm = ['sub_kind'=>'license','charge_type'=>'one-time','usd_price'=>'4.59'];
    expectSandboxError(static fn() => adminAddonEditorPricing($licenseForm,null,null),422);
    expectSandboxError(static fn() => adminAddonEditorPricing($licenseForm,['sub_kind'=>'license'],$oneTime),409);
    $storageForm = ['sub_kind'=>'storage','charge_type'=>'recurring','storage_gb'=>'5']+$planFields;
    expectSandbox(adminAddonEditorPricing($storageForm,null,$regionalPlanPrice), ['storage',5,$regionalPlanPrice],
        'Storage preserves established regional prices');
    expectSandboxError(static fn() => adminAddonEditorPricing(array_replace($storageForm,['storage_gb'=>'0']),null,null),422);
    $noProvider = static fn() => throw new RuntimeException('This catalog save must not call Paddle');
    expectSandboxError(static fn() => adminSaveCatalogProduct($actor,'rejected_license','addon',0,'Catalog license',null,$oneTime,
        $settings,$noProvider,publish:false,copy:$emptyCopy,addonSubtype:'license'),409);
    adminSaveProductDraft($actor,'subtype_draft_test','addon',0,'Unclassified draft',null,$oneTime);
    $subtypeDraftVersion = (int) query("SELECT MAX(id) FROM commerce_product_versions WHERE product_code='subtype_draft_test'")->fetchColumn();
    adminSaveCatalogProduct($actor,'subtype_draft_test','addon',$subtypeDraftVersion,'Storage draft',5,$monthly,$settings,$noProvider,
        publish:false,copy:$emptyCopy,addonSubtype:'storage');
    expectSandbox(query("SELECT sub_kind FROM commerce_products WHERE code='subtype_draft_test'")->fetchColumn(),'storage',
        'Unpublished subtype can change in a versioned draft save');
    $savePlus = static fn() => adminSaveCatalogProduct($actor, 'plus', 'subscription', 2, 'Plus', 8,
        $monthly, $settings, $catalogRequest, status: 'active', previousStatus: 'active', copy: $emptyCopy, automatic: true);
    $oldParent = sandboxCatalog()['plans']['plus'];
    expectSandboxError($savePlus, 503);
    expectSandbox(sandboxPlanOffers()['plus']['cents'], 399, 'Rejection leaves prior checkout price');
    expectSandbox(query("SELECT status FROM commerce_sandbox_sync WHERE product_code='plus'")->fetchColumn(),
        'failed', 'Definitive rejection is persisted');
    expectSandbox(str_contains((string) query("SELECT error_message FROM commerce_sandbox_sync WHERE product_code='plus'")
        ->fetchColumn(), 'price.write'), true, 'Permission scope is reported');
    $rejectPrice = false;
    expectSandboxError($savePlus, 503);
    expectSandboxError($savePlus, 503);
    expectSandbox(query("SELECT status FROM commerce_sandbox_sync WHERE product_code='plus'")->fetchColumn(),
        'pending', 'Unresolved create remains pending across requests');
    expectSandbox($pricePosts, 2, 'Uncertain retry does not repeat the provider POST');
    expectSandbox(sandboxPlanOffers()['plus']['cents'], 399, 'Unresolved price leaves prior checkout price');
    $reveal = true;
    $savePlus();
    expectSandbox(sandboxPlanOffers()['plus'], ['id' => $priceId, 'cents' => 459], 'Tagged price is discovered and published');
    expectSandbox($savePlus(), 'Sandbox offer already published.', 'Repeated successful save is replay-safe');
    expectSandbox($pricePosts, 2, 'Reconciled price was reused without another POST');
    expectSandboxError(static fn() => adminSaveCatalogProduct($actor, 'plus', 'subscription', 2, 'Stale', 8,
        $monthly, $settings, $catalogRequest), 409);
    $latest = (int) query("SELECT MAX(id) FROM commerce_product_versions WHERE product_code='plus'")->fetchColumn();
    adminSaveCatalogProduct($actor, 'plus', 'subscription', $latest, 'One-time', 10, $oneTime, $settings, $catalogRequest);
    expectSandbox(sandboxPlanOffers()['plus']['cents'], 459, 'Unsupported edit stays a draft');
    $saveNew = static fn() => adminSaveCatalogProduct($actor, 'new_storage', 'addon', 0, 'New storage', 4,
        $monthly, $settings, $catalogRequest, status: 'active', previousStatus: 'inactive', copy: $emptyCopy, automatic: true, addonSubtype:'storage');
    expectSandboxError($saveNew, 503);
    expectSandbox(query("SELECT status FROM commerce_products WHERE code='new_storage'")->fetchColumn(),
        'inactive', 'Failed first Save never activates an unpublished offer');
    $badQuantity = true;
    expectSandboxError($saveNew, 503);
    expectSandbox(str_contains((string) query("SELECT error_message FROM commerce_sandbox_sync WHERE product_code='new_storage'")
        ->fetchColumn(), 'verification failed for quantity'), true, 'Verification reports the mismatched field');
    $badQuantity = false;
    $saveNew();
    expectSandbox(query("SELECT sub_kind FROM commerce_products WHERE code='new_storage'")->fetchColumn(),'storage','Storage type survives Paddle publication retry');
    $storageVersion = (int) query("SELECT MAX(id) FROM commerce_product_versions WHERE product_code='new_storage'")->fetchColumn();
    expectSandboxError(static fn() => adminSaveCatalogProduct($actor,'new_storage','addon',$storageVersion,'Reclassified',null,
        $oneTime,$settings,$noProvider,publish:false,copy:$emptyCopy,addonSubtype:'license'),409);
    expectSandbox($productPosts, 1, 'Retry reused tagged product after ambiguous creation');
    expectSandbox($pricePosts, 3, 'Verification retry reused the stored price');
    expectSandbox(array_column(sandboxStorageOffers('plus', $oldParent), 'gb'), [5], 'New add-ons require an explicit assignment');
    $newStorageOffer = sandboxCatalog()['prices'][$nextPrice];
    query('INSERT INTO commerce_subscription_addon_history (addon_offer_id,parent_offer_id,min_quantity,max_quantity) VALUES (?,?,1,100)',
        [$newStorageOffer, $oldParent]);
    sandboxCatalog(refresh: true);
    $original = paddleSandboxSubscriptionItems(['currency_code' => 'USD', 'items' => [
        ['price' => ['id' => PADDLE_SANDBOX_PRICES['plus']['id']], 'quantity' => 1],
        ['price' => ['id' => PADDLE_SANDBOX_STORAGE_PRICE], 'quantity' => 1],
        ['price' => ['id' => $nextPrice], 'quantity' => 2],
    ]]);
    expectSandbox([$original['base_storage_gb'], $original['storage_gb'], $original['unmapped']], [5, 13, false],
        'Historical base capacity and mixed storage are retained');
    $example = 'display_example';
    $examplePrice = $monthly;
    $examplePrice['unit_price']['amount'] = '1499';
    adminSaveCatalogProduct($actor, $example, 'subscription', 0, 'Example Plan', 0, $examplePrice, $settings);
    expectSandbox(sandboxDisplayPlanOffers(), [], 'Display draft is hidden');
    $exampleVersion = static fn(): int => (int) query('SELECT MAX(id) FROM commerce_product_versions WHERE product_code=?', [$example])
        ->fetchColumn();
    $legacyDisplay = static function (string $action) use ($actor, $example, $exampleVersion, $examplePrice): void {
        transaction(static function () use ($actor, $example, $exampleVersion, $examplePrice, $action): void {
            if ($action === 'publish') {
                adminSaveProductDraft($actor, $example, 'subscription', $exampleVersion(), 'Example Plan', 0, $examplePrice);
            }
            $result = query('CALL quotes_admin_sandbox_display_plan(?,?,?,?,?)',
                [$actor['id'], $actor['access_version'], $example, $exampleVersion(), $action]);
            expectSandbox($result->fetchColumn(), $action === 'publish' ? 'published' : 'withdrawn', 'Legacy display fixture');
            $result->closeCursor();
        });
        sandboxCatalog(refresh: true);
    };
    $legacyDisplay('publish');
    transaction(static fn() => adminSaveProductStatus($actor, $example, $exampleVersion(), 'inactive', 'active'));
    sandboxCatalog(refresh: true);
    $display = sandboxDisplayPlanOffers(visibleOnly: true)[$example];
    expectSandbox([$display['label'], (int) $display['amount_minor'], $display['billing_interval'], $display['provider_price']],
        ['Example Plan', 1499, 'month', null], 'Published presentation data is separate from provider checkout');
    expectSandbox(isset(sandboxPlanOffers()[$example]), false, 'Display plan is absent from buyable plans');
    expectSandbox(customerPlanQuotaBytes($example), 0, 'Display plan grants no quota');
    expectSandboxError(static fn() => paddleSandboxCheckout(6, $example, static function (): never {
        throw new RuntimeException('Display plan attempted provider checkout');
    }), 422);
    $legacyDisplay('withdraw');
    expectSandbox(sandboxDisplayPlanOffers(), [], 'Withdrawn display plan is hidden');
    $legacyDisplay('publish');
    $displayEditPrice = $examplePrice;
    $displayEditPrice['unit_price']['amount'] = '1599';
    expectSandbox(adminSaveCatalogProduct($actor, $example, 'subscription', $exampleVersion(), 'Edited display plan', 0,
        $displayEditPrice, $settings, static fn() => throw new RuntimeException('Display-only Save called Paddle'),
        status: 'active', previousStatus: 'active', copy: $emptyCopy, automatic: true),
        'Product saved and published.', 'Existing display-only plan saves locally');
    expectSandbox((int) sandboxDisplayPlanOffers(visibleOnly: true)[$example]['amount_minor'], 1599, 'New display price is published');
    expectSandbox(isset(sandboxPlanOffers()[$example]), false, 'Updating a display-only plan preserves purchase eligibility');
    $customProduct = 'pro_' . str_repeat('g', 26);
    $customPrice = 'pri_' . str_repeat('h', 26);
    $customResources = [];
    $publishCustom = static function (string $path, array $settings, ?array $body) use (
        &$customResources, $customProduct, $customPrice
    ): array {
        if ($body !== null) {
            $id = $path === '/products' ? $customProduct : $customPrice;
            $customResources[$id] = ['id' => $id, 'status' => 'active', 'type' => 'standard'] + $body;
            return [201, ['data' => $customResources[$id]]];
        }
        return [200, ['data' => $customResources[basename($path)]]];
    };
    $exampleTerms = ['capabilities' => ['collections'], 'upgrade_to' => 'pro'];
    adminSaveCatalogProduct($actor, $example, 'subscription', $exampleVersion(), 'Example Plan', 2,
        $examplePrice, $settings, $publishCustom, $exampleTerms);
    expectSandbox(sandboxDisplayPlanOffers(), [], 'Paid publication retires the display offer');
    expectSandbox(sandboxPlanOffers()[$example], ['id' => $customPrice, 'cents' => 1499], 'Custom subscription is purchasable');
    expectSandbox(commercePlanCapabilities(sandboxPlanOffer($example)), ['collections'], 'Capabilities are explicit');
    expectSandbox(sandboxPlanOffer($example)['upgrade_to'], 'pro', 'Historical fixed upgrade target is retained');
    expectSandbox(sandboxStorageOffers($example), [], 'Storage add-on requires its own capability');
    expectSandbox(isset(paddleCommerceCatalog('live')['prices'][$customPrice]), false, 'Sandbox mappings are isolated');
    $customSelection = paddleSandboxSubscriptionItems(['currency_code' => 'USD', 'items' => [
        ['price' => ['id' => $customPrice], 'quantity' => 1],
    ]]);
    expectSandbox([$customSelection['plan'], $customSelection['base_storage_gb']], [$example, 2],
        'Arbitrary mapped recurring offer resolves the declared plan and quota');
    $caption = ['caption' => 'Catalog caption', 'summary' => '<b>Overview</b>', 'details' => "First line\nSecond line"];
    $trap = static fn() => throw new RuntimeException('Copy-only edit called Paddle');
    $offerBeforeCopy = sandboxPlanOffer($example);
    $syncBeforeCopy = (int) query('SELECT COUNT(*) FROM commerce_sandbox_sync WHERE product_code=?', [$example])->fetchColumn();
    $saveCopy = static fn(bool $publish) => adminSaveCatalogProduct($actor, $example, 'subscription',
        $exampleVersion(), 'Example Plan', 2, $examplePrice, $settings, $trap, $exampleTerms,
        status: 'active', previousStatus: 'active', publish: $publish, copy: $caption);
    expectSandbox($saveCopy(false), 'Product draft saved.', 'Catalog copy draft saves locally');
    expectSandbox(commerceProductCopy(sandboxPlanOffer($example)), ['caption' => '', 'summary' => '', 'details' => ''],
        'Unpublished copy is excluded');
    $copyVersion = $exampleVersion();
    expectSandbox($saveCopy(true), 'Product copy published to Pricing.', 'Pure presentation publication uses no provider');
    $offerAfterCopy = sandboxPlanOffer($example);
    expectSandbox(commerceProductCopy($offerAfterCopy), $caption, 'Published multiline text is intact');
    expectSandbox($exampleVersion(), $copyVersion, 'Publishing reuses the saved copy draft');
    expectSandbox([$offerAfterCopy['offer_id'], $offerAfterCopy['source_version'], $offerAfterCopy['provider_price'],
        (int) query('SELECT COUNT(*) FROM commerce_sandbox_sync WHERE product_code=?', [$example])->fetchColumn()],
        [$offerBeforeCopy['offer_id'], $offerBeforeCopy['source_version'], $offerBeforeCopy['provider_price'], $syncBeforeCopy],
        'Copy publication leaves the checkout contract and sync jobs intact');
    $free = sandboxPlanOffer('free');
    $freeVersion = (int) $free['source_version'];
    $freePricing = productDraftPricing(query('SELECT * FROM commerce_product_versions WHERE id=?', [$freeVersion])->fetch());
    $cleared = ['caption' => '', 'summary' => '', 'details' => ''];
    expectSandbox(adminSaveCatalogProduct($actor, 'free', 'subscription', $freeVersion, 'Free', 0, $freePricing, $settings,
        $trap, status: 'active', previousStatus: 'active', copy: $cleared), 'Product copy published to Pricing.',
        'Free copy publishes without a provider SKU');
    expectSandbox(commerceProductCopy(sandboxPlanOffer('free')), $cleared, 'An intentionally cleared caption stays blank');
    $live = paddleCommerceCatalog('live', refresh: true);
    expectSandbox($live['offers'][$live['plans']['free']]['caption'], 'For everyday inspiration',
        'Sandbox-only Free copy does not affect the other environment');
    $localCopy = ['caption' => 'Local Free caption', 'summary' => '', 'details' => ''];
    $freeLatest = static fn(): int => (int) query("SELECT MAX(id) FROM commerce_product_versions WHERE product_code='free'")->fetchColumn();
    expectSandbox(adminSaveCatalogProduct($actor, 'free', 'subscription', $freeLatest(), 'Free revised', 0, $freePricing,
        null, $trap, status: 'active', previousStatus: 'active', copy: $localCopy, automatic: true),
        'Product saved and published.', 'Free Save publishes with no configured provider');
    expectSandbox(currentProducts()['free']['label'], 'Free revised', 'Free updates the local catalog');
    expectSandbox(commerceProductCopy(sandboxPlanOffer('free')), $localCopy, 'Free copy is visible in Sandbox');
    expectSandbox(sandboxPlanOffer('free', (int) $free['offer_id'])['state'], 'retired', 'Free retains its previous offer');
    transaction(static fn() => adminSaveProductDraft($actor, 'free', 'subscription', $freeLatest(), 'Unpublished QA draft', 0, $monthly));
    $outstandingFreeDraft = $freeLatest();
    expectSandbox(adminSaveCatalogProduct($actor, 'free', 'subscription', $outstandingFreeDraft, 'Free revised', 0, $freePricing,
        null, $trap, status: 'inactive', previousStatus: 'active', copy: $localCopy, automatic: true),
        'Product status saved.', 'Status-only Save can hide the published contract with an outstanding draft');
    expectSandbox($freeLatest(), $outstandingFreeDraft, 'Status-only Save preserves the outstanding draft version');
    expectSandbox(isset(sandboxPublishedBillingOffers(visibleOnly: true)['free']), false, 'Inactive Free is hidden');
    $activeVersion = $exampleVersion();
    $statusOnly = static fn(string $prior, string $next) => adminSaveCatalogProduct($actor, $example, 'subscription',
        $activeVersion, 'Example Plan', 2, $examplePrice, $settings,
        static fn() => throw new RuntimeException('Status-only edit wrote to Paddle'),
        $exampleTerms, status: $next, previousStatus: $prior, publish: false);
    expectSandbox($statusOnly('active', 'inactive'), 'Product status saved.', 'Status-only edit preserves version');
    expectSandbox($exampleVersion(), $activeVersion, 'Status-only edit preserves version ID');
    expectSandbox(isset(sandboxPlanOffers()[$example]), false, 'Inactive recurring offer is not sellable');
    expectSandboxError(static fn() => paddleSandboxCheckout(6, $example,
        static fn() => throw new RuntimeException('Inactive checkout called Paddle')), 422);
    expectSandbox(paddleSandboxSubscriptionItems(['currency_code' => 'USD', 'items' => [
        ['price' => ['id' => $customPrice], 'quantity' => 1],
    ]])['plan'], $example, 'Inactive offer remains readable for pending and historical payments');
    expectSandbox($statusOnly('inactive', 'retired'), 'Product status saved.', 'Retired is saved without provider writes');
    expectSandbox(sandboxPlanOffer($example)['state'], 'published', 'Status does not rewrite offer state');
    $fixtureCode = 'sandbox_onetime_fixture';
    adminSaveCatalogProduct($actor, 'display_draft_fixture', 'addon', 0, 'Private draft', null, $oneTime, $settings);
    query('INSERT INTO commerce_sandbox_catalog_fixtures (product_code) VALUES (?)', ['display_draft_fixture']);
    $draftVersion = (int) query("SELECT MAX(id) FROM commerce_product_versions WHERE product_code='display_draft_fixture'")->fetchColumn();
    transaction(static fn() => adminSaveProductStatus($actor, 'display_draft_fixture', $draftVersion, 'inactive', 'active'));
    sandboxCatalog(refresh: true);
    expectSandbox(sandboxPublishedFixtureOffers(visibleOnly: true), [], 'An active draft has no publishable offer');
    transaction(static fn() => adminSaveProductStatus($actor, 'display_draft_fixture', $draftVersion, 'active', 'inactive'));
    transaction(static fn() => adminSaveProductDraft($actor, $fixtureCode, 'addon', 0, 'License', null, $oneTime));
    $fixtureVersion = (int) query('SELECT MAX(id) FROM commerce_product_versions WHERE product_code=?', [$fixtureCode])->fetchColumn();
    query('INSERT INTO commerce_variants (product_code,source_version,label) VALUES (?, ?, ?)', [$fixtureCode, $fixtureVersion, 'License']);
    $fixtureVariant = (int) db()->lastInsertId();
    query("INSERT INTO commerce_variant_fulfillment (variant_id,kind) VALUES (?,'instruction')", [$fixtureVariant]);
    query("INSERT INTO commerce_offers (variant_id,channel,state,currency,amount_minor)
        VALUES (?,'billing','published','USD',125)", [$fixtureVariant]);
    $fixtureOffer = (int) db()->lastInsertId();
    query("INSERT INTO commerce_offer_mappings (offer_id,provider,environment,provider_price,verified_at)
        VALUES (?,'paddle','sandbox',?,UTC_TIMESTAMP(6))", [$fixtureOffer, 'pri_' . str_repeat('f', 26)]);
    query("INSERT INTO commerce_variants (product_code,source_version,label) VALUES ('display_draft_fixture',?,'Private example')",
        [$draftVersion]);
    $privateVariant = (int) db()->lastInsertId();
    query("INSERT INTO commerce_variant_fulfillment (variant_id,kind) VALUES (?,'instruction')", [$privateVariant]);
    query("INSERT INTO commerce_offers (variant_id,channel,state,currency,amount_minor)
        VALUES (?,'billing','published','USD',75)", [$privateVariant]);
    query("INSERT INTO commerce_offer_mappings (offer_id,provider,environment,provider_price,verified_at)
        VALUES (?,'paddle','sandbox',?,UTC_TIMESTAMP(6))", [(int) db()->lastInsertId(), 'pri_' . str_repeat('e', 26)]);
    sandboxCatalog(refresh: true);
    expectSandbox(sandboxPublishedFixtureOffers(visibleOnly: true), [], 'Published fixture is private by default');
    transaction(static fn() => adminSaveProductStatus($actor, $fixtureCode, $fixtureVersion, 'inactive', 'active'));
    sandboxCatalog(refresh: true);
    expectSandbox(array_keys(sandboxPublishedFixtureOffers(visibleOnly: true)), [$fixtureCode], 'Only selected fixture is visible');
    expectSandbox(isset(sandboxPublishedBillingOffers()[$fixtureCode]), false, 'Selected fixture stays outside purchase catalog');
    transaction(static fn() => adminSaveProductStatus($actor, $fixtureCode, $fixtureVersion, 'active', 'retired'));
    sandboxCatalog(refresh: true);
    expectSandbox(sandboxPublishedFixtureOffers(visibleOnly: true), [], 'Visibility can be withdrawn independently of publication');
    $features = commercePricingFeatureGroups(['free','plus','pro']);
    expectSandbox(array_map(static fn($group) => count($group['references']), $features),
        ['discover-engage'=>4,'collections'=>2,'creator-developer'=>2], 'Feature seed covers the deployed comparison');
    expectSandbox(array_keys($features['creator-developer']['references']['api-access']['plans']), ['pro'], 'Feature seed preserves plan differences');
    $saveFeatures = static function (string $plan, int $version, ?int $gb, array $assigned, int $user = 7): string {
        return transaction(static function () use ($plan, $version, $gb, $assigned, $user): string {
            $stmt = query('CALL quotes_admin_save_plan_features(?,?,?,?,?,?)', [$user,1,$plan,$version,$gb,jsonValue($assigned)]);
            $result = $stmt->fetchColumn();
            $stmt->closeCursor();
            return $result;
        });
    };
    expectSandbox($saveFeatures('pro', 0, 23, ['api-access','api-access']), 'unavailable', 'Duplicate references are rejected in storage');
    expectSandbox($saveFeatures('pro', 0, 23, ['api-access'], 5), 'forbidden', 'Database rejects unauthorized feature writes');
    expectSandbox($saveFeatures('pro', 0, 23, ['api-access']), 'saved', 'Initial editable quota and reference assignment');
    expectSandbox($saveFeatures('pro', 0, 40, []), 'stale', 'Stale settings revision cannot override the winner');
    expectSandbox(commercePlanIncludedStorage('pro', sandboxPlanOffer('pro')), 23, 'Published Pro allowance changes');
    expectSandbox((int) sandboxPlanOffer('pro')['capacity_gb'], 15, 'Original offer capacity is immutable');
    expectSandbox(commercePricingFeatureGroups(['pro'])['creator-developer']['references']['api-access']['plans'], ['pro'=>true],
        'Admin selection is used for customer comparison');
    expectSandbox($saveFeatures('plus', 0, null, []), 'saved', 'An empty plan assignment set persists');
    expectSandbox(commercePricingFeatureGroups(['plus']), [], 'Empty plan adds no comparison rows');
    expectSandbox(in_array('collections', commercePlanCapabilities(sandboxPlanOffer('plus')), true), true, 'Display edits never alter runtime terms');
    query("UPDATE commerce_feature_references SET label='Renamed API access' WHERE reference_key='api-access'");
    expectSandbox(commercePricingFeatureGroups(['pro'])['creator-developer']['references']['api-access']['label'],
        'Renamed API access', 'Assignments follow the current library label');
    query("UPDATE commerce_feature_references SET retired_at=UTC_TIMESTAMP(6) WHERE reference_key='api-access'");
    expectSandbox(commercePricingFeatureGroups(['pro']), [], 'Retirement hides assigned references');
    expectSandbox($saveFeatures('plus', 1, null, ['api-access']), 'unavailable', 'New retired associations are rejected');
    expectSandbox($saveFeatures('pro', 1, 23, ['api-access']), 'saved', 'An existing retired association can remain');

    query("INSERT INTO users (id,email,role,active) VALUES (8,'quota8@example.com','customer',TRUE),(9,'quota9@example.com','customer',TRUE)");
    $checkoutForQuota = static function (int $user) use (&$entities, $event, $clock): array {
        $txn = 'txn_' . str_repeat((string)$user, 26);
        $sub = 'sub_' . str_repeat((string)$user, 26);
        $customer = 'ctm_' . str_repeat((string)$user, 26);
        paddleSandboxCheckout($user, 'pro', static function ($path, $settings, $body) use ($txn, $sub, $customer, $clock, &$entities): array {
            expectSandbox($body['items'][0]['price_id'], PADDLE_SANDBOX_PRICES['pro']['id'], 'Storage-only edit preserves checkout price');
            $common = ['customer_id'=>$customer,'currency_code'=>'USD','custom_data'=>$body['custom_data'],
                'items'=>[['price'=>['id'=>$body['items'][0]['price_id']],'quantity'=>1]]];
            $entities['transactions'][$txn] = $common + ['id'=>$txn,'status'=>'completed','origin'=>'api',
                'subscription_id'=>$sub,'created_at'=>gmdate('Y-m-d\TH:i:s\Z', $clock + 20)];
            $entities['subscriptions'][$sub] = $common + ['id'=>$sub,'status'=>'active','updated_at'=>gmdate('Y-m-d\TH:i:s\Z', $clock + 20)];
            return [201,['data'=>['id'=>$txn]]];
        });
        $activate = static fn() => $event('transaction.completed', [
            'id'=>$txn,'custom_data'=>$entities['transactions'][$txn]['custom_data'],
        ]);
        return [$sub,$activate];
    };
    [$quotaSub,$activateOld] = $checkoutForQuota(8);
    expectSandbox($saveFeatures('pro', 1, 29, []), 'saved', 'Updating quota and removing a retired assignment');
    expectSandbox($activateOld(), 'applied', 'Pending checkout retains quoted quota');
    expectSandbox(customerMediaQuotaBytes(8), 23_000_000_000, 'Pending checkout used earlier published quota');
    [, $activateNew] = $checkoutForQuota(9);
    expectSandbox($activateNew(), 'applied', 'New purchase activates');
    expectSandbox(customerMediaQuotaBytes(9), 29_000_000_000, 'New checkout uses current allowance');
    $entities['subscriptions'][$quotaSub]['status'] = 'paused';
    $entities['subscriptions'][$quotaSub]['updated_at'] = gmdate('Y-m-d\TH:i:s\Z', $clock + 21);
    expectSandbox($event('subscription.paused', ['id'=>$quotaSub]), 'applied', 'Pause removes paid entitlement');
    $entities['subscriptions'][$quotaSub]['status'] = 'active';
    $entities['subscriptions'][$quotaSub]['updated_at'] = gmdate('Y-m-d\TH:i:s\Z', $clock + 22);
    expectSandbox($event('subscription.activated', ['id'=>$quotaSub]), 'applied', 'Resume retains paid allowance history');
    expectSandbox(customerMediaQuotaBytes(8), 23_000_000_000, 'Lifecycle resume preserves existing quota');
    expectSandbox($saveFeatures('free', 0, 2, []), 'saved', 'Free allowance publishes without Paddle');
    expectSandbox(customerMediaQuotaBytes(2), 2_000_000_000, 'Free runtime quota uses the edited value');
    $saveAddons = static function (string $plan, int $version, array $rules, int $user = 7): string {
        $result = transaction(static function () use ($plan, $version, $rules, $user): string {
            $stmt = query('CALL quotes_admin_save_plan_addons(?,?,?,?,?)', [$user,1,$plan,$version,jsonValue($rules)]);
            $result = $stmt->fetchColumn();
            $stmt->closeCursor();
            return $result;
        });
        sandboxCatalog(refresh: true);
        return $result;
    };
    $publishFixture = static function (string $code, string $kind, int $gb, string $price) use ($actor, $monthly): int {
        return transaction(static function () use ($code, $kind, $gb, $price, $actor, $monthly): int {
            $expected = (int) query('SELECT MAX(id) FROM commerce_product_versions WHERE product_code=?', [$code])->fetchColumn();
            adminSaveProductDraft($actor, $code, $kind, $expected, $code, $gb, $monthly);
            $version = (int) query('SELECT MAX(id) FROM commerce_product_versions WHERE product_code=?', [$code])->fetchColumn();
            if ($kind === 'subscription') {
                $terms = sandboxPlanOffer($code);
                query('INSERT INTO commerce_plan_terms (source_version,capabilities,upgrade_to) VALUES (?,?,?)',
                    [$version,jsonValue(commercePlanCapabilities($terms)),$terms['upgrade_to'] ?? null]);
            }
            $product = 'pro_' . bin2hex(random_bytes(13));
            query('INSERT INTO commerce_sandbox_sync (version_id,product_code,previous_version,content_hash,product_key,price_key,provider_product,provider_price)
                VALUES (?,?,?,?,?,?,?,?)', [$version,$code,$expected,hash('sha256',$price),bin2hex(random_bytes(16)),
                bin2hex(random_bytes(16)),$product,$price]);
            $publish = query('CALL quotes_admin_publish_sandbox_offer(?,?,?,?,?,?)',
                [(int) $actor['id'],(int) $actor['access_version'],$code,$version,$product,$price]);
            expectSandbox($publish->fetchColumn(), 'published', 'Catalog publication succeeds');
            $publish->closeCursor();
            if ($expected === 0) adminSaveProductStatus($actor, $code, $version, 'inactive', 'active');
            return (int) query("SELECT offer_id FROM commerce_offer_mappings WHERE provider='paddle' AND environment='sandbox' AND provider_price=?", [$price])->fetchColumn();
        });
    };
    $catalog = sandboxCatalog();
    $legacyStorage = $catalog['prices'][PADDLE_SANDBOX_STORAGE_PRICE];
    $proParent = $catalog['plans']['pro'];
    $legacy = sandboxStorageOffers('pro')[$legacyStorage];
    expectSandbox([$legacy['minimum'],$legacy['maximum']], [1,100], 'Migration preserves inherited quantity rules');
    $configured = ['code'=>'policy_storage','minimum'=>2,'maximum'=>3];
    $legacyRule = ['code'=>'extra_storage','minimum'=>1,'maximum'=>100];
    $newPrice = 'pri_' . str_repeat('v', 26);
    $newAddon = $publishFixture('policy_storage','addon',4,$newPrice);
    sandboxCatalog(refresh: true);
    expectSandbox(sandboxCatalog()['eligibility'][$newAddon] ?? [], [], 'A new add-on inherits no plan capability assignments');
    expectSandbox(isset(sandboxStorageOffers('pro')[$newAddon]), false, 'Unassigned addon cannot be purchased');
    expectSandbox($saveAddons('pro', 0, [$configured], 5), 'forbidden', 'Unauthorized rule save is denied');
    expectSandbox($saveAddons('pro', 0, [$configured,$configured]), 'invalid', 'Duplicate rule is denied');
    expectSandbox($saveAddons('pro', 0, [['code'=>'free','minimum'=>1,'maximum'=>1]]), 'invalid', 'Plan cannot be attached as addon');
    expectSandbox($saveAddons('pro', 0, [$legacyRule,$configured]), 'saved', 'Explicit Pro eligibility saves');
    expectSandbox($saveAddons('pro', 0, []), 'stale', 'Stale write cannot clear the saved set');
    expectSandbox($saveAddons('plus', 0, []), 'saved', 'Keep an explicit empty set for a second plan');
    expectSandbox(sandboxStorageOffers('plus'), [], 'Independent explicit empty selection overrides all legacy rules');
    expectSandbox(sandboxStoragePricingOffers()[$newAddon]['eligible'], ['pro'], 'Pricing uses the same purchasable rules');
    query("UPDATE commerce_offers SET billing_interval='year' WHERE id=?", [$newAddon]);
    sandboxCatalog(refresh: true);
    expectSandbox(isset(sandboxStorageOffers('pro')[$newAddon]), false, 'Incompatible billing cadence rules out purchase');
    query("UPDATE commerce_offers SET billing_interval='month' WHERE id=?", [$newAddon]);
    $entities['subscriptions'][$quotaSub]['collection_mode'] = 'automatic';
    $addOnPatches = 0;
    $addOnRequest = static function ($path, $settings, $body, $timeout, $method) use (&$addOnPatches, $quotaSub): array {
        expectSandbox($method, 'PATCH', 'Provider change is submitted by PATCH');
        if ($path === "/subscriptions/$quotaSub") {
            $addOnPatches++;
            return [0, []]; // No response to the submitted purchase.
        }
        expectSandbox($path, "/subscriptions/$quotaSub/preview", 'Provider preview route');
        return [200,['data'=>['next_billed_at'=>'2026-12-03T00:00:00Z',
            'next_transaction'=>['details'=>['totals'=>['currency_code'=>'USD','grand_total'=>'1917']]]]]];
    };
    $previewAddon = static fn(int $quantity) => paddleSandboxChangePreview(8,$settings,'storage',$quantity,$get,$addOnRequest,$newAddon);
    expectSandboxError(static fn() => $previewAddon(1), 422);
    expectSandboxError(static fn() => $previewAddon(4), 422);
    $approved = $previewAddon(2);
    expectSandbox($approved['additional_gb'], 8, 'Selection recognizes two payable units');
    expectSandbox($saveAddons('pro', 1, [$legacyRule]), 'saved', 'Remove custom eligibility before confirmation');
    expectSandboxError(static fn() => paddleSandboxConfirmChange(8,$settings,$approved,$get,$addOnRequest), 422);
    expectSandbox($addOnPatches, 0, 'A removed offer cannot be purchased with an existing quote');
    expectSandbox($saveAddons('pro', 2, [$legacyRule,$configured]), 'saved', 'Reapply explicit custom eligibility');
    $approved = $previewAddon(2);
    expectSandboxError(static fn() => paddleSandboxConfirmChange(8,$settings,$approved,$get,$addOnRequest), 503);
    expectSandbox($addOnPatches, 1, 'Provider received a single eligible purchase');
    expectSandbox($saveAddons('pro', 3, [$legacyRule]), 'saved', 'Remove eligibility after provider submission');
    $entities['subscriptions'][$quotaSub]['items'][] = ['price'=>['id'=>$newPrice],'quantity'=>2];
    $entities['subscriptions'][$quotaSub]['updated_at'] = gmdate('Y-m-d\TH:i:s\Z',$clock + 23);
    expectSandbox($event('subscription.updated',['id'=>$quotaSub]), 'applied', 'The in-flight purchase is recognized after removal');
    expectSandbox(customerMediaQuotaBytes(8), 31_000_000_000, 'Purchased capacity is preserved at the earlier rates');
    expectSandboxError(static fn() => $previewAddon(1), 422);
    $entities['subscriptions'][$quotaSub]['updated_at'] = gmdate('Y-m-d\TH:i:s\Z',$clock + 24);
    expectSandbox($event('subscription.updated',['id'=>$quotaSub]), 'applied', 'Renewal keeps the purchased addon');
    expectSandbox(customerMediaQuotaBytes(8), 31_000_000_000, 'Renewal does not reapply purchase policy to historical items');
    expectSandbox($saveAddons('pro', 4, [$configured]), 'saved', 'The stable rule can be reassigned');
    $nextAddon = $publishFixture('policy_storage','addon',6,'pri_' . str_repeat('w',26));
    $nextPro = $publishFixture('pro','subscription',15,'pri_' . str_repeat('x',26));
    sandboxCatalog(refresh: true);
    expectSandbox(array_keys(sandboxStorageOffers('pro',$nextPro)), [$nextAddon], 'Eligibility follows both republished products');
    $inheritedRule = sandboxCatalog()['eligibility'][$legacyStorage][$nextPro];
    expectSandbox([(int) $inheritedRule['min_quantity'], (int) $inheritedRule['max_quantity']], [1,100],
        'Plan publication preserves historical eligibility even without the storage flag');
    expectSandbox(sandboxStoragePricingOffers()[$nextAddon]['eligible'], ['pro'], 'Pricing reflects the assignment after both publications');
    expectSandbox([sandboxStorageOffers('pro',$nextPro)[$nextAddon]['minimum'], sandboxStorageOffers('pro',$nextPro)[$nextAddon]['maximum']],
        [2,3], 'Both publications retain explicit quantity bounds');
    expectSandbox(array_keys(sandboxStorageOffers('pro',$proParent)), [$nextAddon], 'Customers on an earlier parent offer have the new selection');
    expectSandbox(paddleSandboxSubscriptionItems($entities['subscriptions'][$quotaSub])['storage_gb'], 8,
        'Earlier subscriptions retain the original addon capacity and offer price');
    $regionCheck = sandboxPlanOffer('pro');
    query("INSERT INTO commerce_offer_country_prices (offer_id,country,currency,amount_minor) VALUES (?,'GB','GBP',325)",
        [$regionCheck['offer_id']]);
    sandboxCatalog(refresh: true);
    expectSandbox(commerceOfferUnitPrice(sandboxPlanOffer('pro'), 'GB'), ['currency_code'=>'GBP','amount'=>'325'],
        'Published country rate matches GB');
    expectSandbox(commerceOfferUnitPrice(sandboxPlanOffer('pro'), 'US'), ['currency_code'=>'USD','amount'=>'459'],
        'Unmatched countries retain the USD default');
    $readGBP = static fn(string $kind, string $id): array => array_replace($get($kind,$id), ['currency_code'=>'GBP']);
    $previewGBP = static function ($path,$settings,$body): array {
        expectSandbox(isset($body['currency_code']),false,'Subscription change preserves the existing currency');
        return [200,['data'=>['next_billed_at'=>'2026-12-03T00:00:00Z',
            'next_transaction'=>['details'=>['totals'=>['currency_code'=>'GBP','grand_total'=>'525']]]]]];
    };
    $regionQuote = paddleSandboxChangePreview(8,$settings,'storage',2,$readGBP,$previewGBP,$nextAddon);
    expectSandbox(paddleSandboxQuoteDisplay($regionQuote)['Next monthly renewal'],'GBP 5.25',
        'Localized provider quote uses its verified currency and minor units');
    $legacyPlan = 'inherited_retirement_fixture';
    $legacyPreviousParent = $publishFixture($legacyPlan,'subscription',1,'pri_' . bin2hex(random_bytes(13)));
    $legacyParent = $publishFixture($legacyPlan,'subscription',2,'pri_' . bin2hex(random_bytes(13)));
    query("INSERT INTO commerce_addon_eligibility (addon_offer_id,parent_offer_id,attachment_scope,min_quantity,max_quantity)
        VALUES (?,?,'subscription',2,3),(?,?,'subscription',1,100),(?,?,'subscription',1,2)",
        [$nextAddon,$legacyParent,$legacyStorage,$legacyParent,$retiredOffer,$legacyParent]);
    query("INSERT INTO commerce_addon_eligibility (addon_offer_id,parent_offer_id,attachment_scope,min_quantity,max_quantity)
        VALUES (?,?,'subscription',2,4)",[$newStorageOffer,$legacyPreviousParent]);
    adminSaveProductDraft($actor,'inactive_retirement_fixture','addon',0,'Inactive add-on fixture',3,$monthly);
    $inactiveRule = ['code'=>'inactive_retirement_fixture','minimum'=>1,'maximum'=>6];
    $oldRetiredRule = ['code'=>'fixture_storage_10','minimum'=>1,'maximum'=>2];
    expectSandbox($saveAddons('pro',5,[$configured,$inactiveRule,$legacyRule,$oldRetiredRule]), 'saved',
        'Build an explicit policy containing an existing retired product before migration');
    expectSandbox($saveAddons('plus',1,[$configured]), 'saved', 'Assign the add-on to a second explicit plan');
    $admin->exec(file_get_contents($root . '/database/migrations/077_retired_plan_addons.sql'));
    $admin->exec(substr($reverseAddonMigration,$reverseAddonProcedures));
    $proOptions = adminPlanAddonState('pro', true);
    $plusOptions = adminPlanAddonState('plus', true);
    $inheritedOptions = adminPlanAddonState($legacyPlan, true);
    $planProducts = query("SELECT p.code,p.kind,v.label FROM commerce_products p JOIN commerce_product_versions v
        ON v.id=(SELECT MAX(latest.id) FROM commerce_product_versions latest WHERE latest.product_code=p.code)
        WHERE p.kind='subscription'")->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
    $assignedPlans = static function (string $addon) use ($planProducts): array {
        $plans = array_keys(adminAddonAssignedPlans($addon,true,$planProducts));
        sort($plans);
        return $plans;
    };
    expectSandbox($assignedPlans('policy_storage'),[$legacyPlan,'plus','pro'], 'Reverse view includes explicit and inherited assignments');
    expectSandbox(array_values(array_intersect($assignedPlans('extra_storage'),[$legacyPlan,'plus','pro'])),
        [$legacyPlan,'pro'], 'Reverse view preserves explicit exclusions over inherited rules');
    $emptyPolicy = sandboxCatalog();
    $emptyPolicy['addon_policy'][$legacyPlan] = [];
    expectSandbox(commercePlanAddonAssignments($emptyPolicy,$legacyPlan),[], 'An explicit empty selection overrides all inherited rules');
    expectSandbox($assignedPlans('inactive_retirement_fixture'),['pro'], 'Reverse view includes assigned inactive add-ons');
    [$reverse] = adminAddonPlanModel('policy_storage',true);
    expectSandboxError(static fn() => adminSaveAddonPlans(['id'=>5,'access_version'=>1],'policy_storage',true,$reverse['revision'],[]),403);
    expectSandboxError(static fn() => adminSaveAddonPlans($actor,'policy_storage',true,$reverse['revision'],['pro','missing_fixture']),422);
    expectSandbox(adminAddonPlanModel('policy_storage',true)[0],$reverse,'Invalid reverse submission applies no changes');
    $proRuleVersion = (int) query("SELECT version FROM commerce_plan_addon_versions WHERE product_code='pro'")->fetchColumn();
    query("UPDATE commerce_plan_addon_versions SET version=4294967295 WHERE product_code='pro'");
    [$lastVersion] = adminAddonPlanModel('policy_storage',true);
    expectSandboxError(static fn() => adminSaveAddonPlans($actor,'policy_storage',true,$lastVersion['revision'],['plus']),409);
    expectSandbox(adminAddonPlanModel('policy_storage',true)[0],$lastVersion,
        'A failure on the second plan rolls back the earlier assignment change and revision');
    query("UPDATE commerce_plan_addon_versions SET version=? WHERE product_code='pro'",[$proRuleVersion]);
    $reverse = adminSaveAddonPlans($actor,'policy_storage',true,$reverse['revision'],['plus','pro']);
    expectSandbox($reverse['assigned'],['plus','pro'],'Reverse Save removes an inherited assignment');
    expectSandbox(isset(sandboxStorageOffers($legacyPlan)[$nextAddon]),false,'Inherited exclusion blocks future purchases');
    expectSandbox(sandboxStorageOffers($legacyPlan)[$legacyStorage]['maximum'],100,'Other inherited offers remain purchasable');
    expectSandbox(sandboxStorageOffers($legacyPlan,$legacyPreviousParent)[$newStorageOffer]['minimum'],2,
        'An unrelated historical-only assignment retains its own quantity bounds');
    expectSandbox(isset(sandboxStorageOffers($legacyPlan)[$newStorageOffer]),false,
        'An unrelated historical-only assignment does not gain eligibility on the newer plan');
    expectSandbox(sandboxStorageOffers('pro')[$nextAddon]['minimum'],2,'Untouched explicit assignment retains its minimum');
    $reverse = adminSaveAddonPlans($actor,'policy_storage',true,$reverse['revision'],[$legacyPlan,'plus','pro']);
    expectSandbox(sandboxStorageOffers($legacyPlan)[$nextAddon]['minimum'],2,'Reassigning the inherited offer retains its limit');
    $priorReverse = $reverse;
    expectSandbox($saveAddons('plus',$plusOptions['version'],[$configured]),'saved','Plan editor advances the shared version');
    expectSandboxError(static fn() => adminSaveAddonPlans($actor,'policy_storage',true,$priorReverse['revision'],[]),409);
    $proOptions = adminPlanAddonState('pro',true);
    $plusOptions = adminPlanAddonState('plus',true);
    $inheritedOptions = adminPlanAddonState($legacyPlan,true);
    [$beforeRetire] = adminAddonPlanModel('policy_storage',true);
    expectSandbox(in_array('fixture_storage_10', array_column($proOptions['addons'], 'key'), true), false,
        'Previously retired add-on is absent from the picker');
    expectSandbox(in_array('fixture_storage_10', $proOptions['assigned'], true), false,
        'Migration clears old explicit retired assignments');
    expectSandbox(isset(sandboxCatalog()['eligibility'][$retiredOffer][$legacyParent]), false, 'Migration clears inherited purchase eligibility');
    expectSandbox(isset(sandboxCatalog()['addon_history'][$retiredOffer][$legacyParent]), true, 'Migration preserves the historical quantity rule');

    $setStorageStatus = static function (string $before, string $after) use ($actor): void {
        $version = (int) query("SELECT MAX(id) FROM commerce_product_versions WHERE product_code='policy_storage'")->fetchColumn();
        transaction(static fn() => adminSaveProductStatus($actor,'policy_storage',$version,$before,$after));
    };
    $setStorageStatus('active','retired');
    expectSandboxError(static fn() => adminSaveAddonPlans($actor,'policy_storage',true,$beforeRetire['revision'],[]),409);
    expectSandbox($assignedPlans('policy_storage'),[], 'Retired add-on reverse view is empty');
    $retiredPro = adminPlanAddonState('pro', true);
    $retiredPlus = adminPlanAddonState('plus', true);
    $retiredInherited = adminPlanAddonState($legacyPlan, true);
    expectSandbox([$retiredPro['version'], $retiredPlus['version'], $retiredInherited['version']],
        [$proOptions['version']+1,$plusOptions['version']+1,$inheritedOptions['version']+1],
        'Retirement invalidates every affected explicit and inherited editor');
    foreach ([$retiredPro,$retiredPlus,$retiredInherited] as $editor) {
        expectSandbox(in_array('policy_storage', array_column($editor['addons'], 'key'), true), false, 'Retired offer is hidden');
        expectSandbox(in_array('policy_storage', $editor['assigned'], true), false, 'Retired assignment is removed');
    }
    $survivors = array_column($retiredPro['addons'], null, 'key');
    expectSandbox($survivors['inactive_retirement_fixture']['status'], 'inactive', 'Inactive choices remain visible');
    expectSandbox(array_values(array_intersect($retiredPro['assigned'], ['extra_storage','inactive_retirement_fixture'])),
        ['extra_storage','inactive_retirement_fixture'], 'Unrelated active and inactive assignments survive');
    expectSandbox($survivors['inactive_retirement_fixture']['maximum'],6,'Inactive quantity limits survive');
    expectSandbox($retiredInherited['assigned'], ['extra_storage'], 'Unaffected inherited assignment survives');
    expectSandbox(isset(sandboxStoragePricingOffers()[$nextAddon]), false, 'Retired offer is absent in Pricing');
    expectSandboxError(static fn() => paddleSandboxChangePreview(8,$settings,'storage',2,$readGBP,$previewGBP,$nextAddon), 422);
    expectSandbox($saveAddons('pro',$proOptions['version'],[$configured]),'stale','Old explicit editor cannot restore retirement');
    expectSandbox($saveAddons('pro',$retiredPro['version'],[$configured]),'invalid','Fresh editor cannot submit a retired add-on');
    expectSandbox(paddleSandboxSubscriptionItems($entities['subscriptions'][$quotaSub])['storage_gb'],8,
        'The same purchased storage price and quantity still reconcile');
    $entities['subscriptions'][$quotaSub]['updated_at'] = gmdate('Y-m-d\TH:i:s\Z',$clock + 25);
    expectSandbox($event('subscription.updated',['id'=>$quotaSub]), 'applied', 'A renewal update still applies after retirement');
    expectSandbox(customerMediaQuotaBytes(8),31_000_000_000,'A renewed historical subscription retains its purchased quota');

    $setStorageStatus('retired','active');
    expectSandboxError(static fn() => adminSaveAddonPlans($actor,'policy_storage',true,$beforeRetire['revision'],[]),409);
    expectSandbox($assignedPlans('policy_storage'),[], 'Reactivation does not restore reverse assignments');
    $reactivated = adminPlanAddonState($legacyPlan, true);
    expectSandbox(isset(sandboxStorageOffers($legacyPlan)[$nextAddon]),false,'Reactivation does not restore inherited eligibility');
    expectSandbox(isset(sandboxStorageOffers('pro')[$nextAddon]),false,'Reactivation does not restore explicit eligibility');
    expectSandbox($saveAddons($legacyPlan,$inheritedOptions['version'],[$configured]),'stale',
        'An old inherited editor stays stale after reactivation');
    expectSandbox($saveAddons($legacyPlan,$reactivated['version'],[$legacyRule,$configured]),'saved',
        'A fresh explicit assignment can restore purchases');
    expectSandbox(sandboxStorageOffers($legacyPlan)[$nextAddon]['minimum'],2,'Reassignment uses the explicit quantity bounds');
    expectSandbox($assignedPlans('policy_storage'),[$legacyPlan], 'Reverse view reflects a fresh explicit assignment');
    [$reverse] = adminAddonPlanModel('policy_storage',true);
    $reverse = adminSaveAddonPlans($actor,'policy_storage',true,$reverse['revision'],[$legacyPlan,'plus','pro']);
    expectSandbox($reverse['assigned'],[$legacyPlan,'plus','pro'],'A reverse Save adds multiple plans together');
    expectSandbox(isset(sandboxStorageOffers('pro')[$nextAddon]),true,'Plan-side purchase catalog sees the reverse assignment');
    $pendingReverseQuote = paddleSandboxChangePreview(8,$settings,'storage',2,$readGBP,$previewGBP,$nextAddon);
    $cleared = adminSaveAddonPlans($actor,'policy_storage',true,$reverse['revision'],[]);
    expectSandbox($cleared['assigned'],[],'Reverse Clear removes every selected plan');
    expectSandboxError(static fn() => paddleSandboxConfirmChange(8,$settings,$pendingReverseQuote,$readGBP,$previewGBP),422);
    expectSandbox(customerMediaQuotaBytes(8),31_000_000_000,'Reverse Clear preserves purchased storage');
    $entities['subscriptions'][$quotaSub]['updated_at'] = gmdate('Y-m-d\TH:i:s\Z',$clock + 26);
    expectSandbox($event('subscription.updated',['id'=>$quotaSub]),'applied','Renewal reconciles after Reverse Clear');
    expectSandbox(customerMediaQuotaBytes(8),31_000_000_000,'Reverse Clear preserves renewed storage');
    expectSandbox($addOnPatches,1,'Rejected purchase issues no extra provider write');

    query("UPDATE commerce_products SET sub_kind='storage' WHERE code='policy_storage'");
    $month = ['interval'=>'month','frequency'=>1];
    $year = ['interval'=>'year','frequency'=>1];
    $forgedStorage = ['sub_kind'=>'storage','usd_price'=>'4.59','storage_gb'=>'6',
        'charge_type'=>'one-time','billing_interval'=>'day','billing_frequency'=>'3'];
    [,,$unassignedPricing] = adminAddonEditorPricing($forgedStorage,null,null);
    expectSandbox($unassignedPricing['billing_cycle'],$month,'Charge type and cadence submitted by the browser cannot override Storage');
    expectSandbox(adminAddonCadenceModel('','storage',null)['state'],'default','New unassigned Storage displays the monthly default');
    expectSandbox(adminAddonCadenceModel('policy_storage','storage',$year)['cycle'],$year,'Unassigned Storage retains saved cadence');
    $legacyPricing = ['billing_cycle'=>null,'unit_price_overrides'=>[]];
    expectSandbox(adminAddonEditorPricing(['usd_price'=>'4.59','charge_type'=>'recurring'],[], $legacyPricing)[2]['billing_cycle'],null,
        'Legacy unclassified one-time terms survive a forged charge type');
    $legacyPricing['billing_cycle'] = $year;
    expectSandbox(adminAddonEditorPricing($forgedStorage,['sub_kind'=>'storage'], $legacyPricing)[2]['billing_cycle'],$year,
        'Unassigned existing Storage retains annual terms when edited');
    expectSandbox(adminAddonCadenceModel('','license',$year)['cycle'],null,'License omits cadence');
    $inheritedCatalog = sandboxCatalog(refresh:true);
    $inheritedCatalog['addon_policy'] = $inheritedCatalog['addon_overrides'] = [];
    expectSandbox(commerceAssignedAddonCadence($inheritedCatalog, commerceAddonAssignedPlanCodes($inheritedCatalog,'extra_storage'))['cycle'],
        $month,'Offer-based eligibility supplies inherited published cadence');

    [$currentCadenceModel] = adminAddonPlanModel('policy_storage',true);
    $currentCadenceModel = adminSaveAddonPlans($actor,'policy_storage',true,$currentCadenceModel['revision'],['plus']);
    expectSandbox($currentCadenceModel['cadence']['cycle'],$month,'One reverse assignment supplies the plan cadence');
    $proData = adminPlanAddonState('pro',true);
    $desiredPro = [...$proData['assigned'],'policy_storage'];
    $proData = adminSavePlanAddons($actor,'pro',$proData['version'],$desiredPro,true);
    $matching = adminAddonPlanModel('policy_storage',true)[0];
    expectSandbox($matching['cadence']['cycle'],$month,'Matching plan-side and reverse assignments supply one cadence');
    expectSandbox(isset(sandboxStorageOffers('pro')[$nextAddon]),true,'Published matching Storage is purchasable');

    query("UPDATE commerce_offers SET billing_interval='year' WHERE id=?",[$nextPro]);
    $conflict = adminAddonPlanModel('policy_storage',true)[0];
    expectSandbox($conflict['cadence']['state'],'conflict','A published cadence change surfaces an existing assignment conflict');
    expectSandbox(isset(sandboxStorageOffers('plus')[$nextAddon]),false,'An existing cadence conflict blocks even the otherwise matching plan');
    $policyVersion = (int) query("SELECT MAX(id) FROM commerce_product_versions WHERE product_code='policy_storage'")->fetchColumn();
    expectSandboxError(static fn() => adminSaveCatalogProduct($actor,'policy_storage','addon',$policyVersion,'Cadence test storage',6,
        $unassignedPricing,$settings,$noProvider,copy:$emptyCopy,automatic:true),422);
    $proData = adminSavePlanAddons($actor,'pro',$proData['version'],array_diff($desiredPro,['policy_storage']),true);
    expectSandboxError(static fn() => adminSavePlanAddons($actor,'pro',$proData['version'],$desiredPro,true),422);
    $plusOnly = adminAddonPlanModel('policy_storage',true)[0];
    expectSandboxError(static fn() => adminSaveAddonPlans($actor,'policy_storage',true,$plusOnly['revision'],['plus','pro']),422);
    expectSandbox(adminAddonPlanModel('policy_storage',true)[0],$plusOnly,'Both editors reject new incompatible assignments without writes');

    adminSaveProductDraft($actor,'cadence_draft_plan','subscription',0,'Unpublished cadence fixture',0,$regionalPlanPrice);
    $unavailable = adminAddonPlanModel('policy_storage',true)[0];
    expectSandboxError(static fn() => adminSaveAddonPlans($actor,'policy_storage',true,$unavailable['revision'],['cadence_draft_plan']),422);
    expectSandboxError(static fn() => adminSavePlanAddons($actor,'cadence_draft_plan',0,['policy_storage'],true),422);
    $yearly = adminSaveAddonPlans($actor,'policy_storage',true,$unavailable['revision'],['pro']);
    expectSandbox($yearly['cadence']['cycle'],$year,'Replacing a monthly plan with a yearly plan derives yearly cadence');
    expectSandbox(isset(sandboxStorageOffers('pro',$proParent)[$nextAddon]),false,'A historical monthly parent cannot buy Storage with newly incompatible cadence');
    expectSandboxError(static fn() => adminSaveCatalogProduct($actor,'policy_storage','addon',$policyVersion,'Cadence test storage',6,
        $unassignedPricing,$settings,$noProvider,copy:$emptyCopy,automatic:true),422);
    adminSaveCatalogProduct($actor,'policy_storage','addon',$policyVersion,'Cadence test storage',6,
        $unassignedPricing,$settings,$noProvider,publish:false,copy:$emptyCopy);
    $newStoragePricing = json_decode(query("SELECT pricing FROM commerce_product_versions WHERE product_code='policy_storage' ORDER BY id DESC LIMIT 1")
        ->fetchColumn(),true,flags:JSON_THROW_ON_ERROR);
    expectSandbox($newStoragePricing['billing_cycle'],$year,'Draft save derives cadence under the catalog lock');
    expectSandbox(query('SELECT billing_interval FROM commerce_offers WHERE id=?',[$nextAddon])->fetchColumn(),'month',
        'Cadence derivation leaves the historical price intact');
    expectSandbox(customerMediaQuotaBytes(8),31_000_000_000,'Cadence conflicts and changes leave purchased quota intact');

    query("UPDATE commerce_products SET status='active' WHERE code=?",[$fixtureCode]);
    query('INSERT INTO commerce_addon_eligibility (addon_offer_id,parent_offer_id,attachment_scope,min_quantity,max_quantity)
        VALUES (?,?,\'subscription\',1,2)',[$fixtureOffer,$nextPro]);
    query('INSERT INTO commerce_plan_addon_rules (plan_code,addon_code,min_quantity,max_quantity) VALUES (\'pro\',?,1,2)',[$fixtureCode]);
    $oldLicenseOffer = query('SELECT state,amount_minor FROM commerce_offers WHERE id=?',[$fixtureOffer])->fetch();
    $oldLicenseMapping = query('SELECT provider_price FROM commerce_offer_mappings WHERE offer_id=?',[$fixtureOffer])->fetchColumn();
    $admin->exec(file_get_contents($root . '/database/migrations/080_retire_license_addons.sql'));
    expectSandbox(query('SELECT status,sub_kind FROM commerce_products WHERE code=?',[$fixtureCode])->fetch(),
        ['status'=>'retired','sub_kind'=>'license'],'Migration recognizes and retires a legacy License with purchase history');
    expectSandbox(query('SELECT COUNT(*) FROM commerce_plan_addon_rules WHERE addon_code=?',[$fixtureCode])->fetchColumn(),0,
        'License retirement clears explicit assignments');
    expectSandbox(query('SELECT COUNT(*) FROM commerce_addon_eligibility WHERE addon_offer_id=?',[$fixtureOffer])->fetchColumn(),0,
        'License retirement clears inherited eligibility');
    expectSandbox(query('SELECT max_quantity FROM commerce_subscription_addon_history WHERE addon_offer_id=? AND parent_offer_id=?',
        [$fixtureOffer,$nextPro])->fetchColumn(),2,'License retirement retains historical eligibility bounds');
    expectSandbox(query('SELECT state,amount_minor FROM commerce_offers WHERE id=?',[$fixtureOffer])->fetch(),$oldLicenseOffer,
        'License offer stays available to historical readback');
    expectSandbox(query('SELECT provider_price FROM commerce_offer_mappings WHERE offer_id=?',[$fixtureOffer])->fetchColumn(),
        $oldLicenseMapping,'Legacy License price mapping is preserved');
    expectSandbox(adminAddonPlanModel($fixtureCode,true),null,'Retired License cannot be assigned through the reverse editor');
    $proAfterRetirement = adminPlanAddonState('pro',true);
    expectSandbox(in_array($fixtureCode,array_column($proAfterRetirement['addons'],'key'),true),false,
        'Retired License is excluded from the plan editor');
    expectSandboxError(static fn() => adminSaveProductStatus($actor,$fixtureCode,$fixtureVersion,'retired','active'),409);
    expectSandboxError(static fn() => adminSaveCatalogProduct($actor,$fixtureCode,'addon',$fixtureVersion,'Edit historical License',null,
        $oneTime,$settings,$noProvider),409);
    expectSandbox(sandboxPublishedFixtureOffers(visibleOnly:true),[],'Retired License cannot reappear in the visible example offers');

    $preservedTables = ['commerce_offers', 'commerce_offer_mappings', 'commerce_subscription_addon_history', 'paddle_sandbox_events'];
    $purchaseSnapshot = static fn(): array => array_map(static fn(string $table): array => query("SELECT * FROM $table")->fetchAll(), $preservedTables);
    $beforePurchases = $purchaseSnapshot();
    $beforeQuota = customerMediaQuotaBytes(8);
    $beforeProducts = (int) query('SELECT COUNT(*) FROM commerce_products')->fetchColumn();
    $migrations = array_merge(glob($root . '/database/migrations/*.sql'), glob($root . '/database/migrations/*.php'));
    sort($migrations, SORT_STRING);
    $discovered = array_combine(array_map('basename', $migrations), $migrations);
    expectSandbox(isset($discovered['081_catalog_product_ids.sql']), true, 'Routine discovery includes migration 081');
    expectSandbox(isset($discovered['082_catalog_product_references.php']), false, 'Routine discovery excludes the archived 082 rehearsal');
    $admin->exec(file_get_contents($discovered['081_catalog_product_ids.sql']));
    expectSandbox($admin->query("SHOW COLUMNS FROM commerce_variants LIKE 'product_id'")->fetchColumn(), false,
        'Migration 081 adds product IDs without changing offer relationships');
    $uniqueProductIds = (int) query('SELECT COUNT(DISTINCT id) FROM commerce_products')->fetchColumn();
    expectSandbox($uniqueProductIds, $beforeProducts, 'Each existing product receives exactly one unique numeric ID');
    expectSandbox($purchaseSnapshot(), $beforePurchases, 'Numeric identity migration preserves provider mappings and recorded entitlement events');
    expectSandbox(customerMediaQuotaBytes(8), $beforeQuota, 'Numeric identity migration retains paid account quota');

    // The historical License test tables exist on development even though their UI is retired.
    $admin->exec('CREATE TABLE commerce_sandbox_license_test_accounts (user_id BIGINT UNSIGNED PRIMARY KEY,
        FOREIGN KEY (user_id) REFERENCES users(id)) ENGINE=InnoDB');
    $admin->exec('CREATE TABLE commerce_sandbox_license_orders (user_id BIGINT UNSIGNED PRIMARY KEY,
        FOREIGN KEY (user_id) REFERENCES commerce_sandbox_license_test_accounts(user_id)) ENGINE=InnoDB');
    $admin->exec('INSERT INTO commerce_sandbox_license_test_accounts VALUES (8)');
    $admin->exec('INSERT INTO commerce_sandbox_license_orders VALUES (8)');
    $admin->exec('CREATE TABLE quotes (id BIGINT UNSIGNED PRIMARY KEY, exact_text VARCHAR(100)) ENGINE=InnoDB');
    $admin->exec("INSERT INTO quotes VALUES (1,'Disposable protection marker')");
    $protected = ['quotes', 'users', 'commerce_feature_categories', 'commerce_feature_references'];
    $protectedSnapshot = static fn(): array => array_map(static fn(string $table): array => query("SELECT * FROM $table")->fetchAll(), $protected);
    $beforeReset = $protectedSnapshot();
    $resetTables = require $root . '/database/maintenance/development-catalog-reset-tables.php';
    expectSandbox(query('SELECT DATABASE()')->fetchColumn(), $schema, 'Reset runs only in the disposable fixture');
    expectSandbox((int) query('SELECT @@foreign_key_checks')->fetchColumn(), 1, 'Reset keeps foreign keys enabled');
    transaction(static function () use ($resetTables): void {
        foreach ($resetTables as $table) {
            query("DELETE FROM $table");
        }
    });
    foreach ($resetTables as $table) {
        expectSandbox((int) query("SELECT COUNT(*) FROM $table")->fetchColumn(), 0, "Empty reset table $table");
    }
    expectSandbox($protectedSnapshot(), $beforeReset, 'Reset preserves quotes, users and the reusable Feature Library');
    expectSandbox(adminProductIdSchemaAvailable(), true, 'Reset retains 081 product identity');
    expectSandbox(currentProducts(refresh:true), [], 'Current catalog is empty after the reset');
    sandboxCatalog(refresh:true);
    expectSandbox(sandboxPlanOffers(), [], 'No checkout choices remain after the reset');
    expectSandbox(customerPlan(8), 'free', 'A cleared Sandbox subscription no longer grants a paid tier');
    expectSandboxError(static fn() => paddleSandboxCheckout(8,'pro',$noProvider), 422);
    $oldCheckout = $entities['transactions']['txn_' . str_repeat('2',26)];
    foreach (['transaction.completed'=>$oldCheckout, 'subscription.updated'=>['id'=>$quotaSub]] as $type=>$data) {
        $body = jsonValue(['event_id'=>'evt_' . bin2hex(random_bytes(13)), 'event_type'=>$type, 'data'=>$data]);
        $now = time();
        $signature = 'ts=' . $now . ';h1=' . hash_hmac('sha256', "$now:$body", $settings['webhook_secret']);
        expectSandbox(paddleSandboxReceive($body,$signature,$settings,$noProvider),'ignored','Old signed events cannot rebuild a reset account');
    }
    expectSandbox((int) query('SELECT COUNT(*) FROM paddle_sandbox_accounts')->fetchColumn(), 0, 'No checkout account is recreated');
    expectSandbox((int) query('SELECT COUNT(*) FROM paddle_sandbox_events')->fetchColumn(), 0, 'No event row is recreated');
    $report = [
        'plus' => 'Free before payment, Plus after signed payment and provider readback',
        'pro' => 'Free before payment, Pro after signed payment and provider readback',
        'pro_api_gate' => ['before' => 403, 'active' => 200, 'downgraded' => 403, 'canceled' => 403],
        'denials' => ['staff', 'inactive', 'unsupported plan', 'parallel tier', 'missing signature',
            'wrong signature', 'stale signature', 'unpaid activation', 'mismatched quantity'],
        'replay' => 'Duplicate delivery wrote no records and stale subscription state did not restore Pro',
        'non_test_entitlement_unchanged' => true,
        'billing_empty_state_rendered' => true,
        'cross_account_customer_binding_denied' => true,
        'returning_checkout_preserves_billing_customer' => true,
        'subscription_preview_confirmation_and_storage_quota' => true,
        'ordinary_customer_outside_legacy_list_activated' => true,
        'unpaid_checkout_switch_and_payment_race' => true,
        'catalog_permission_and_timeout_reconciliation' => true,
        'catalog_old_plan_scope_and_stale_save' => true,
        'sandbox_display_plan_isolated_from_checkout' => true,
        'sandbox_fixture_visibility_independent_of_purchase' => true,
        'plan_feature_seed_assignment_retirement_and_stale_writes' => true,
        'plan_quota_checkout_snapshot_and_lifecycle_history' => true,
        'explicit_addon_eligibility_stale_and_cadence_rules' => true,
        'addon_purchases_in_flight_and_offer_versions_preserved' => true,
        'published_country_prices_and_localized_quote_currency' => true,
        'catalog_upgrade_choices_and_confirmation_revalidation' => true,
        'retired_addon_reconciliation_purchase_guard_and_reactivation' => true,
        'addon_subtype_backfill_validation_and_versioned_save' => true,
        'admin_addon_reverse_plan_assignments' => true,
        'reverse_plan_assignment_mutations_are_atomic_and_preserve_history' => true,
        'storage_billing_cadence_inherits_published_plan_terms_and_guards_checkout' => true,
        'license_addons_retired_with_history_retained' => true,
        'normal_migration_discovery_excludes_archived_082' => true,
        'unique_catalog_product_ids' => $uniqueProductIds,
        'development_catalog_reset_disposable' => ['tables' => count($resetTables), 'foreign_keys_enabled' => true,
            'protected_rows_match' => true, 'old_signed_events_ignored_without_provider_read' => true],
    ];
} finally {
    if ($created) {
        $admin->exec("DROP DATABASE `$schema`");
    }
    foreach (["$stage/sandbox.json", "$site/config/local.php", ...array_map(static fn($f) => "$site/app/$f.php", $paths)] as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }
    foreach (["$site/config", "$site/app", $site, $stage] as $directory) {
        if (is_dir($directory)) {
            rmdir($directory);
        }
    }
}
echo json_encode($report + ['isolated_fixtures_removed' => true], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), PHP_EOL;
