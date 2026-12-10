<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

ini_set('zend.exception_ignore_args', '1');

require dirname(__DIR__) . '/app/common.php';
require dirname(__DIR__) . '/app/admin-discounts.php';

[$environment, $reference, $id] = array_pad(array_slice($argv, 1, 3), 3, '');
$apply = ($argv[4] ?? null) === '--apply';
if (!in_array($argc, [4, 5], true) || ($argc === 5 && !$apply) || !in_array($environment, ['sandbox', 'live'], true)
    || !preg_match('/\A[a-f0-9]{64}\z/D', $reference) || !paddleSandboxId($id, 'txn')) {
    fwrite(STDERR, "Usage: php bin/reconcile-discount-reservation.php <sandbox|live> <reservation-reference> <transaction-id> [--apply]\n");
    exit(2);
}
if ($apply && $environment === 'live') {
    fwrite(STDERR, "Live reservations require a separate reviewed recovery. Use read-only verification for Live.\n");
    exit(2);
}

try {
    [$status, $response] = paddleCommerceRequest($environment, '/transactions/' . $id,
        discountCampaignSettings($environment), null, 8000, 'GET', 3000);
    $transaction = $response['data'] ?? null;
    if ($status !== 200 || !is_array($transaction) || ($transaction['id'] ?? null) !== $id) {
        throw new InputError('Paddle did not return the requested transaction. The reservation is still held.', 503);
    }
    discountCampaignReconcileCanceled($environment, $reference, $transaction, $apply);
    $message = match (true) {
        $apply => "Reservation released.\n",
        $environment === 'sandbox' => "Verified canceled and unpaid. Rerun with --apply to release the Sandbox reservation.\n",
        default => "Verified canceled and unpaid. Live release requires separate review.\n",
    };
    fwrite(STDOUT, $message);
} catch (InputError $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
