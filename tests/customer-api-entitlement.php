<?php
declare(strict_types=1);

ini_set('zend.exception_ignore_args', '1');

// Run with PHP CLI and a MySQL DSN authorized to create a disposable database.
// QUOTES_TEST_DSN is required. QUOTES_TEST_DB_USER and QUOTES_TEST_DB_PASSWORD are optional.
if (PHP_SAPI !== 'cli' || !str_starts_with(getenv('QUOTES_TEST_DSN') ?: '', 'mysql:')) {
    throw new RuntimeException('Set QUOTES_TEST_DSN to an isolated MySQL test server DSN.');
}

$root = dirname(__DIR__);
require $root . '/app/common.php';
require $root . '/app/catalog-signing.php';

function expectSame(mixed $actual, mixed $expected, string $label): void
{
    if ($actual !== $expected) {
        throw new RuntimeException("$label did not match the expected result.");
    }
}

function request(string $url, ?string $key): array
{
    $curl = curl_init($url);
    $headers = [];
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_PROXY => '',
        CURLOPT_HTTPHEADER => $key === null ? [] : ['Authorization: Bearer ' . $key],
        CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$headers): int {
            if (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $headers[strtolower($name)] = trim($value);
            }
            return strlen($line);
        },
    ]);
    $body = curl_exec($curl);
    if ($body === false) {
        throw new RuntimeException('The local HTTP fixture did not respond.');
    }
    return [(int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $headers, $body];
}

$suffix = bin2hex(random_bytes(8));
$schema = 'quotes_api_entitlement_test_' . $suffix;
$stage = sys_get_temp_dir() . '/quotes-api-entitlement-' . $suffix;
$config = [
    'dsn' => getenv('QUOTES_TEST_DSN'),
    'user' => getenv('QUOTES_TEST_DB_USER') ?: 'root',
    'password' => getenv('QUOTES_TEST_DB_PASSWORD') ?: '',
    'catalog_signing_key' => $stage . '/signing.pem',
];
$db = connectDatabase($config);
$server = null;
$createdSchema = false;
$createdStage = false;
$directories = ['app', 'config', 'public', 'public/v1'];
$appFiles = ['common', 'review', 'publisher', 'catalog-signing', 'catalog', 'http', 'customer-area', 'paddle-sandbox',
    'api-keys', 'customer-api', 'server-configuration', 'product-catalog', 'customer-registration', 'billing-mail',
    'email-template'];
