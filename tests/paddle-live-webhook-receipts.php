<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
ini_set('zend.exception_ignore_args', '1');
require dirname(__DIR__) . '/app/common.php';
require dirname(__DIR__) . '/app/server-configuration.php';

$fixture = getenv('QUOTES_TEST_PADDLE_LIVE_RECEIPTS');
if (!$fixture || !is_file($fixture) || db()->query('SELECT DATABASE()')->fetchColumn() !== 'wizaya_quotes_qa_1603') {
    throw new RuntimeException('Use the isolated Paddle receipt fixture database and credential file.');
}
$keys = json_decode(file_get_contents($fixture), true, flags: JSON_THROW_ON_ERROR);
$livePath = '/billing/webhook/';
$sandboxPath = '/sandbox-billing/webhook/';

function receiptSignature(string $body, string $key, ?int $timestamp = null): string
{
    $timestamp ??= time();
    return 'ts=' . $timestamp . ';h1=' . hash_hmac('sha256', $timestamp . ':' . $body, $key);
}

function receiptHttp(string $path, string $label, int $expected, ?string $body = null, array $headers = []): void
{
    $curl = curl_init('http://127.0.0.1:8273' . $path);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_HTTPHEADER => $headers]);
    if ($body !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
    }
    $result = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    unset($curl);
    if ($status !== $expected || !is_array(json_decode((string) $result, true))) {
        throw new RuntimeException("$label returned unexpected HTTP $status.");
    }
    echo "$label $status\n";
}

function receiptSandboxSnapshot(): string
{
    return hash('sha256', jsonValue([
        query('SELECT * FROM paddle_sandbox_accounts ORDER BY user_id')->fetchAll(),
        query('SELECT * FROM paddle_sandbox_events ORDER BY event_id')->fetchAll(),
    ]));
}

$before = receiptSandboxSnapshot();
$base = ['event_id' => 'evt_' . bin2hex(random_bytes(13)), 'event_type' => 'transaction.completed',
    'occurred_at' => '2026-12-01T12:34:56.234567+02:00', 'data' => ['fixture' => true]];
$raw = jsonValue($base);
$encoded = 'Content-Type: application/json';
$signedHeader = static fn(string $message, string $key, ?int $at = null): string =>
    'Paddle-Signature: ' . receiptSignature($message, $key, $at);

query('UPDATE managed_server_configuration SET paddle_live=NULL WHERE id=1');
receiptHttp($livePath, 'Missing live secret', 503, $raw, [$encoded, $signedHeader($raw, $keys['live'])]);
receiptHttp($livePath, 'Live method gate', 405);
receiptHttp($livePath, 'Wrong Live origin', 404, $raw, ['X-Fixture-Origin: wrong']);
query('UPDATE managed_server_configuration SET paddle_live=? WHERE id=1',
    [protectServerConfiguration('paddle_live', jsonValue(['webhook_secret' => $keys['live']]))]);
receiptHttp($livePath, 'Missing signature', 401, $raw, [$encoded]);
receiptHttp($livePath, 'Sandbox signature denied on Live', 401, $raw, [$encoded, $signedHeader($raw, $keys['sandbox'])]);
receiptHttp($livePath, 'Expired signature', 401, $raw, [$encoded, $signedHeader($raw, $keys['live'], time() - 60)]);
receiptHttp($livePath, 'Future signature', 401, $raw, [$encoded, $signedHeader($raw, $keys['live'], time() + 60)]);
receiptHttp($livePath, 'Raw body tampering', 401, $raw . "\n", [$encoded, $signedHeader($raw, $keys['live'])]);
$notSigned = query('SELECT COUNT(*) FROM paddle_live_webhook_receipts WHERE event_id=?', [$base['event_id']])->fetchColumn();
if ((int) $notSigned !== 0) {
    throw new RuntimeException('A rejected delivery wrote a receipt.');
}
receiptHttp($livePath, 'Valid live signature', 200, $raw, [$encoded, $signedHeader($raw, $keys['live'])]);
receiptHttp($livePath, 'Duplicate event receipt', 200, $raw, [$encoded, $signedHeader($raw, $keys['live'])]);
$receipt = query('SELECT event_type, occurred_at, payload_sha256 FROM paddle_live_webhook_receipts WHERE event_id=?',
    [$base['event_id']])->fetchAll();
if ($receipt !== [['event_type' => 'transaction.completed', 'occurred_at' => '2026-12-01 10:34:56.234567',
    'payload_sha256' => hash('sha256', $raw)]]) {
    throw new RuntimeException('Receipt count or recorded metadata did not match.');
}
$invalidEnvelope = jsonValue(array_replace($base, ['occurred_at' => '2026-02-31T09:00:00Z']));
receiptHttp($livePath, 'Signed invalid occurrence date', 422, $invalidEnvelope, [$encoded, $signedHeader($invalidEnvelope, $keys['live'])]);
receiptHttp($sandboxPath, 'Sandbox method gate', 405);
receiptHttp($sandboxPath, 'Live signature denied on Sandbox', 401, $raw, [$encoded, $signedHeader($raw, $keys['live'])]);
// An unrelated Sandbox transaction without a Quotes binding is accepted and ignored without a provider call.
receiptHttp($sandboxPath, 'Valid unrelated Sandbox delivery', 200, $raw, [$encoded, $signedHeader($raw, $keys['sandbox'])]);
if ($before !== receiptSandboxSnapshot()) {
    throw new RuntimeException('The smoke changed Sandbox accounts or receipts.');
}
echo "One durable Live receipt; Sandbox account and event snapshots unchanged.\n";
