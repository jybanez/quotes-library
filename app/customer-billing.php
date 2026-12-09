<?php
declare(strict_types=1);

require_once __DIR__ . '/customer-live-billing.php';

const SANDBOX_BILLING_ACTIONS = [
    'payment-method' => 'Update payment method',
    'cancel' => 'Cancel subscription',
    'keep' => 'Keep subscription',
];
const SANDBOX_PAYMENT_STATUSES = [
    'completed' => 'Paid', 'paid' => 'Paid, processing', 'past_due' => 'Past due',
    'billed' => 'Awaiting payment', 'canceled' => 'Canceled',
];

function customerSandboxPortalBinding(int $userId): ?array
{
    $settings = paddleSandboxSettings();
    if ($settings === null) {
        return null;
    }
    $customerId = query("SELECT a.subscription_customer
        FROM paddle_sandbox_accounts a JOIN users u ON u.id = a.user_id
        WHERE a.user_id = ? AND u.active = TRUE AND u.role = 'customer'", [$userId])->fetchColumn();
    return paddleSandboxId($customerId, 'ctm') ? ['customer' => $customerId, 'settings' => $settings] : null;
}

function customerSandboxBillingBinding(int $userId, bool $lock = false): ?array
{
    $settings = paddleSandboxSettings();
    if ($settings === null) {
        return null;
    }
    $account = query("SELECT a.subscription_customer, a.subscription_id, a.change_pending,
        a.cancellation_effective_at, a.cancellation_requested_at, a.catalog_reconciliation
        FROM paddle_sandbox_accounts a JOIN users u ON u.id = a.user_id
        WHERE a.user_id = ? AND a.subscription_id IS NOT NULL AND u.active = TRUE AND u.role = 'customer'"
        . ($lock ? ' FOR UPDATE OF a' : ''),
        [$userId])->fetch();
    if (!$account) {
        return null;
    }
    if (!paddleSandboxId($account['subscription_customer'], 'ctm') || !paddleSandboxId($account['subscription_id'], 'sub')) {
        throw new RuntimeException('Invalid Quotes Sandbox billing binding.');
    }
    return ['settings' => $settings, 'customer' => $account['subscription_customer'],
        'subscription' => $account['subscription_id'], 'change_pending' => $account['change_pending'],
        'cancellation_effective_at' => $account['cancellation_effective_at'],
        'cancellation_requested_at' => $account['cancellation_requested_at'],
        'catalog_reconciliation' => (bool) $account['catalog_reconciliation']];
}

function customerSandboxSubscription(array $binding): array
{
    try {
        $subscription = paddleSandboxRead('subscriptions', $binding['subscription'], $binding['settings'], 4500);
    } catch (RuntimeException $error) {
        throw new InputError('Paddle Sandbox subscription details are temporarily unavailable.', 503);
    }
    if (($subscription['customer_id'] ?? null) !== $binding['customer']) {
        throw new InputError('Paddle Sandbox subscription details are temporarily unavailable.', 503);
    }
    return $subscription;
}

function customerSandboxDate(mixed $value): ?string
{
    if ($value === null) {
        return null;
    }
    return (new DateTimeImmutable(paddleSandboxTime($value), new DateTimeZone('UTC')))->format('j M Y');
}

function customerSandboxPeriod(mixed $period): ?string
{
    if (!is_array($period) || !isset($period['starts_at'], $period['ends_at'])) {
        return null;
    }
    return customerSandboxDate($period['starts_at']) . ' – ' . customerSandboxDate($period['ends_at']);
}

function customerSandboxBillingActions(array $subscription): array
{
    if (!in_array($subscription['status'] ?? null, ['active', 'trialing', 'past_due'], true)) {
        return [];
    }
    $actions = SANDBOX_BILLING_ACTIONS;
    if (($subscription['collection_mode'] ?? null) !== 'automatic'
        || !in_array($subscription['status'], ['active', 'past_due'], true)) {
        unset($actions['payment-method']);
    }
    if (!empty($subscription['scheduled_change']) || !isset($subscription['current_billing_period']['ends_at'])) {
        unset($actions['cancel']);
    }
    if (customerSandboxPendingCancellation($subscription) === null) {
        unset($actions['keep']);
    }
    return $actions;
}

function customerSandboxPendingCancellation(array $subscription): ?string
{
    $schedule = $subscription['scheduled_change'] ?? null;
    $end = $schedule['effective_at'] ?? null;
    if (($subscription['status'] ?? null) !== 'active' || ($schedule['action'] ?? null) !== 'cancel' || $end === null) {
        return null;
    }
    return paddleSandboxTime($end) > gmdate('Y-m-d H:i:s') . '.000000' ? $end : null;
}

function customerSandboxRequestedDate(string $timestamp): string
{
    return (new DateTimeImmutable($timestamp, new DateTimeZone('UTC')))->format('j M Y H:i') . ' UTC';
}

function customerSandboxCancellationRequested(array $binding, array $subscription): ?string
{
    $schedule = $subscription['scheduled_change'] ?? null;
    if (($schedule['action'] ?? null) !== 'cancel' || !isset($schedule['effective_at'])) {
        return null;
    }
    $end = paddleSandboxTime($schedule['effective_at']);
    if ($binding['cancellation_effective_at'] === $end && $binding['cancellation_requested_at'] !== null) {
        return customerSandboxRequestedDate($binding['cancellation_requested_at']);
    }
    $id = $binding['subscription'];
    [$http, $history] = paddleSandboxRequest("/subscriptions/$id/history?action=subscription_canceled&per_page=10",
        $binding['settings'], timeout: 2500);
    if ($http !== 200 || !is_array($history['data'] ?? null)) {
        return null;
    }
    foreach ($history['data'] as $entry) {
        $detail = $entry['detail'] ?? [];
        if (($entry['subscription_id'] ?? null) !== $id || ($detail['action'] ?? null) !== 'subscription_canceled') {
            continue;
        }
        if (($detail['effective_from'] ?? null) !== 'next_billing_period'
            || !in_array($entry['source'] ?? null, ['api', 'dashboard', 'customer_portal'], true)) {
            return null;
        }
        try {
            if (isset($detail['effective_at']) && paddleSandboxTime($detail['effective_at']) !== $end) {
                return null;
            }
            $requested = paddleSandboxTime($entry['occurred_at'] ?? null);
            return $requested < $end ? customerSandboxRequestedDate($requested) : null;
        } catch (RuntimeException) {
            return null;
        }
    }
    return null;
}

function customerSandboxPayment(array $transaction, string $customer): ?array
{
    $status = $transaction['status'] ?? null;
    $currency = $transaction['currency_code'] ?? null;
    if (($transaction['origin'] ?? null) === 'subscription_payment_method_change') {
        return null;
    }
    if (($transaction['customer_id'] ?? null) !== $customer || !commerceCurrencySupported($currency)
        || !paddleSandboxId($transaction['id'] ?? null, 'txn') || !is_string($status)
        || !isset(SANDBOX_PAYMENT_STATUSES[$status]) || empty($transaction['items'])) {
        return null;
    }
    $catalog = sandboxCatalog();
    $labels = [];
    foreach ($transaction['items'] as $item) {
        $price = $item['price']['id'] ?? '';
        $offer = $catalog['offers'][$catalog['prices'][$price] ?? null] ?? null;
        $label = $offer['label'] ?? 'Unrecognized item';
        if (($offer['kind'] ?? null) === 'storage') {
            $capacity = $offer['capacity_gb'] . ' GB';
            if (!str_ends_with($label, $capacity)) {
                $label .= ' • ' . $capacity;
            }
        }
        $labels[$price] = $label;
    }
    $total = $transaction['details']['totals']['grand_total'] ?? null;
    if (!is_string($total) || !preg_match('/\A-?[0-9]{1,14}\z/D', $total)) {
        return null;
    }
    $balance = $transaction['details']['totals']['balance'] ?? null;
    $balance = is_string($balance) && preg_match('/\A[0-9]{1,14}\z/D', $balance) ? (int) $balance : null;
    return [
        'id' => $transaction['id'], 'plan' => implode(' / ', $labels),
        'date' => customerSandboxDate($transaction['billed_at'] ?? $transaction['created_at'] ?? null),
        'period' => customerSandboxPeriod($transaction['billing_period'] ?? null),
        'amount_due' => commerceMoneyLabel($currency, $total, 'USD '),
        'has_balance' => $balance !== null && $balance > 0,
        'balance_due' => $balance === null ? null : commerceMoneyLabel($currency, $balance, 'USD '),
        'status' => SANDBOX_PAYMENT_STATUSES[$status],
        'invoice' => (int) $total > 0 && ($status === 'completed'
            || ($status === 'billed' && ($transaction['collection_mode'] ?? null) === 'manual')),
    ];
}

function customerSandboxCanRecover(array $subscription, array $transaction, array $payment): bool
{
    $status = $transaction['status'] ?? null;
    $mode = $transaction['collection_mode'] ?? null;
    $subscriptionStatus = $subscription['status'] ?? null;
    if (!$payment['has_balance'] || !in_array($status, ['past_due', 'billed'], true)
        || !isset($subscription['id']) || ($transaction['subscription_id'] ?? null) !== $subscription['id']
        || !in_array($subscriptionStatus, ['active', 'trialing', 'past_due'], true)
        || $mode !== ($subscription['collection_mode'] ?? null)) {
        return false;
    }
    if ($mode === 'manual') {
        return ($transaction['billing_details']['enable_checkout'] ?? false) === true;
    }
    return $mode === 'automatic' && ($status === 'billed' || $subscriptionStatus === 'past_due');
}

function customerSandboxRecoveryTransaction(int $userId, string $transactionId): string
{
    $binding = customerSandboxBillingBinding($userId);
    if ($binding === null || !paddleSandboxId($transactionId, 'txn')) {
        throw new InputError('Payment not found.', 404);
    }
    [$status, $record] = paddleSandboxRequest('/transactions/' . $transactionId, $binding['settings'], timeout: 4500);
    if ($status !== 200 && $status !== 404) {
        throw new InputError('Paddle Sandbox could not verify this payment. Try again from Billing.', 503);
    }
    $transaction = $record['data'] ?? [];
    $payment = customerSandboxPayment($transaction, $binding['customer']);
    if (($payment['id'] ?? null) !== $transactionId || ($transaction['subscription_id'] ?? null) !== $binding['subscription']) {
        throw new InputError('Payment not found.', 404);
    }
    if (!customerSandboxCanRecover(customerSandboxSubscription($binding), $transaction, $payment)) {
        throw new InputError('This payment can no longer be paid here. Check your payment status in Billing.', 409);
    }
    return $transactionId;
}

function customerSandboxBilling(int $userId, string $after): array
{
    $empty = ['period' => null, 'date_label' => null, 'date' => null, 'actions' => [], 'payments' => [], 'next' => null];
    $binding = customerSandboxBillingBinding($userId);
    if ($binding === null) {
        return $empty;
    }
    if ($after !== '' && !paddleSandboxId($after, 'txn')) {
        throw new InputError('Payment history page not found.', 404);
    }
    $subscription = customerSandboxSubscription($binding);
    $cancellation = $subscription['scheduled_change'] ?? null;
    [$label, $date] = match (true) {
        ($subscription['status'] ?? null) === 'canceled' => ['Access ended', $subscription['canceled_at'] ?? null],
        ($cancellation['action'] ?? null) === 'cancel' => ['Access ends', $cancellation['effective_at'] ?? null],
        default => ['Next renewal', $subscription['next_billed_at'] ?? null],
    };
    $params = ['customer_id' => $binding['customer'], 'status' => implode(',', array_keys(SANDBOX_PAYMENT_STATUSES)),
        'per_page' => 15, 'order_by' => 'id[DESC]'];
    if ($after !== '') {
        $params['after'] = $after;
    }
    [$status, $history] = paddleSandboxRequest('/transactions?' . http_build_query($params), $binding['settings'], timeout: 4500);
    if ($status !== 200 || !is_array($history['data'] ?? null)) {
        throw new InputError('Paddle Sandbox payment history is temporarily unavailable.', 503);
    }
    $payments = [];
    foreach ($history['data'] as $transaction) {
        $payment = customerSandboxPayment($transaction, $binding['customer']);
        if ($payment !== null) {
            $payments[] = $payment + ['recoverable' => customerSandboxCanRecover($subscription, $transaction, $payment)];
        }
    }
    $last = end($history['data']);
    $next = ($history['meta']['pagination']['has_more'] ?? false) && paddleSandboxId($last['id'] ?? null, 'txn')
        ? $last['id'] : null;
    return ['period' => customerSandboxPeriod($subscription['current_billing_period'] ?? null),
        'catalog_reconciliation' => $binding['catalog_reconciliation'],
        'date_label' => $label, 'date' => customerSandboxDate($date), 'actions' => customerSandboxBillingActions($subscription),
        'cancellation_scheduled' => ($cancellation['action'] ?? null) === 'cancel',
        'cancellation_requested' => customerSandboxCancellationRequested($binding, $subscription),
        'payments' => $payments, 'next' => $next];
}

function customerSandboxBillingUrl(mixed $url, bool $invoice): string
{
    $parts = is_string($url) ? parse_url($url) : false;
    if ($parts !== false && ($parts['scheme'] ?? null) === 'https' && !isset($parts['user'])
        && !isset($parts['pass']) && !isset($parts['port']) && isset($parts['query'])) {
        $host = $parts['host'] ?? '';
        $path = $parts['path'] ?? '';
        $bucket = 'paddle-sandbox-invoice-service-pdfs';
        parse_str($parts['query'], $params);
        $signature = $params['X-Amz-Signature'] ?? null;
        if ($invoice && is_string($signature) && $signature !== ''
            && (($host === 's3.us-east-1.amazonaws.com' && str_starts_with($path, "/$bucket/"))
                || $host === "$bucket.s3.amazonaws.com" || $host === "$bucket.s3.us-east-1.amazonaws.com")) {
            return $url;
        }
        $token = $params['token'] ?? null;
        if (!$invoice && $host === 'sandbox-customer-portal.paddle.com' && is_string($token) && $token !== '') {
            return $url;
        }
    }
    throw new InputError('Paddle Sandbox did not return a valid link.', 503);
}

function serveCustomerSandboxInvoice(int $userId, string $transactionId): never
{
    $url = customerSandboxBillingLink($userId, 'invoice', $transactionId);
    $request = curl_init($url);
    $pdf = '';
    curl_setopt_array($request, [
        CURLOPT_PROTOCOLS_STR => 'https',
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT_MS => 2000,
        CURLOPT_TIMEOUT_MS => 8000,
        CURLOPT_WRITEFUNCTION => static function ($request, string $chunk) use (&$pdf): int {
            if (strlen($pdf) + strlen($chunk) > 8 * 1024 * 1024) {
                return 0;
            }
            $pdf .= $chunk;
            return strlen($chunk);
        },
    ]);
    if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
        curl_setopt($request, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
    }
    if (!curl_exec($request) || curl_getinfo($request, CURLINFO_RESPONSE_CODE) !== 200
        || !str_starts_with($pdf, '%PDF-')) {
        throw new InputError('The invoice could not be loaded. Try again from Billing.', 503);
    }
    serveCustomerBillingPdf($pdf, 'invoice.pdf');
}

function serveCustomerBillingPdf(string $pdf, string $filename): never
{
    header('Cache-Control: private, no-store');
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit;
}

function customerSandboxOwnedPayment(array $binding, string $transactionId): array
{
    if (!paddleSandboxId($transactionId, 'txn')) {
        throw new InputError('Billing record not found.', 404);
    }
    [$status, $record] = paddleSandboxRequest('/transactions/' . $transactionId, $binding['settings'],
        timeout: 8000, connectTimeout: 4000);
    if ($status !== 200 && $status !== 404) {
        throw new InputError('Paddle Sandbox billing records are temporarily unavailable.', 503);
    }
    $payment = customerSandboxPayment($record['data'] ?? [], $binding['customer']);
    if (($payment['id'] ?? null) !== $transactionId) {
        throw new InputError('Billing record not found.', 404);
    }
    return $payment;
}

function serveCustomerSandboxBillingStatement(int $userId, string $transactionId): never
{
    $binding = customerSandboxBillingBinding($userId);
    if ($binding === null) {
        throw new InputError('Billing record not found.', 404);
    }
    $payment = customerSandboxOwnedPayment($binding, $transactionId);
    serveCustomerBillingPdf(customerSandboxBillingStatementPdf($payment), 'billing-statement.pdf');
}

function customerSandboxBillingStatementPdf(array $payment): string
{
    $text = static function (string $value, int $x, int $y, int $size, string $font = 'Regular'): string {
        // The statement uses the PDF standard fonts and the safe ASCII subset of their encoding.
        $value = preg_replace('/[^\x20-\x7e]/', ' ', str_replace('–', '-', $value));
        $escaped = strtr($value, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
        return "BT /$font $size Tf $x $y Td ($escaped) Tj ET\n";
    };
    $contents = "0.11 0.10 0.19 rg\n";
    $contents .= $text('Quotes Library', 54, 748, 12, 'Bold');
    $contents .= $text('Billing statement', 54, 709, 30, 'Bold');
    $contents .= $text('Paddle Sandbox transaction', 54, 684, 11);
    $contents .= $text('Generated ' . gmdate('j M Y H:i') . ' UTC', 358, 684, 10);
    $contents .= "0.88 0.85 0.94 RG 54 659 m 541 659 l S\n";
    $fields = [
        'Plan' => $payment['plan'],
        'Billing period' => $payment['period'] ?? 'Unavailable',
        'Charge date' => $payment['date'] === null ? 'Unavailable' : $payment['date'] . ' UTC',
        'Amount billed' => $payment['amount_due'],
        'Payment status' => $payment['status'],
        'Transaction reference' => $payment['id'],
    ];
    if ($payment['balance_due'] !== null && in_array($payment['status'], ['Past due', 'Awaiting payment'], true)) {
        $fields['Outstanding balance'] = $payment['balance_due'];
    }
    $y = 630;
    foreach ($fields as $label => $value) {
        $contents .= $text($label, 54, $y, 11);
        $contents .= $text($value, 238, $y, 12, 'Bold');
        $y -= 31;
    }
    $contents .= "0.88 0.85 0.94 RG 54 $y m 541 $y l S\n";
    $contents .= $text('This statement shows the charge and its status at the time of viewing.', 54, $y - 24, 10);
    $contents .= $text('Paddle provides the official invoice and proof of payment when available.', 54, $y - 41, 10);
    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /Regular 4 0 R /Bold 5 0 R >> >> /Contents 6 0 R >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>',
        '<< /Length ' . strlen($contents) . " >>\nstream\n" . $contents . 'endstream',
        '<< /Title (Quotes Library billing statement) /Creator (Quotes Library) >>',
    ];
    $pdf = "%PDF-1.4\n";
    $xref = "xref\n0 8\n0000000000 65535 f \n";
    foreach ($objects as $index => $object) {
        $xref .= sprintf("%010d 00000 n \n", strlen($pdf));
        $pdf .= ($index + 1) . " 0 obj\n$object\nendobj\n";
    }
    return $pdf . $xref . "trailer\n<< /Size 8 /Root 1 0 R /Info 7 0 R >>\nstartxref\n" . strlen($pdf) . "\n%%EOF\n";
}

function customerSandboxBillingLink(int $userId, string $intent, string $transactionId): string
{
    if ($intent === 'manage') {
        $binding = customerSandboxPortalBinding($userId);
        if ($binding === null) {
            throw new InputError('Billing link not found.', 404);
        }
        return paddleCustomerPortalOverview('sandbox', $binding['customer'], $binding['settings']);
    }
    if ($intent !== 'invoice') {
        throw new InputError('Billing action is not available.', 404);
    }
    $binding = customerSandboxBillingBinding($userId);
    if ($binding === null) {
        throw new InputError('Billing link not found.', 404);
    }
    $payment = customerSandboxOwnedPayment($binding, $transactionId);
    if (!$payment['invoice']) {
        throw new InputError('Invoice not found.', 404);
    }
    [$status, $invoice] = paddleSandboxRequest('/transactions/' . $transactionId . '/invoice?disposition=attachment',
        $binding['settings'], timeout: 8000, connectTimeout: 4000);
    if ($status !== 200) {
        throw new InputError('Paddle Sandbox could not prepare the invoice.', 503);
    }
    return customerSandboxBillingUrl($invoice['data']['url'] ?? null, true);
}

function customerSandboxPaymentMethod(array $binding, array $subscription): array
{
    if (!isset(customerSandboxBillingActions($subscription)['payment-method'])) {
        throw new InputError('A payment method update is unavailable for this subscription.', 409);
    }
    $id = $binding['subscription'];
    $settings = $binding['settings'];
    $active = $subscription['status'] === 'active';
    $payment = null;
    if ($active) {
        $params = ['subscription_id' => $id, 'status' => 'ready', 'origin' => 'subscription_payment_method_change',
            'order_by' => 'id[DESC]', 'per_page' => 1];
        [$http, $response] = paddleSandboxRequest('/transactions?' . http_build_query($params), $settings, timeout: 5000);
        if ($http !== 200 || !is_array($response['data'] ?? null)) {
            throw new InputError('Paddle Sandbox could not check for a payment method update. Try again.', 503);
        }
        $payment = $response['data'][0] ?? null;
    }
    if ($payment === null) {
        [$http, $response] = paddleSandboxRequest("/subscriptions/$id/update-payment-method-transaction", $settings, timeout: 8000);
        if ($http !== 200 || !is_array($response['data'] ?? null)) {
            paddleSandboxLogFailure('payment method transaction', $http, $response);
            throw new InputError('Paddle Sandbox could not prepare the payment method update. Try again.', 503);
        }
        $payment = $response['data'];
    }
    $totals = $payment['details']['totals'] ?? [];
    $balance = $totals['balance'] ?? null;
    if (!paddleSandboxId($payment['id'] ?? null, 'txn') || ($payment['subscription_id'] ?? null) !== $id
        || ($payment['customer_id'] ?? null) !== $binding['customer'] || ($payment['collection_mode'] ?? null) !== 'automatic'
        || !commerceCurrencySupported($payment['currency_code'] ?? null)
        || $payment['currency_code'] !== ($subscription['currency_code'] ?? 'USD')
        || !is_string($balance) || !preg_match('/\A\d{1,12}\z/D', $balance)
        || ($active && (($payment['origin'] ?? null) !== 'subscription_payment_method_change'
            || ($payment['status'] ?? null) !== 'ready' || (int) $balance !== 0 || ($totals['grand_total'] ?? null) !== '0'))
        || (!$active && (($payment['status'] ?? null) !== 'past_due' || (int) $balance <= 0))) {
        throw new InputError('Paddle Sandbox could not verify the payment method update.', 503);
    }
    require_once __DIR__ . '/paddle-payment-link-records.php';
    paddleRecordSubscriptionPaymentLink('sandbox', $payment);
    return ['transactionId' => $payment['id'], 'amountDue' => $active ? null : commerceMoneyLabel($payment['currency_code'], $balance)];
}

function customerSandboxCancelEnd(array $subscription): string
{
    if (!isset(customerSandboxBillingActions($subscription)['cancel'])) {
        throw new InputError('Cancellation at the billing-period end is unavailable for this subscription.', 409);
    }
    $end = $subscription['current_billing_period']['ends_at'];
    if (paddleSandboxTime($end) <= gmdate('Y-m-d H:i:s') . '.000000') {
        throw new InputError('A future access-end date could not be verified. Check Billing before canceling.', 409);
    }
    return $end;
}

function customerSandboxBillingAction(int $userId, string $intent, string $token): array
{
    return transaction(static function () use ($userId, $intent, $token): array {
        $binding = customerSandboxBillingBinding($userId, lock: true);
        if ($binding === null || !paddleSandboxRequestOriginMatches($binding['settings'])) {
            throw new InputError('Billing action not found.', 404);
        }
        $subscription = customerSandboxSubscription($binding);
        if ($intent === 'payment-method') {
            return customerSandboxPaymentMethod($binding, $subscription);
        }
        if ($binding['change_pending'] !== null) {
            throw new InputError('Wait for the pending subscription update before changing cancellation.', 409);
        }
        if (in_array($intent, ['keep-preview', 'keep'], true)) {
            return customerSandboxKeepSubscription($userId, $binding, $subscription, $intent, $token);
        }
        if ($intent === 'cancel-preview') {
            $end = customerSandboxCancelEnd($subscription);
            $token = bin2hex(random_bytes(32));
            $_SESSION['sandbox_billing_cancellation'] = ['user' => $userId, 'subscription' => $binding['subscription'],
                'end' => $end, 'token' => $token, 'expires' => time() + 300];
            return ['token' => $token, 'date' => customerSandboxDate($end) . ' UTC'];
        }
        if ($intent !== 'cancel') {
            throw new InputError('Billing action not found.', 404);
        }
        $preview = $_SESSION['sandbox_billing_cancellation'] ?? [];
        if (($preview['user'] ?? null) !== $userId || ($preview['expires'] ?? 0) < time()
            || ($preview['subscription'] ?? null) !== $binding['subscription'] || !hash_equals($preview['token'], $token)) {
            throw new InputError('Open a new cancellation preview before confirming.', 409);
        }
        $scheduled = $subscription['scheduled_change'] ?? null;
        $requested = null;
        if (($scheduled['action'] ?? null) !== 'cancel') {
            if (paddleSandboxTime(customerSandboxCancelEnd($subscription)) !== paddleSandboxTime($preview['end'])) {
                throw new InputError('The access-end date changed. Open a new cancellation preview.', 409);
            }
            $id = $binding['subscription'];
            [$http, $response] = paddleSandboxRequest("/subscriptions/$id/cancel", $binding['settings'],
                ['effective_from' => 'next_billing_period'], 10000);
            $result = $response['data'] ?? [];
            if ($http !== 200 || ($result['id'] ?? null) !== $id || ($result['customer_id'] ?? null) !== $binding['customer']) {
                paddleSandboxLogFailure('scheduled cancellation', $http, $response);
                throw new InputError('Paddle Sandbox did not confirm cancellation. Try again from Billing.', 503);
            }
            $scheduled = $result['scheduled_change'] ?? null;
            $requested = paddleSandboxTime($result['updated_at'] ?? null);
        }
        if (($scheduled['action'] ?? null) !== 'cancel' || !isset($scheduled['effective_at'])
            || paddleSandboxTime($scheduled['effective_at']) !== paddleSandboxTime($preview['end'])) {
            throw new InputError('Paddle Sandbox returned a different cancellation date. Check Billing.', 409);
        }
        if ($requested !== null) {
            query('UPDATE paddle_sandbox_accounts SET cancellation_effective_at = ?, cancellation_requested_at = ?
                WHERE user_id = ? AND subscription_id = ?', [paddleSandboxTime($scheduled['effective_at']), $requested,
                $userId, $binding['subscription']]);
        } elseif ($binding['cancellation_effective_at'] === paddleSandboxTime($scheduled['effective_at'])) {
            $requested = $binding['cancellation_requested_at'];
        }
        unset($_SESSION['sandbox_billing_cancellation']);
        return ['date' => customerSandboxDate($scheduled['effective_at']) . ' UTC',
            'requested' => $requested === null ? null : customerSandboxRequestedDate($requested),
            'canKeep' => ($subscription['status'] ?? null) === 'active'];
    });
}

