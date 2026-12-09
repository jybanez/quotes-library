<?php
declare(strict_types=1);

require_once __DIR__ . '/server-configuration.php';
require_once __DIR__ . '/paddle-customer-portal.php';

function customerLiveBillingCustomer(int $userId): ?string
{
    $customerId = query(
        "SELECT binding.customer_id
         FROM paddle_live_customer_bindings binding
         JOIN users ON users.id = binding.user_id
         WHERE binding.user_id = ? AND users.role = 'customer' AND users.active = TRUE",
        [$userId]
    )->fetchColumn();
    return paddleSandboxId($customerId, 'ctm') ? $customerId : null;
}

function customerLiveBillingPortal(int $userId, ?callable $request = null): string
{
    $customerId = customerLiveBillingCustomer($userId);
    if ($customerId === null) {
        throw new InputError('Billing link not found.', 404);
    }
    $key = customerLiveBillingApiKey();
    if ($key === null) {
        throw new InputError('The billing portal is temporarily unavailable.', 503);
    }

    return paddleCustomerPortalOverview('live', $customerId, ['api_key' => $key], $request);
}

function customerLiveBillingApiKey(): ?string
{
    $encrypted = query('SELECT paddle_live FROM managed_server_configuration WHERE id = 1')->fetchColumn();
    $credentials = json_decode(
        openServerConfigurationCredential('paddle_live', is_string($encrypted) ? $encrypted : null) ?? '{}',
        true,
        flags: JSON_THROW_ON_ERROR
    );
    $key = $credentials['api_key'] ?? null;
    return is_string($key) && str_starts_with($key, 'pdl_live_apikey_') ? $key : null;
}
