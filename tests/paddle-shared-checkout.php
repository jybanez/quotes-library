<?php
declare(strict_types=1);

ini_set('zend.exception_ignore_args', '1');
$dsn = getenv('QUOTES_TEST_DSN') ?: '';
if (PHP_SAPI !== 'cli' || !str_starts_with($dsn, 'mysql:') || str_contains($dsn, 'dbname=')) {
    throw new RuntimeException('Set QUOTES_TEST_DSN to a test server with disposable schema permissions.');
}

function checkPaddle(bool $result, string $label): void
{
    if (!$result) {
        throw new RuntimeException($label);
    }
}

$root = dirname(__DIR__);
$sourcePath = getenv('QUOTES_TEST_CATALOG_CONFIG') ?: '';
$source = $sourcePath === '' ? [] : require $sourcePath;
preg_match('/(?:^mysql:|;)dbname=([a-zA-Z0-9_]+)(?:;|$)/', $source['dsn'] ?? '', $sourceName);
$catalogSchema = $sourceName[1] ?? '';
checkPaddle($catalogSchema !== '', 'Set QUOTES_TEST_CATALOG_CONFIG to an existing current catalog config.');

$real = getenv('QUOTES_TEST_REAL_SANDBOX') === '1';
$liveFixture = !$real && getenv('QUOTES_TEST_LIVE_FIXTURE') === '1';
$dbUser = getenv('QUOTES_TEST_DB_USER') ?: 'root';
$dbPassword = getenv('QUOTES_TEST_DB_PASSWORD') ?: '';
$admin = new PDO($dsn, $dbUser, $dbPassword, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$suffix = bin2hex(random_bytes(8));
$schema = 'quotes_paddle_shared_' . $suffix;
$site = sys_get_temp_dir() . '/quotes-paddle-shared-' . $suffix;
$admin->exec("CREATE DATABASE `$schema` CHARACTER SET utf8mb4");
try {
    $admin->exec("USE `$schema`");
    $catalogTables = [
        'commerce_products', 'commerce_product_versions', 'commerce_variants', 'commerce_variant_fulfillment',
        'commerce_offers', 'commerce_offer_mappings', 'commerce_offer_presentation', 'commerce_product_copy',
        'commerce_sandbox_display_plans', 'commerce_sandbox_catalog_fixtures', 'commerce_plan_terms',
        'commerce_addon_eligibility', 'commerce_offer_country_prices', 'commerce_subscription_addon_history',
        'commerce_plan_addon_versions', 'commerce_plan_addon_rules', 'commerce_plan_feature_versions',
    ];
    foreach ([...$catalogTables, 'managed_server_configuration', 'paddle_sandbox_accounts', 'paddle_live_accounts',
        'paddle_live_customer_bindings'] as $table) {
        $admin->exec("CREATE TABLE `$table` LIKE `$catalogSchema`.`$table`");
        if (in_array($table, $catalogTables, true)) {
            $admin->exec("INSERT INTO `$table` SELECT * FROM `$catalogSchema`.`$table`");
        }
    }
    $admin->exec("CREATE TABLE users (id BIGINT UNSIGNED PRIMARY KEY, email VARCHAR(254), full_name VARCHAR(150),
        role VARCHAR(24), active BOOLEAN, access_version BIGINT UNSIGNED DEFAULT 1) ENGINE=InnoDB");
    $admin->exec(file_get_contents($root . '/database/migrations/105_discount_campaigns.sql'));
    $admin->exec(file_get_contents($root . '/database/migrations/106_discount_campaign_claims.sql'));
    $admin->exec(file_get_contents($root . '/database/migrations/107_discount_sync_reservations.sql'));
    $admin->exec(file_get_contents($root . '/database/migrations/106_complimentary_campaigns.sql'));
    $admin->exec(file_get_contents($root . '/database/migrations/108_complimentary_campaign_targeting.sql'));
    $admin->exec("CREATE TABLE customer_notifications (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, recipient_id BIGINT UNSIGNED NOT NULL,
        actor_id BIGINT UNSIGNED NOT NULL, source_id BIGINT UNSIGNED NOT NULL,
        kind ENUM('quote_reaction','reflection_reply','reflection_like','collection_like','collection_comment','collection_quote_added') NOT NULL,
        read_at DATETIME(6) NULL
    ) ENGINE=InnoDB");
    $admin->exec(file_get_contents($root . '/database/migrations/109_campaign_notifications.sql'));
    mkdir($site . '/config', 0700, true);
    mkdir($site . '/app', 0700);
    foreach (glob($root . '/app/*.php') as $path) {
        copy($path, $site . '/app/' . basename($path));
    }
    file_put_contents($site . '/config/settings.key', random_bytes(32));
    file_put_contents($site . '/config/local.php', '<?php return ' . var_export([
        'dsn' => $dsn . ';dbname=' . $schema, 'user' => $dbUser, 'password' => $dbPassword,
        'server_configuration_key_file' => $site . '/config/settings.key',
    ], true) . ';');

    require $site . '/app/common.php';
    require $site . '/app/paddle-checkout.php';
    require $site . '/app/admin-paddle-customer.php';

    $settings = ['enabled' => true, 'checkout_origin' => 'https://test.example.com',
        'api_key' => 'pdl_sdbx_apikey_fixture', 'client_token' => 'test_fixture', 'webhook_secret' => str_repeat('x', 32)];
    if ($real) {
        $credentialDb = connectDatabase($source);
        $encrypted = $credentialDb->query('SELECT paddle_sandbox FROM managed_server_configuration WHERE id = 1')->fetchColumn();
        $keyPath = $source['server_configuration_key_file'] ?? dirname($sourcePath, 4) . '/private/quotes/system-settings.key';
        $key = is_readable($keyPath) ? file_get_contents($keyPath, false, null, 0, 33) : false;
        checkPaddle(is_string($encrypted) && is_string($key) && strlen($key) === 32, 'Sandbox fixture credential is unavailable.');
        $bytes = openssl_decrypt(substr($encrypted, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA,
            substr($encrypted, 0, 12), substr($encrypted, 12, 16), 'paddle_sandbox');
        $settings = paddleSandboxParseConfiguration($bytes);
    }
    $_SERVER['HTTPS'] = 'on';
    $_SERVER['HTTP_HOST'] = parse_url($settings['checkout_origin'], PHP_URL_HOST);
    query('INSERT INTO managed_server_configuration (id, paddle_sandbox, billing_checkout) VALUES (1, ?, ?)', [
        protectServerConfiguration('paddle_sandbox', jsonValue($settings)),
        jsonValue(['gateway' => 'paddle', 'mode' => 'sandbox', 'enabled' => true]),
    ]);

    $email = "quotes-paddle-qa-$suffix@example.com";
    query("INSERT INTO users (id,email,full_name,role,active) VALUES
        (1,?, 'Sandbox QA Original','customer',TRUE), (2,?,'Duplicate owner','customer',TRUE),
        (3,'quotes-staff@example.com','QA Admin','administrator',TRUE),
        (4,'quotes-no-match@example.com',NULL,'customer',TRUE),
        (5,'quotes-existing@example.com',NULL,'customer',TRUE)", [$email, $email]);
    if (getenv('QUOTES_TEST_COMPLIMENTARY') === '1') {
        require __DIR__ . '/fixtures/complimentary-access.php';
    }
    if ($liveFixture) {
        $_SERVER['HTTP_HOST'] = 'quotes.wizaya.com';
        query('UPDATE managed_server_configuration SET paddle_live = ?, billing_checkout = ? WHERE id = 1', [
            protectServerConfiguration('paddle_live', jsonValue([
                'api_key'=>'pdl_live_apikey_fixture', 'client_token'=>'live_fixture', 'webhook_secret'=>str_repeat('x', 32),
            ])), jsonValue(['gateway'=>'paddle', 'mode'=>'live', 'enabled'=>true]),
        ]);
        $offers = paddleLivePlanOffers();
        $product = (string) array_key_first($offers);
        checkPaddle($product !== '', 'Expected a mapped Live offer for the simulation.');
        $offer = $offers[$product];
        $customer = 'ctm_' . str_repeat('l', 26);
        $txn = 'txn_' . str_repeat('l', 26);
        $calls = [];
        $liveProvider = static function ($mode, $path, $settings, $body, $timeout, $method) use (
            &$calls, $customer, $txn, $offer
        ): array {
            checkPaddle($mode === 'live' && str_starts_with($settings['api_key'], 'pdl_live_apikey_'),
                'Live mode must use its own provider and credential.');
            $calls[] = $method;
            if ($method === 'GET') {
                return [200, ['data'=>[], 'meta'=>['pagination'=>['has_more'=>false]]], 0];
            }
            if ($path === '/customers') {
                checkPaddle($body['name'] === 'Sandbox QA Original', 'Live creation must also send the Quotes name.');
                return [201, ['data'=>['id'=>$customer,'status'=>'active'] + $body], 0];
            }
            checkPaddle($path === '/transactions' && $body['customer_id'] === $customer,
                'The Live draft must use the verified customer.');
            return [201, ['data'=>[
                'id'=>$txn, 'origin'=>'api', 'status'=>'draft', 'subscription_id'=>null, 'payments'=>[],
                'items'=>[['quantity'=>1, 'price'=>[
                    'id'=>$offer['provider_price'], 'product_id'=>$offer['provider_product'],
                    'billing_cycle'=>['interval'=>'month', 'frequency'=>1],
                    'unit_price'=>['currency_code'=>'USD', 'amount'=>(string) $offer['amount_minor']],
                ]]],
            ] + $body], 0];
        };
        checkPaddle(paddleIssueCheckout(1, $product, 'live', request: $liveProvider) === ['transactionId'=>$txn]
            && $calls === ['GET','POST','POST']
            && adminPaddleCustomerLinks(1) === ['sandbox'=>null, 'live'=>$customer],
            'Live simulation must return an unpaid draft and write only the Live link.');
        if (getenv('QUOTES_TEST_DISCOUNT_SYNC') === '1') {
            $syncMode = 'live';
            $syncOfferId = (int) $offer['offer_id'];
            require $root . '/tests/fixtures/paddle-discount-sync.php';
        }
        echo "Paddle Live simulation: shared route, matching credential, customer link and draft passed\n";
        return;
    }

    $product = (string) array_key_first(sandboxPlanOffers());
    checkPaddle($product !== '', 'Expected a mapped Sandbox offer.');

    $record = null;
    $draft = null;
    $methods = [];
    $provider = static function ($env, $path, $settings, $body, $timeout, $method) use (&$record, &$methods): array {
        checkPaddle($env === 'sandbox', 'Provider request went outside Sandbox.');
        $methods[] = $method;
        if (str_starts_with($path, '/customers?email=')) {
            return [200, ['data' => $record ? [$record] : [], 'meta' => ['pagination' => ['has_more' => false]]], 0];
        }
        if ($method === 'POST') {
            $record = ['id' => 'ctm_' . str_repeat('a', 26), 'status' => 'active'] + $body;
            return [0, [], 28];
        }
        if ($method === 'PATCH') {
            $record = array_replace($record, $body);
        }
        return [200, ['data' => $record], 0];
    };
    $draftProvider = static function ($path, $settings, $body) use (&$record, &$draft): array {
        if ($body === null) {
            return [200, ['data' => $draft]];
        }
        checkPaddle($path === '/transactions' && $body['customer_id'] === $record['id'],
            'New draft must use the linked provider customer.');
        $draft = ['id' => 'txn_' . str_repeat('a', 26), 'origin' => 'api', 'status' => 'draft', 'subscription_id' => null,
            'payments' => [], 'details' => [], 'items' => [['quantity' => 1, 'price' => ['id' => $body['items'][0]['price_id']]]]] + $body;
        return [201, ['data' => $draft]];
    };
    $checkoutProvider = static fn($environment, $path, $settings, $body, $timeout, $method) => str_starts_with($path, '/transactions')
        ? $draftProvider($path, $settings, $body)
        : $provider($environment, $path, $settings, $body, $timeout, $method);
    try {
        paddleIssueCheckout(1, $product, 'live', request: $checkoutProvider);
        throw new RuntimeException('Stale Live page was accepted in Sandbox.');
    } catch (InputError $error) {
        checkPaddle($error->status === 409 && $methods === [], 'Stale mode must be rejected before provider calls.');
    }

    $result = paddleIssueCheckout(1, $product, 'sandbox', request: $real ? null : $checkoutProvider);
    $linked = adminPaddleCustomerLinks(1);
    checkPaddle(paddleSandboxId($linked['sandbox'], 'ctm') && $linked['live'] === null, 'Link must be Sandbox only.');
    checkPaddle(paddleSandboxId($result['transactionId'], 'txn'), 'Checkout must return a draft transaction ID.');
    if (!$real) {
        checkPaddle($methods === ['GET','POST','GET'], 'A timed-out create must reconcile by email without repeating POST.');
        checkPaddle($record['name'] === 'Sandbox QA Original', 'Creation must include the Quotes name.');
    }
    query("UPDATE users SET full_name = 'Sandbox QA Synced' WHERE id = 1");
    checkPaddle(adminLinkPaddleCustomer(['id'=>3,'role'=>'administrator','access_version'=>1], ['id'=>1,'role'=>'customer','active'=>true],
        'sandbox', '', $real ? null : $provider), 'Admin should recheck and sync the customer by saved link.');
    if ($real) {
        [$status, $payload] = paddleCommerceRequest('sandbox', '/customers/' . $linked['sandbox'], $settings, null, 8000, 'GET', 3000);
        checkPaddle($status === 200 && ($payload['data']['name'] ?? null) === 'Sandbox QA Synced', 'Sandbox name did not persist.');
        [$status, $payload] = paddleCommerceRequest('sandbox', '/transactions/' . $result['transactionId'], $settings, null, 8000, 'GET', 3000);
        $remote = $payload['data'] ?? [];
        checkPaddle($status === 200 && ($remote['customer_id'] ?? null) === $linked['sandbox']
            && in_array($remote['status'] ?? null, ['draft','ready'], true) && paddleCheckoutIsUnpaid($remote),
            'Expected an unpaid Sandbox draft bound to the linked customer.');
    } else {
        checkPaddle($record['name'] === 'Sandbox QA Synced', 'Sync must update the name.');
        checkPaddle(paddleIssueCheckout(1, $product, 'sandbox', request: $checkoutProvider) === $result,
            'A repeated checkout must reuse the same unpaid draft.');
        try {
            paddleResolveCustomer(2, 'sandbox', $settings, request: $provider);
            throw new RuntimeException('The customer link was assigned twice.');
        } catch (InputError $error) {
            checkPaddle($error->status === 409 && adminPaddleCustomerLinks(2)['sandbox'] === null, 'Duplicate ownership must be denied.');
        }
        $empty = static fn() => [200, ['data'=>[], 'meta'=>['pagination'=>['has_more'=>false]]], 0];
        checkPaddle(!adminLinkPaddleCustomer(['id'=>3,'role'=>'administrator','access_version'=>1],
            ['id'=>4,'role'=>'customer','active'=>true], 'sandbox', '', $empty), 'Admin lookup must report a missing match without creating.');
        $record = ['id'=>'ctm_' . str_repeat('b', 26), 'email'=>'quotes-existing@example.com',
            'status'=>'active', 'name'=>'Existing Paddle name'];
        $methods = [];
        checkPaddle(adminLinkPaddleCustomer(['id'=>3,'role'=>'administrator','access_version'=>1],
            ['id'=>5,'role'=>'customer','active'=>true], 'sandbox', '', $provider)
            && adminPaddleCustomerLinks(5)['sandbox'] === $record['id'] && $methods === ['GET'],
            'Admin email check must link an existing record and preserve its name when Quotes has no name.');
    }
    if (getenv('QUOTES_TEST_DISCOUNT_CAMPAIGN') === '1') {
        require $root . '/tests/fixtures/paddle-discount-campaign.php';
    }
    if (getenv('QUOTES_TEST_DISCOUNT_SYNC') === '1') {
        $syncMode = 'sandbox';
        $syncOfferId = (int) sandboxPlanOffer($product)['offer_id'];
        require $root . '/tests/fixtures/paddle-discount-sync.php';
    }
    echo $real ? "Paddle Sandbox API: linked named customer, synced rename, verified unpaid draft\n"
        : "Paddle Sandbox fixture: mode guard, timeout recovery, draft, name sync, lookup and unique ownership passed\n";
} finally {
    $admin->exec("DROP DATABASE `$schema`");
    if (is_dir($site)) {
        foreach (['app', 'config'] as $dir) {
            foreach (glob($site . '/' . $dir . '/*') as $file) {
                unlink($file);
            }
            rmdir($site . '/' . $dir);
        }
        rmdir($site);
    }
}