try {
    $db->exec("CREATE DATABASE `$schema` CHARACTER SET utf8mb4");
    $createdSchema = true;
    $db->exec("USE `$schema`");
    $config['dsn'] = preg_replace('/;?dbname=[^;]*/i', '', $config['dsn']) . ';dbname=' . $schema;
    $db->exec("CREATE TABLE users (id BIGINT UNSIGNED PRIMARY KEY, role VARCHAR(24), active BOOLEAN) ENGINE=InnoDB");
    $db->exec("CREATE TABLE quotes (id BIGINT UNSIGNED PRIMARY KEY) ENGINE=InnoDB");
    $db->exec("CREATE TABLE categories (id VARCHAR(24) PRIMARY KEY, label VARCHAR(100)) ENGINE=InnoDB");
    $db->exec('CREATE TABLE managed_server_configuration (id INT PRIMARY KEY, version INT, google_oauth BLOB,
        paddle_sandbox BLOB, catalog_signing BLOB, maintenance_enabled BOOLEAN, billing_sender_email VARCHAR(254),
        billing_sender_name VARCHAR(150), billing_smtp BLOB, billing_smtp_password BLOB)');
    $db->exec('INSERT INTO managed_server_configuration (id) VALUES (1)');
    foreach (explode(';', file_get_contents($root . '/database/migrations/005_catalog_releases.sql')) as $statement) {
        if (trim($statement) !== '') {
            $db->exec($statement);
        }
    }
    (require $root . '/database/migrations/006_customer_api.php')($db);
    $db->exec("INSERT INTO users VALUES (1,'customer',TRUE), (2,'customer',FALSE), (3,'publisher',TRUE)");
    $db->exec("INSERT INTO quotes VALUES (1)");
    $db->exec("INSERT INTO categories VALUES ('wisdom', 'Wisdom')");

    $keys = [];
    foreach ([
        'valid' => [1, null, null],
        'revoked' => [1, null, '2020-01-01 00:00:00'],
        'expired' => [1, gmdate('Y-m-d', time() - 86400), null],
        'expires-today' => [1, gmdate('Y-m-d'), null],
        'inactive' => [2, null, null],
        'non-customer' => [3, null, null],
    ] as $label => [$owner, $expiry, $revocation]) {
        $prefix = bin2hex(random_bytes(12));
        $keys[$label] = 'qk_' . $prefix . '_' . bin2hex(random_bytes(32));
        query('INSERT INTO api_keys (user_id, prefix, secret_hash, label, expires_on, revoked_at)
            VALUES (?, ?, UNHEX(?), ?, ?, ?)',
            [$owner, $prefix, hash('sha256', $keys[$label]), $label, $expiry, $revocation], $db);
    }
    $keyState = static fn(): array => query('SELECT * FROM api_keys ORDER BY id', [], $db)->fetchAll();
    $originalKeyState = $keyState();
    $keys['bad-digest'] = substr($keys['valid'], 0, 28) . str_repeat('0', 64);
    $keys['missing'] = null;

    if (!mkdir($stage)) {
        throw new RuntimeException('Could not create the test directory.');
    }
    $createdStage = true;
    foreach ($directories as $directory) {
        mkdir("$stage/$directory");
    }
    foreach ($appFiles as $file) {
        copy("$root/app/$file.php", "$stage/app/$file.php");
    }
    copy("$root/public/v1/index.php", "$stage/public/v1/index.php");
    $setPlan = static function (?string $plan) use ($stage, $config): void {
        $config['customer_area']['account_plans'] = [2 => 'pro', 3 => 'pro'];
        if ($plan !== null) {
            $config['customer_area']['account_plans'][1] = $plan;
        }
        file_put_contents("$stage/config/local.php", '<?php return ' . var_export($config, true) . ';');
    };
    $setPlan('pro');

    $key = openssl_pkey_new(['private_key_bits' => 3072, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    if ($key === false || !openssl_pkey_export($key, $pem)) {
        throw new RuntimeException('Could not create a disposable catalog signing key.');
    }
    file_put_contents($config['catalog_signing_key'], $pem);
    $signer = ['key' => $key] + rsaKeyDetails($key);
    $release = str_repeat('a', 32);
    $pack = jsonValue(['quotes' => [['quote_id' => '1', 'text' => 'Fixture quote.']]]);
    $manifest = signedCatalogEnvelope([
        'type' => 'quotes.release.manifest', 'schema_version' => 1, 'release_id' => $release,
        'category_counts' => ['wisdom' => 1], 'content_sha256' => hash('sha256', $pack),
    ], $signer);
    query("INSERT INTO catalog_releases VALUES
        (?, 1, 3, ?, 'PH', 'en', 'diary_offline_pack', 'production', UTC_TIMESTAMP(6), 1, 0, ?, ?, ?, ?)",
        [$release, str_repeat('b', 32), hash('sha256', $pack), $signer['key_id'], $pack, $manifest], $db);
    query('INSERT INTO catalog_release_quotes VALUES (?, 1, ?)',
        [$release, jsonValue(['quote_id' => '1', 'text' => 'Fixture quote.', 'revision' => 1])], $db);

    $socket = stream_socket_server('tcp://127.0.0.1:0');
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    // The fixture sets the HTTPS server flag that the deployed transport normally provides.
    file_put_contents("$stage/router.php", <<<'PHP'
        <?php
        if (!(opcache_get_status(false)['opcache_enabled'] ?? false)) {
            http_response_code(500);
            exit('OPcache is required for this regression test.');
        }
        $_SERVER['HTTPS'] = 'on';
        require __DIR__ . '/public/v1/index.php';
        PHP);
    $log = ['file', "$stage/server.log", 'a'];
    $server = proc_open([PHP_BINARY, '-d', 'opcache.enable=1', '-d', 'opcache.enable_cli=1',
        '-d', 'opcache.validate_timestamps=1', '-d', 'opcache.revalidate_freq=60',
        '-d', 'opcache.file_update_protection=0', '-S', $address, "$stage/router.php"],
        [0 => ['pipe', 'r'], 1 => $log, 2 => $log], $pipes, $stage);
    if (!is_resource($server)) {
        throw new RuntimeException('Could not start the local HTTP fixture.');
    }
    fclose($pipes[0]);
    $ready = false;
    for ($attempt = 0; $attempt < 50; $attempt++) {
        $connection = @stream_socket_client('tcp://' . $address, $errno, $error, 0.1);
        if ($connection !== false) {
            fclose($connection);
            $ready = true;
            break;
        }
        usleep(100_000);
    }
    expectSame($ready, true, 'Local HTTP fixture startup');

    $routes = ['/categories', '/quotes/1', '/releases/latest', "/releases/$release/pack", '/revocations'];
    $scope = '?country=PH&language=en&use=diary_offline_pack';
    $results = [];
    $exercise = static function (string $label, ?string $key, int $expected) use (
        $address, $scope, $routes, $pack, $manifest, $signer, &$results
    ): void {
        foreach ($routes as $path) {
            [$status, $headers, $body] = request("http://$address/v1/index.php$path$scope", $key);
            expectSame($status, $expected, "$label $path status");
            if ($status === 200) {
                expectSame($headers['x-ratelimit-limit'] ?? null, '60', "$label $path quota");
                if ($path === '/releases/latest') {
                    expectSame($body, $manifest, "$label manifest bytes");
                } elseif (str_ends_with($path, '/pack')) {
                    expectSame($body, $pack, "$label pack bytes");
                } elseif ($path === '/revocations') {
                    expectSame(verifyCatalogEnvelope($body, $signer['public_pem'], 'quotes.revocations')['events'],
                        [], "$label signed revocations");
                } else {
                    $field = $path === '/categories' ? 'categories' : 'quote';
                    expectSame(isset(json_decode($body, true, flags: JSON_THROW_ON_ERROR)[$field]), true, "$label $path payload");
                }
            } else {
                expectSame(isset($headers['x-ratelimit-limit']), false, "$label $path quota");
                expectSame($headers['www-authenticate'] ?? null,
                    $status === 401 ? 'Bearer realm="quotes-v1"' : null, "$label $path challenge");
                expectSame(json_decode($body, true, flags: JSON_THROW_ON_ERROR)['error'] ?? null,
                    $status === 401 ? 'A valid customer API key is required.' : 'API Keys requires the Pro plan.',
                    "$label $path error");
            }
            $results[$label][$path] = $status;
        }
    };
    $quota = static fn(): array => query('SELECT * FROM api_key_windows ORDER BY key_id', [], $db)->fetchAll();
    $exercise('pro', $keys['valid'], 200);
    $exercise('expires-today', $keys['expires-today'], 200);
    $quotaBefore = $quota();
    $setPlan('plus');
    $exercise('pro-to-plus', $keys['valid'], 403);
    expectSame($quota(), $quotaBefore, 'Plus denial leaves quota unchanged');
    $setPlan('pro');
    $exercise('plus-to-pro', $keys['valid'], 200);
    $quotaBefore = $quota();
    $setPlan('free');
    $exercise('pro-to-free', $keys['valid'], 403);
    $setPlan(null);
    $exercise('default-free', $keys['valid'], 403);
    expectSame($quota(), $quotaBefore, 'Free denial leaves quota unchanged');
    foreach (['missing', 'bad-digest', 'revoked', 'expired', 'inactive', 'non-customer'] as $label) {
        $exercise($label, $keys[$label], 401);
    }
    expectSame($quota(), $quotaBefore, 'Credential failures leave quota unchanged');
    $setPlan('pro');
    $exercise('free-to-pro', $keys['valid'], 200);

    expectSame($keyState(), $originalKeyState, 'Stored key lifecycle');
    $report = ['routes' => $routes, 'results' => $results, 'denied_quota_unchanged' => true,
        'stored_keys_unchanged' => true];
} finally {
    if (is_resource($server)) {
        proc_terminate($server);
        proc_close($server);
    }
    if ($createdSchema) {
        $db->exec("DROP DATABASE `$schema`");
    }
    if ($createdStage) {
        $files = ['public/v1/index.php', 'config/local.php', 'signing.pem', 'router.php', 'server.log',
            ...array_map(static fn(string $name): string => "app/$name.php", $appFiles)];
        foreach ($files as $file) {
            if (is_file("$stage/$file")) {
                unlink("$stage/$file");
            }
        }
        foreach (array_reverse($directories) as $directory) {
            if (is_dir("$stage/$directory")) {
                rmdir("$stage/$directory");
            }
        }
        rmdir($stage);
    }
}
echo json_encode($report + ['isolated_fixtures_removed' => true], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), PHP_EOL;
