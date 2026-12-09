<?php
declare(strict_types=1);

require_once __DIR__ . '/server-configuration.php';
require_once __DIR__ . '/paddle-live-fulfillment.php';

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

function paddleLiveRecordReceipt(string $raw, string $signature, string $secret, int $now): array
{
    paddleLiveVerifySignature($raw, $signature, $secret, $now);
    $event = json_decode($raw, true);
    $id = $event['event_id'] ?? null;
    $kind = $event['event_type'] ?? null;
    $occurred = $event['occurred_at'] ?? null;
    if (!is_string($id) || !preg_match('/\A(?:evt|ntfsimevt)_[a-z0-9]{26}\z/D', $id)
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
    return ['id' => $id, 'type' => $kind, 'occurred' => $time, 'data' => $event['data']];
}

function paddleLiveReceive(string $raw, string $signature, string $secret, int $now, ?callable $read = null): string
{
    $event = paddleLiveRecordReceipt($raw, $signature, $secret, $now);
    $kind = $event['type'];
    require_once __DIR__ . '/paddle-payment-link-records.php';
    if (str_starts_with($event['id'], 'evt_') && in_array($kind, PADDLE_PAYMENT_LINK_EVENTS, true)) {
        paddleRecordSubscriptionPaymentLink('live', $event['data']);
        return 'recorded';
    }
    if (!str_starts_with($event['id'], 'evt_')
        || ($kind !== 'transaction.completed' && !in_array($kind, PADDLE_SANDBOX_LIFECYCLE, true))) {
        return 'ignored';
    }
    $read ??= static function (string $collection, string $id): array {
        $key = customerLiveBillingApiKey();
        if ($key === null) {
            throw new RuntimeException('The Live Paddle read credential is not configured.');
        }
        return paddleLiveRead($collection, $id, ['api_key' => $key]);
    };
    return paddleLiveFulfill($event['id'], $kind, $event['occurred'], $event['data'], $read);
}
