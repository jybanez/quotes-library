<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__) . '/app/common.php';
require dirname(__DIR__) . '/app/catalog-signing.php';

try {
    $mode = $argv[1] ?? '';
    if ($mode === 'public') {
        fwrite(STDOUT, catalogSigner()['public_pem']);
        exit;
    }
    if ($mode !== 'init') {
        throw new RuntimeException('Usage: php bin/catalog-key.php init|public');
    }
    $path = catalogKeyLocation();
    if (!is_dir(dirname($path)) || file_exists($path)) {
        throw new RuntimeException('The protected key directory must exist and the key file must be absent.');
    }
    $options = ['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 3072];
    $config = getenv('OPENSSL_CONF');
    if ($config) {
        $options['config'] = $config;
    }
    $key = openssl_pkey_new($options);
    if (!$key || !openssl_pkey_export($key, $pem, null, $options)) {
        throw new RuntimeException('OpenSSL could not generate a catalog signing key.');
    }
    umask(0077);
    $file = fopen($path, 'xb');
    if (!$file) {
        throw new RuntimeException('Catalog key file could not be created.');
    }
    try {
        if (fwrite($file, $pem) !== strlen($pem)) {
            throw new RuntimeException('Catalog key file was not written completely.');
        }
    } finally {
        fclose($file);
    }
    fwrite(STDOUT, 'Catalog signing key created. Public key ID ' . rsaKeyDetails($key)['key_id'] . PHP_EOL);
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