function customerSandboxKeepSubscription(int $userId, array $binding, array $subscription, string $intent, string $token): array
{
    $end = customerSandboxPendingCancellation($subscription);
    if ($end === null) {
        throw new InputError('There is no eligible scheduled cancellation to remove.', 409);
    }
    $id = $binding['subscription'];
    $version = paddleSandboxTime($subscription['updated_at'] ?? null);
    if ($intent === 'keep-preview') {
        $token = bin2hex(random_bytes(32));
        $_SESSION['sandbox_billing_keep'] = ['user' => $userId, 'subscription' => $id, 'version' => $version,
            'end' => $end, 'token' => $token, 'expires' => time() + 300];
        return ['token' => $token, 'date' => customerSandboxDate($end) . ' UTC'];
    }
    $preview = $_SESSION['sandbox_billing_keep'] ?? [];
    if (($preview['user'] ?? null) !== $userId || ($preview['subscription'] ?? null) !== $id
        || ($preview['expires'] ?? 0) < time() || ($preview['version'] ?? null) !== $version
        || ($preview['end'] ?? null) !== $end || !hash_equals($preview['token'], $token)) {
        throw new InputError('The cancellation changed. Open a new preview before confirming.', 409);
    }
    [$http, $response] = paddleSandboxRequest("/subscriptions/$id", $binding['settings'], ['scheduled_change' => null], 10000, 'PATCH');
    $result = $response['data'] ?? [];
    if ($http !== 200 || ($result['id'] ?? null) !== $id || ($result['customer_id'] ?? null) !== $binding['customer']
        || ($result['status'] ?? null) !== 'active' || !array_key_exists('scheduled_change', $result)
        || $result['scheduled_change'] !== null || !isset($result['next_billed_at'])) {
        paddleSandboxLogFailure('keep subscription', $http, $response);
        throw new InputError('Paddle Sandbox did not confirm renewal. Check Billing and try again.', 503);
    }
    query('UPDATE paddle_sandbox_accounts SET cancellation_effective_at = NULL, cancellation_requested_at = NULL
        WHERE user_id = ? AND subscription_id = ?', [$userId, $id]);
    unset($_SESSION['sandbox_billing_keep']);
    return ['date' => customerSandboxDate($result['next_billed_at']) . ' UTC'];
}
