<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__) . '/app/catalog-signing.php';

function artifactBytes(string $path): string
{
    $bytes = is_readable($path) ? file_get_contents($path) : false;
    if ($bytes === false) {
        throw new RuntimeException('Could not read an input file.');
    }
    return $bytes;
}

try {
    $kind = $argv[1] ?? '';
    if (($kind === 'release' && $argc !== 5) || ($kind === 'revocations' && $argc !== 4)
        || !in_array($kind, ['release', 'revocations'], true)) {
        throw new RuntimeException('Usage: verify-catalog.php release <trusted-public.pem> <manifest.json> <pack.json>'
            . ' or verify-catalog.php revocations <trusted-public.pem> <feed.json>');
    }
    $type = $kind === 'release' ? 'quotes.release.manifest' : 'quotes.revocations';
    $metadata = verifyCatalogEnvelope(artifactBytes($argv[3]), artifactBytes($argv[2]), $type);
    if ($kind === 'release') {
        $pack = artifactBytes($argv[4]);
        if (!is_string($metadata['content_sha256'] ?? null)
            || !hash_equals($metadata['content_sha256'], hash('sha256', $pack))) {
            throw new RuntimeException('Pack SHA-256 does not match the signed manifest.');
        }
        $decoded = json_decode($pack, true, flags: JSON_THROW_ON_ERROR);
        foreach (['release_id', 'schema_version', 'catalog_version', 'scope', 'environment'] as $field) {
            if (!array_key_exists($field, $metadata) || ($decoded[$field] ?? null) !== $metadata[$field]) {
                throw new RuntimeException('Pack metadata does not match the signed manifest.');
            }
        }
        if (($decoded['type'] ?? null) !== 'quotes.release.pack' || !is_array($decoded['quotes'] ?? null)
            || count($decoded['quotes']) !== ($metadata['quote_count'] ?? null)) {
            throw new RuntimeException('Pack structure or quote count is invalid.');
        }
    }
    fwrite(STDOUT, json_encode($metadata, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL);
} catch (Throwable $error) {
    fwrite(STDERR, 'Verification failed. ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
