<?php
declare(strict_types=1);

ini_set('zend.exception_ignore_args', '1');
$dsn = getenv('QUOTES_TEST_DSN') ?: '';
if (PHP_SAPI !== 'cli' || !str_starts_with($dsn, 'mysql:') || stripos($dsn, 'dbname=') !== false) {
    throw new RuntimeException('Set QUOTES_TEST_DSN to a disposable MySQL server without a database name.');
}

function assertRecovery(mixed $actual, mixed $expected, string $label): void
{
    if ($actual !== $expected) {
        throw new RuntimeException("$label did not match.");
    }
}

function expectRecoveryError(callable $operation, int $status, string $fragment): void
{
    try {
        $operation();
    } catch (InputError $error) {
        assertRecovery($error->status, $status, 'Error status');
        assertRecovery(str_contains($error->getMessage(), $fragment), true, 'Error explanation');
        return;
    }
    throw new RuntimeException('Expected an error.');
}

$root = dirname(__DIR__);
$suffix = bin2hex(random_bytes(8));
$schema = 'quotes_recovery_test_' . $suffix;
$stage = sys_get_temp_dir() . '/quotes-recovery-' . $suffix;
$paths = ['app/common.php', 'app/paddle-sandbox.php', 'app/server-configuration.php', 'app/product-catalog.php', 'app/plan-features.php',
    'app/admin-catalog-sync.php', 'app/admin-product-pricing.php', 'app/commerce-prices.php'];
