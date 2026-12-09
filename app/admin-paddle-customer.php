<?php
declare(strict_types=1);

require_once __DIR__ . '/customer-live-billing.php';
require_once __DIR__ . '/paddle-sandbox.php';

function adminPaddleCustomerLinks(int $userId): array
{
    $sandbox = query('SELECT subscription_customer FROM paddle_sandbox_accounts WHERE user_id = ?', [$userId])->fetchColumn();
    return ['sandbox' => is_string($sandbox) ? $sandbox : null, 'live' => customerLiveBillingCustomer($userId)];
}

function adminLinkPaddleCustomer(array $actor, array $customer, string $environment, string $customerId,
    ?callable $request = null): void
{
    if (($actor['role'] ?? null) !== 'administrator') {
        throw new InputError('Administrator access is required.', 403);
    }
    if ($customer['role'] !== 'customer' || !$customer['active']) {
        throw new InputError('Choose an active customer account.', 404);
    }
    $label = match ($environment) {
        'sandbox' => 'Sandbox',
        'live' => 'Live',
        default => throw new InputError('Choose a valid Paddle environment.'),
    };
    if (!paddleSandboxId($customerId, 'ctm')) {
        throw new InputError('Enter a valid Paddle Customer ID.');
    }
    $key = $environment === 'sandbox' ? (paddleSandboxSettings()['api_key'] ?? null) : customerLiveBillingApiKey();
    if ($key === null) {
        throw new InputError("Configure the Paddle $label API key with customer.read permission to verify customers.", 503);
    }
    $request ??= 'paddleCommerceRequest';
    [$status, $response] = $request($environment, '/customers/' . $customerId, ['api_key' => $key], null, 4500, 'GET');
    if ($status === 401 || $status === 403) {
        throw new InputError("The Paddle $label API key could not read customer records. Verify the key and its customer.read permission.", 503);
    }
    if ($status === 404) {
        throw new InputError("The customer was not found in Paddle $label.", 404);
    }
    if ($status !== 200) {
        throw new InputError("Paddle $label customer verification is temporarily unavailable.", 503);
    }
    $record = $response['data'] ?? null;
    $email = $record['email'] ?? null;
    if (($record['id'] ?? null) !== $customerId || ($record['status'] ?? null) !== 'active'
        || !is_string($email) || normalizedEmail($email) !== normalizedEmail($customer['email'])) {
        throw new InputError('The active Paddle customer must match the selected Quotes account email.', 409);
    }
    $userId = (int) $customer['id'];
    try {
        transaction(static function () use ($actor, $customer, $environment, $customerId, $userId): void {
            $stillAdmin = query("SELECT id FROM users WHERE id = ? AND active = TRUE AND role = 'administrator'
                AND access_version = ? FOR SHARE", [(int) $actor['id'], (int) $actor['access_version']])->fetchColumn();
            if (!$stillAdmin) {
                throw new InputError('Administrator access changed. Sign in again to continue.', 403);
            }
            $current = query("SELECT email FROM users WHERE id = ? AND role = 'customer' AND active = TRUE FOR SHARE",
                [$userId])->fetchColumn();
            if ($current !== $customer['email']) {
                throw new InputError('The selected Quotes account changed. Reload before linking.', 409);
            }
            if ($environment === 'live') {
                $linked = query('SELECT customer_id FROM paddle_live_customer_bindings WHERE user_id = ?',
                    [$userId])->fetchColumn();
                if ($linked === $customerId) {
                    return;
                }
                if ($linked !== false) {
                    throw new InputError('This Quotes account already has a different Paddle Live customer.', 409);
                }
                query('INSERT INTO paddle_live_customer_bindings (user_id, customer_id) VALUES (?, ?)', [$userId, $customerId]);
                return;
            }
            $account = query('SELECT subscription_customer, subscription_id, checkout_ref, checkout_transaction
                FROM paddle_sandbox_accounts WHERE user_id = ? FOR UPDATE', [$userId])->fetch();
            if (!$account) {
                query('INSERT INTO paddle_sandbox_accounts (user_id, subscription_customer) VALUES (?, ?)', [$userId, $customerId]);
                return;
            }
            if ($account['subscription_customer'] === $customerId) {
                return;
            }
            if ($account['subscription_customer'] !== null) {
                throw new InputError('This Quotes account already has a different Paddle Sandbox customer.', 409);
            }
            if ($account['subscription_id'] !== null || $account['checkout_ref'] !== null || $account['checkout_transaction'] !== null) {
                throw new InputError('Resolve the existing Sandbox subscription or checkout before linking a different customer.', 409);
            }
            query('UPDATE paddle_sandbox_accounts SET subscription_customer = ? WHERE user_id = ?', [$customerId, $userId]);
        });
    } catch (PDOException $error) {
        if (($error->errorInfo[1] ?? null) === 1062) {
            throw new InputError("This Quotes account or Paddle $label customer already has a link. Reload to see the current state.", 409);
        }
        throw $error;
    }
}
