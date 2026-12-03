<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

ini_set('zend.exception_ignore_args', '1');
$database = $argv[1] ?? '';
if ($argc !== 2 || preg_match('/\A[a-zA-Z][a-zA-Z0-9_]{0,63}\z/D', $database) !== 1) {
    fwrite(STDERR, "Usage: php bin/migrate-catalog-product-ids.php <local-development-database>\n");
    exit(1);
}

$root = dirname(__DIR__);
$db = new PDO("mysql:host=127.0.0.1;dbname=$database;charset=utf8mb4", getenv('QUOTES_DB_ADMIN') ?: 'root',
    getenv('QUOTES_DB_ADMIN_PASSWORD') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$locks = [];
try {
    foreach (['wizaya_quotes_schema_migration', 'quotes_sandbox_catalog_save'] as $name) {
        $statement = $db->prepare('SELECT GET_LOCK(?, 10)');
        $statement->execute([$name]);
        if ((int) $statement->fetchColumn() !== 1) {
            throw new RuntimeException('Another schema or catalog operation is running.');
        }
        $locks[] = $name;
    }

    $migration = '081_catalog_product_ids.sql';
    $ledger = $db->prepare('SELECT 1 FROM schema_migrations WHERE name=?');
    $isApplied = static function (string $name) use ($ledger): bool {
        $ledger->execute([$name]);
        $found = (bool) $ledger->fetchColumn();
        $ledger->closeCursor();
        return $found;
    };
    if (!$isApplied('080_retire_license_addons.sql') || $isApplied('082_catalog_product_references.php')
        || $db->query("SHOW COLUMNS FROM commerce_product_versions LIKE 'product_id'")->fetchColumn() !== false
        || $db->query("SHOW COLUMNS FROM commerce_variants LIKE 'product_id'")->fetchColumn() !== false) {
        throw new RuntimeException('This rollout requires migration 080 and a schema that has yet to start 082.');
    }
    $alreadyApplied = $isApplied($migration);
    $before = (int) $db->query('SELECT COUNT(*) FROM commerce_products')->fetchColumn();
    $identity = $db->query("SHOW COLUMNS FROM commerce_products LIKE 'id'")->fetch(PDO::FETCH_ASSOC);
    if (!$identity && !$alreadyApplied) {
        $db->exec(file_get_contents($root . '/database/migrations/' . $migration));
        $identity = $db->query("SHOW COLUMNS FROM commerce_products LIKE 'id'")->fetch(PDO::FETCH_ASSOC);
    }
    if (!$identity || $identity['Type'] !== 'bigint unsigned' || $identity['Null'] !== 'NO'
        || $identity['Extra'] !== 'auto_increment' || !in_array($identity['Key'], ['UNI', 'PRI'], true)) {
        throw new RuntimeException('The expected auto-increment product identity is missing or incompatible.');
    }
    $counts = $db->query('SELECT COUNT(*), COUNT(DISTINCT id) FROM commerce_products')->fetch(PDO::FETCH_NUM);
    if (array_map('intval', $counts) !== [$before, $before]) {
        throw new RuntimeException('Catalog product count or ID uniqueness did not match the preflight.');
    }
    if (!$alreadyApplied) {
        $db->prepare('INSERT INTO schema_migrations (name) VALUES (?)')->execute([$migration]);
    }
    $result = $alreadyApplied ? 'Already recorded' : 'Recorded';
    fwrite(STDOUT, "$result $migration on $database. Product rows and unique IDs: $before. Migration 082 remains unapplied.\n");
} finally {
    $release = $db->prepare('SELECT RELEASE_LOCK(?)');
    foreach (array_reverse($locks) as $name) {
        $release->execute([$name]);
        $release->closeCursor();
    }
}
