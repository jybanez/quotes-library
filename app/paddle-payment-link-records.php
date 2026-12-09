<?php
declare(strict_types=1);

const PADDLE_PAYMENT_LINK_EVENTS = [
    'transaction.created', 'transaction.updated', 'transaction.ready', 'transaction.billed', 'transaction.past_due',
];

function paddleRecordSubscriptionPaymentLink(string $environment, array $payment): void
{
    $id = $payment['id'] ?? null;
    $subscription = $payment['subscription_id'] ?? null;
    $customer = $payment['customer_id'] ?? null;
    if (!paddleSandboxId($id, 'txn') || !paddleSandboxId($subscription, 'sub') || !paddleSandboxId($customer, 'ctm')
        || !paddleSubscriptionPaymentLinkOpen($payment)) {
        return;
    }
    $accounts = match ($environment) {
        'sandbox' => 'paddle_sandbox_accounts',
        'live' => 'paddle_live_accounts',
    };
    try {
        query("INSERT INTO paddle_payment_link_transactions (transaction_id, environment, user_id, subscription_id, customer_id)
            SELECT ?, ?, a.user_id, a.subscription_id, a.subscription_customer
            FROM $accounts a JOIN users u ON u.id = a.user_id
            WHERE a.subscription_id = ? AND a.subscription_customer = ? AND u.role = 'customer' AND u.active = TRUE",
            [$id, $environment, $subscription, $customer]);
    } catch (PDOException $error) {
        if ((int) ($error->errorInfo[1] ?? 0) !== 1062) {
            throw $error;
        }
    }
}

function paddleSubscriptionPaymentLinkOpen(array $payment): bool
{
    $mode = $payment['collection_mode'] ?? null;
    $status = $payment['status'] ?? null;
    $totals = $payment['details']['totals'] ?? [];
    $balance = $totals['balance'] ?? null;
    if (($payment['origin'] ?? null) === 'subscription_payment_method_change') {
        return $status === 'ready' && $mode === 'automatic' && $balance === '0' && ($totals['grand_total'] ?? null) === '0';
    }
    return in_array($status, ['billed', 'past_due'], true)
        && is_string($balance) && preg_match('/\A[0-9]{1,14}\z/D', $balance) && (int) $balance > 0
        && ($mode === 'automatic' || ($mode === 'manual' && ($payment['billing_details']['enable_checkout'] ?? null) === true));
}