$user = getenv('QUOTES_TEST_DB_USER') ?: 'root';
$password = getenv('QUOTES_TEST_DB_PASSWORD') ?: '';
$admin = new PDO($dsn, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$created = false;
try {
    $admin->exec("CREATE DATABASE $schema");
    $created = true;
    $admin->exec("USE $schema");
    $admin->exec(explode(';', file_get_contents($root . '/database/migrations/056_sandbox_catalog_sync.sql'), 2)[0]);
    $admin->exec(file_get_contents($root . '/database/migrations/086_sandbox_catalog_diagnostics.sql'));
    mkdir($stage . '/app', 0700, true);
    mkdir($stage . '/config', 0700);
    foreach ($paths as $path) {
        copy($root . '/' . $path, $stage . '/' . $path);
    }
    $config = ['dsn' => $dsn . ';dbname=' . $schema, 'user' => $user, 'password' => $password];
    file_put_contents($stage . '/config/local.php', '<?php return ' . var_export($config, true) . ';');
    require $stage . '/app/common.php';
    require $stage . '/app/paddle-sandbox.php';
    require $stage . '/app/admin-catalog-sync.php';

    $product = 'pro_' . str_repeat('a', 26);
    $otherProduct = 'pro_' . str_repeat('b', 26);
    $price = 'pri_' . str_repeat('c', 26);
    $requestId = '00000000-0000-4000-8000-000000000001';
    $job = static fn(int $version): array => query('SELECT * FROM commerce_sandbox_sync WHERE version_id=?', [$version])->fetch();
    $newJob = static function (int $version) use ($job): array {
        query('INSERT INTO commerce_sandbox_sync (version_id,product_code,previous_version,content_hash,product_key,price_key)
            VALUES (?,?,?,?,?,?)', [$version,'extra_storage',0,str_repeat('d',64),bin2hex(random_bytes(16)),bin2hex(random_bytes(16))]);
        return $job($version);
    };
    $resolve = static fn(int $version,string $kind,callable $provider): string => adminWithCatalogLock(
        static fn() => adminCatalogResource($job($version),$kind,[],['name'=>'Extra Storage 5 GB'],[],$provider));
    $list = static fn(array $data, bool $more = false, ?string $next = null): array => [200, [
        'data'=>$data, 'meta'=>['pagination'=>['has_more'=>$more, 'next'=>$next], 'request_id'=>$requestId],
    ]];

    foreach (['product'=>$product, 'price'=>$price] as $kind=>$id) {
        $version = $kind === 'product' ? 1 : 2;
        $draft = $newJob($version);
        $marker = $draft[$kind . '_key'];
        $writes = 0;
        $loss = static function (string $path, array $settings, ?array $body) use (&$writes,$marker): array {
            $writes++;
            assertRecovery($body['custom_data']['quotes_catalog_sync'], $marker, 'Original marker on create');
            return [0, [], 28];
        };
        expectRecoveryError(static fn() => $resolve($version,$kind,$loss), 503, 'creation is unresolved');
        $row = $job($version);
        assertRecovery((bool) $row[$kind . '_attempted'], true, 'Attempt reserved before POST');
        assertRecovery(json_decode($row['provider_diagnostics'],true)[$kind . '_create']['transport_code'], 28, 'Recorded timeout');
        $absent = static fn() => $list([]);
        expectRecoveryError(static fn() => $resolve($version,$kind,$absent), 503, 'still pending');

        $matchingRow = ['id'=>$id,'custom_data'=>['quotes_catalog_sync'=>$marker]];
        $truncated = static fn() => [200,['data'=>[$matchingRow]]];
        expectRecoveryError(static fn() => $resolve($version,$kind,$truncated), 503, 'did not finish');
        $interrupted = static fn(string $path) => str_contains($path, 'after=')
            ? [502,[]] : $list([$matchingRow], true, 'https://sandbox-api.paddle.com/?after=' . $id);
        expectRecoveryError(static fn() => $resolve($version,$kind,$interrupted), 503, 'HTTP 502');

        $recover = static fn() => $list([$matchingRow]);
        assertRecovery($resolve($version,$kind,$recover),$id,'Tagged result reconciled');
        assertRecovery($job($version)['provider_' . $kind],null,'List candidate is not adopted before GET verification');
        assertRecovery($job($version)[$kind . '_key'],$marker,'Retry retained its original marker');
        assertRecovery($writes,1,'Absence and incomplete lookups never repeat POST');
    }

    $conflictJob = $newJob(3);
    query('UPDATE commerce_sandbox_sync SET product_attempted=TRUE WHERE version_id=3');
    $marked = static fn(string $id): array => ['id'=>$id,'custom_data'=>['quotes_catalog_sync'=>$conflictJob['product_key']]];
    $conflict = static fn(string $path) => str_contains($path, 'after=')
        ? $list([$marked($otherProduct)]) : $list([$marked($product)], true, 'https://sandbox-api.paddle.com/?after=' . $product);
    expectRecoveryError(static fn() => $resolve(3,'product',$conflict), 503, 'Multiple tagged');
    assertRecovery($job(3)['provider_product'],null,'Conflicting markers are not adopted');

    $definite = $newJob(4);
    $reject = static fn() => [403, ['error'=>['type'=>'request_error','code'=>'forbidden','detail'=>'secret fixture body'],
        'meta'=>['request_id'=>$requestId]]];
    expectRecoveryError(static fn() => $resolve(4,'product',$reject), 503, 'product.write');
    $diagnostic = json_decode($job(4)['provider_diagnostics'],true)['product_create'];
    ksort($diagnostic);
    assertRecovery($diagnostic,['error_code'=>'forbidden','http_status'=>403,'outcome'=>'rejected',
        'request_id'=>$requestId,'transport_code'=>null],'Only sanitized provider fields are saved');
    assertRecovery((bool) $job(4)['product_attempted'],false,'Only authoritative rejection permits retry');
    $success = static function(string $path,array $settings,?array $body) use ($definite,$product): array {
        assertRecovery($body['custom_data']['quotes_catalog_sync'],$definite['product_key'],'Safe retry uses the same marker');
        return [201,['data'=>['id'=>$product,'custom_data'=>$body['custom_data']]]];
    };
    assertRecovery($resolve(4,'product',$success),$product,'Normal create after rejection');

    $newJob(5);
    $unverified = static fn() => [403, ['error'=>['type'=>'request_error','code'=>'forbidden']]];
    expectRecoveryError(static fn() => $resolve(5,'price',$unverified), 503, 'creation is unresolved');
    assertRecovery((bool) $job(5)['price_attempted'],true,'A generic HTTP rejection is not authoritative');

    // An independent MySQL connection holds the save lock, as a concurrent request would.
    $other = connectDatabase($config);
    assertRecovery((int) $other->query("SELECT GET_LOCK('quotes_sandbox_catalog_save',0)")->fetchColumn(),1,'First writer holds lock');
    try {
        expectRecoveryError(static fn() => $resolve(4,'product',static fn() => throw new RuntimeException('Unexpected second writer')),
            409, 'Another catalog save is running');
    } finally {
        $other->query("SELECT RELEASE_LOCK('quotes_sandbox_catalog_save')");
    }
    echo "Sandbox catalog recovery checks passed.\n";
} finally {
    if ($created) {
        $admin->exec("DROP DATABASE $schema");
    }
    foreach (array_merge($paths, ['config/local.php']) as $path) {
        if (is_file($stage . '/' . $path)) {
            unlink($stage . '/' . $path);
        }
    }
    foreach (['/app', '/config', ''] as $path) {
        if (is_dir($stage . $path)) {
            rmdir($stage . $path);
        }
    }
}
