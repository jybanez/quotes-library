<?php
declare(strict_types=1);

require_once __DIR__ . '/paddle-sandbox.php';
require_once __DIR__ . '/customer-live-billing.php';

/** Resolve an active customer in one environment and save the verified ownership before checkout. */
function paddleResolveCustomer(int $userId, string $environment, array $settings, bool $create = false,
    string $requestedId = '', ?callable $request = null, ?callable $authorize = null): ?string
{
    $label = match ($environment) {
        'sandbox' => 'Sandbox',
        'live' => 'Live',
        default => throw new InputError('Choose a valid Paddle environment.'),
    };
    if ($requestedId !== '' && !paddleSandboxId($requestedId, 'ctm')) {
        throw new InputError('Enter a valid Paddle Customer ID.');
    }
    $request ??= 'paddleCommerceRequest';
    $call = static fn(string $path, ?array $body = null, string $method = 'GET'): array =>
        $request($environment, $path, $settings, $body, 8000, $method, 3000);

    $lock = "quotes-paddle-customer-$environment-$userId";
    if ((int) query('SELECT GET_LOCK(?, 2)', [$lock])->fetchColumn() !== 1) {
        throw new InputError("The Paddle $label customer is being checked. Try again shortly.", 409);
    }
    try {
        return transaction(static function () use ($userId, $environment, $label, $create, $requestedId, $authorize, $call): ?string {
            if ($authorize !== null) {
                $authorize();
            }
            $user = query("SELECT email, full_name FROM users WHERE id = ? AND role = 'customer' AND active = TRUE FOR SHARE",
                [$userId])->fetch();
            if (!$user) {
                throw new InputError('Choose an active customer account.', 404);
            }
            $sandbox = $environment === 'sandbox';
            $stored = $sandbox
                ? query('SELECT subscription_customer FROM paddle_sandbox_accounts WHERE user_id = ?', [$userId])->fetchColumn()
                : customerLiveBillingCustomer($userId);
            $linked = is_string($stored) ? $stored : null;
            if ($linked !== null && $requestedId !== '' && $requestedId !== $linked) {
                throw new InputError("This Quotes account already has a different Paddle $label customer.", 409);
            }
            $email = normalizedEmail($user['email']);
            $name = trim((string) $user['full_name']);
            $id = $linked ?? $requestedId;
            $record = $id === '' ? paddleFindCustomerByEmail($call, $email, $label)
                : paddleCheckedCustomerResponse($call('/customers/' . $id), $label, 404);
            if ($record === null) {
                if (!$create) {
                    return null;
                }
                $body = ['email' => $email] + ($name === '' ? [] : ['name' => $name]);
                $result = $call('/customers', $body, 'POST');
                if (($result[0] === 409 && ($result[1]['error']['code'] ?? null) === 'customer_already_exists')
                    || ($result[0] === 0 && ($result[2] ?? 0) === 28)) {
                    // A timed-out or concurrent create may already have succeeded. Resolve it by a read.
                    $record = paddleFindCustomerByEmail($call, $email, $label);
                    if ($record === null) {
                        throw new InputError("Paddle $label did not confirm the customer. Try again.", 503);
                    }
                } else {
                    $record = paddleCheckedCustomerResponse($result, $label, expected: 201);
                }
            }
            $customer = $record['id'] ?? null;
            if (!paddleSandboxId($customer, 'ctm') || ($id !== '' && $id !== $customer)
                || !paddleCustomerMatchesEmail($record, $email)) {
                throw new InputError("Paddle $label could not verify the billing customer for this Quotes email.", 409);
            }
            if ($linked === null) {
                if ($sandbox) {
                    query('INSERT INTO paddle_sandbox_accounts (user_id) VALUES (?)
                        ON DUPLICATE KEY UPDATE user_id = paddle_sandbox_accounts.user_id', [$userId]);
                    query('UPDATE paddle_sandbox_accounts SET subscription_customer = ?
                        WHERE user_id = ? AND subscription_customer IS NULL', [$customer, $userId]);
                    $saved = query('SELECT subscription_customer FROM paddle_sandbox_accounts WHERE user_id = ? FOR SHARE',
                        [$userId])->fetchColumn();
                    if ($saved !== $customer) {
                        throw new InputError('This Quotes account already has a different Paddle Sandbox customer.', 409);
                    }
                } else {
                    query('INSERT INTO paddle_live_customer_bindings (user_id, customer_id) VALUES (?, ?)', [$userId, $customer]);
                }
            }
            if ($name !== '' && ($record['name'] ?? null) !== $name) {
                $updated = paddleCheckedCustomerResponse($call('/customers/' . $customer, ['name' => $name], 'PATCH'), $label);
                if (($updated['id'] ?? null) !== $customer || ($updated['name'] ?? null) !== $name
                    || !paddleCustomerMatchesEmail($updated, $email)) {
                    throw new InputError("Paddle $label did not confirm the customer name update.", 503);
                }
            }
            return $customer;
        });
    } catch (PDOException $error) {
        if (($error->errorInfo[1] ?? null) === 1062) {
            throw new InputError("This Quotes account or Paddle $label customer already has a link.", 409);
        }
        throw $error;
    } finally {
        query('SELECT RELEASE_LOCK(?)', [$lock]);
    }
}

function paddleCheckedCustomerResponse(array $result, string $label, int $missing = 503, int $expected = 200): array
{
    [$status, $response] = $result;
    if ($status === 404) {
        throw new InputError("The linked or requested Paddle $label customer could not be found.", $missing);
    }
    if ($status === 401 || $status === 403) {
        throw new InputError("Check the Paddle $label API key and its customer permissions.", 503);
    }
    if ($status !== $expected || !is_array($response['data'] ?? null)) {
        throw new InputError("Paddle $label customer verification or sync is temporarily unavailable. Try again.", 503);
    }
    return $response['data'];
}

function paddleFindCustomerByEmail(callable $call, string $email, string $label): ?array
{
    $result = $call('/customers?email=' . rawurlencode($email) . '&status=active,archived');
    $records = paddleCheckedCustomerResponse($result, $label);
    if (!array_is_list($records) || count($records) > 1 || ($result[1]['meta']['pagination']['has_more'] ?? true)
        || ($records !== [] && !is_array($records[0]))) {
        throw new InputError("Paddle $label did not return a unique customer for this email.", 409);
    }
    return $records[0] ?? null;
}

function paddleCustomerMatchesEmail(?array $record, string $email): bool
{
    return ($record['status'] ?? null) === 'active' && is_string($record['email'] ?? null)
        && normalizedEmail($record['email']) === normalizedEmail($email);
}
