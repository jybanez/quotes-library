<?php
declare(strict_types=1);

require_once __DIR__ . '/server-configuration.php';

function paddleLiveWebhookSecret(): ?string
{
    $encrypted = query('SELECT paddle_live FROM managed_server_configuration WHERE id = 1')->fetchColumn();
    if ($encrypted === false) {
        throw new RuntimeException('Server configuration is missing.');
    }
    $credentials = json_decode(openServerConfigurationCredential('paddle_live', $encrypted) ?? '{}',
        true, flags: JSON_THROW_ON_ERROR);
    $secret = $credentials['webhook_secret'] ?? null;
    return is_string($secret) && strlen($secret) >= 16 ? $secret : null;
}

function paddleLiveVerifySignature(string $raw, string $header, string $secret, int $now): void
{
    $timestamps = [];
    $signatures = [];
    foreach (explode(';', $header) as $part) {
        [$name, $value] = array_pad(explode('=', trim($part), 2), 2, '');
        if ($name === 'ts') {
            $timestamps[] = $value;
        } elseif ($name === 'h1') {
            $signatures[] = $value;
        }
    }
    if (count($timestamps) === 1 && preg_match('/\A[0-9]{10}\z/D', $timestamps[0])
        && abs($now - (int)$timestamps[0]) <= 5) {
        $digest = hash_hmac('sha256', $timestamps[0] . ':' . $raw, $secret);
        foreach ($signatures as $candidate) {
            if (hash_equals($digest, $candidate)) {
                return;
            }
        }
    }
    throw new InputError('Invalid Paddle signature.', 401);
}

function paddleLiveRecordReceipt(string $raw, string $signature, string $secret, int $now): void
{
    paddleLiveVerifySignature($raw, $signature, $secret, $now);
    $event = json_decode($raw, true);
    $id = $event['event_id'] ?? null;
    $kind = $event['event_type'] ?? null;
    $occurred = $event['occurred_at'] ?? null;
    if (!is_string($id) || !preg_match('/\Aevt_[a-z0-9]{26}\z/D', $id)
        || !is_string($kind) || !preg_match('/\A[a-z][a-z_]{0,38}\.[a-z][a-z_]{0,38}\z/D', $kind)
        || !is_array($event['data'] ?? null)
        || !is_string($occurred) || !preg_match('/\A[1-9]\d{3}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:\d{2})\z/D', $occurred)) {
        throw new InputError('Invalid Paddle event.');
    }
    try {
        $time = new DateTimeImmutable($occurred);
    } catch (DateMalformedStringException) {
        throw new InputError('Invalid Paddle event timestamp.');
    }
    if (DateTimeImmutable::getLastErrors() !== false) {
        throw new InputError('Invalid Paddle event timestamp.');
    }
    $time = $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
    try {
        query('INSERT INTO paddle_live_webhook_receipts (event_id, event_type, occurred_at, payload_sha256)
            VALUES (?, ?, ?, ?)', [$id, $kind, $time, hash('sha256', $raw)]);
    } catch (PDOException $error) {
        // The primary key is the only uniqueness constraint. A redelivery is already recorded.
        if ((int) ($error->errorInfo[1] ?? 0) !== 1062) {
            throw $error;
        }
    }
}
