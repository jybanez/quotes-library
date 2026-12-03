<?php
declare(strict_types=1);

require_once __DIR__ . '/server-configuration.php';

const CATALOG_SCHEMA_VERSION = 1;
const CATALOG_SIGNATURE_ALGORITHM = 'RS256';

function catalogKeyLocation(): string
{
    return databaseConfig()['catalog_signing_key'] ?? dirname(__DIR__, 3) . '/private/quotes/catalog-signing.pem';
}

function rsaKeyDetails(OpenSSLAsymmetricKey $key): array
{
    $details = openssl_pkey_get_details($key);
    if (!$details || $details['type'] !== OPENSSL_KEYTYPE_RSA || $details['bits'] < 3072) {
        throw new RuntimeException('A 3072-bit or stronger RSA catalog key is required.');
    }
    $pem = $details['key'];
    return ['key_id' => hash('sha256', $pem), 'public_pem' => $pem];
}

function catalogSigner(): array
{
    $file = catalogKeyLocation();
    $contents = managedServerCredential('catalog_signing');
    $contents ??= is_readable($file) ? file_get_contents($file) : false;
    $key = $contents === false ? false : openssl_pkey_get_private($contents);
    if ($key === false) {
        throw new RuntimeException('Catalog signing key is unavailable.');
    }
    return ['key' => $key] + rsaKeyDetails($key);
}

function signedCatalogEnvelope(array $payload, array $signer): string
{
    $payload['signature_key_id'] = $signer['key_id'];
    $bytes = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!openssl_sign($bytes, $signature, $signer['key'], OPENSSL_ALGO_SHA256)) {
        throw new RuntimeException('Catalog signing failed.');
    }
    return json_encode(['algorithm' => CATALOG_SIGNATURE_ALGORITHM, 'payload' => base64_encode($bytes),
        'signature' => base64_encode($signature)], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
}

function verifyCatalogEnvelope(string $envelope, string $trustedPem, string $purpose): array
{
    $data = json_decode($envelope, true, flags: JSON_THROW_ON_ERROR);
    $payload = is_string($data['payload'] ?? null) ? base64_decode($data['payload'], true) : false;
    $sig = is_string($data['signature'] ?? null) ? base64_decode($data['signature'], true) : false;
    $publicKey = openssl_pkey_get_public($trustedPem);
    if (($data['algorithm'] ?? '') !== CATALOG_SIGNATURE_ALGORITHM || $payload === false || $sig === false
        || $publicKey === false || openssl_verify($payload, $sig, $publicKey, OPENSSL_ALGO_SHA256) !== 1
        || base64_encode($payload) !== $data['payload'] || base64_encode($sig) !== $data['signature']) {
        throw new RuntimeException('Catalog signature verification failed.');
    }
    $decoded = json_decode($payload, true, flags: JSON_THROW_ON_ERROR);
    if (($decoded['type'] ?? null) !== $purpose || ($decoded['schema_version'] ?? null) !== CATALOG_SCHEMA_VERSION
        || ($decoded['signature_key_id'] ?? null) !== rsaKeyDetails($publicKey)['key_id']) {
        throw new RuntimeException('Catalog signature metadata does not match the trusted key or artifact type.');
    }
    return $decoded;
}
