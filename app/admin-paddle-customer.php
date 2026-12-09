<?php
declare(strict_types=1);

require_once __DIR__ . '/paddle-customers.php';

function adminPaddleCustomerLinks(int $userId): array
{
    $sandbox = query('SELECT subscription_customer FROM paddle_sandbox_accounts WHERE user_id = ?', [$userId])->fetchColumn();
    return ['sandbox' => is_string($sandbox) ? $sandbox : null, 'live' => customerLiveBillingCustomer($userId)];
}

function adminLinkPaddleCustomer(array $actor, array $customer, string $environment, string $customerId,
    ?callable $request = null): bool
{
    if (($actor['role'] ?? null) !== 'administrator') {
        throw new InputError('Administrator access is required.', 403);
    }
    if ($customer['role'] !== 'customer' || !$customer['active']) {
        throw new InputError('Choose an active customer account.', 404);
    }
    if ($environment !== billingCheckoutSettings(paddleSandboxConfiguration())['mode']) {
        throw new InputError('Check the customer in the Paddle mode selected in System Settings.', 409);
    }
    $key = $environment === 'sandbox' ? (paddleSandboxSettings()['api_key'] ?? null) : customerLiveBillingApiKey();
    if ($key === null) {
        throw new InputError('Configure the selected Paddle API key with customer permissions.', 503);
    }
    $authorize = static function () use ($actor): void {
        if (!query("SELECT id FROM users WHERE id = ? AND active = TRUE AND role = 'administrator'
            AND access_version = ? FOR SHARE", [(int) $actor['id'], (int) $actor['access_version']])->fetchColumn()) {
            throw new InputError('Administrator access changed. Sign in again to continue.', 403);
        }
    };
    return paddleResolveCustomer((int) $customer['id'], $environment, ['api_key' => $key],
        requestedId: $customerId, request: $request, authorize: $authorize) !== null;
}
