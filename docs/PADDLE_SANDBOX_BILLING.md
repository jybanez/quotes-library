# Paddle Sandbox billing

The checkout route is `/sandbox-billing/`. It requires a signed-in, active Quotes customer on the Sandbox allowlist. The public Pricing and Billing pages retain their existing checkout-availability messages. The Sandbox route and webhook return 404 while disabled.

## Sandbox Dashboard setup

1. In the **Sandbox** workspace, create a client-side token under **Developer tools → Authentication → Client-side tokens**. Use its `test_` value.
2. Under **Checkout → Checkout settings**, set the default payment link to the test host’s HTTPS `/sandbox-billing/` URL. Paddle does not require website approval in Sandbox. Keep the Live workspace disabled.
3. Under **Developer tools → Notifications** (sometimes labeled **Events → Notifications**), add a webhook destination for the test host’s HTTPS `/sandbox-billing/webhook/` URL. Subscribe to `transaction.completed`, `subscription.activated`, `subscription.updated`, `subscription.canceled`, `subscription.paused`, `subscription.resumed`, and `subscription.past_due`. Store the destination’s signing secret privately.
4. Prepare two active Quotes customer test accounts and record their internal numeric user IDs in private configuration. Use one account per tier and use only [Paddle Sandbox test payment details](https://developer.paddle.com/sdks/sandbox/#test-cards).

Use the approved Sandbox monthly USD prices already in the app. Plus is US$3.99 and Pro is US$9.99. The browser opens Paddle.js with the Sandbox client token. The server selects the price and issues an opaque checkout reference bound to the signed-in account. The server API key needs read access to transactions and subscriptions.

## Private server configuration

Apply migration `041_paddle_sandbox_billing.sql` and its application grants using the existing `bin/migrate.php` workflow on the Sandbox test instance. Before opt-in, set `paddle_sandbox_file` in the local app configuration to the absolute path of an access-restricted JSON file outside the app directory. That JSON file requires these keys.

| Key | Value |
| --- | --- |
| `enabled` | Boolean `true` only for the intended test window. |
| `checkout_origin` | Exact HTTPS origin of the test host, with no trailing slash. |
| `test_user_ids` | JSON array of positive integer Quotes customer IDs. |
| `api_key` | Private `PADDLE_SANDBOX_API_KEY` value from the server operator’s approved store. |
| `client_token` | Sandbox Paddle.js `test_` client token. Only the allowlisted checkout response exposes this token to the browser. |
| `webhook_secret` | Signing secret for the Sandbox notification destination. |

Disable the feature by setting `enabled` to `false`. Test accounts then use their existing plan configuration. Sandbox records stay available for review and remain separate from public billing. Keep credentials, signing material, test account identifiers, and payment data out of source and handoffs.

## Admin catalog ordering and save recovery

Apply migrations `084_commerce_product_order.sql` and `086_sandbox_catalog_diagnostics.sql` before deploying code that uses them. Migration 084 stores the subscription and add-on orders independently. Admin drag grips update the order. Public Pricing uses that order for plan cards, comparison columns, and listed add-ons. The **Included in your plan** badge uses the feature assignments behind the comparison table. The current plan and available upgrade actions use the account's plan and purchase eligibility.

If a Sandbox create has an uncertain outcome, retry Save on the same draft. The retry searches for the original operation marker and verifies the Paddle resource before using it. An empty or incomplete lookup keeps the draft pending. A definitive provider rejection permits another create. The published offer stays in effect until the replacement is verified. Migration 086 retains bounded diagnostics such as the provider request ID, HTTP status, and transport error code when available.

Run `php tests/paddle-sandbox-catalog-recovery.php` against disposable MySQL to verify lost responses, incomplete lookups, conflicting markers, and competing saves. For an end-to-end check, use the Admin route in an isolated copy of the deployed build with real Paddle Sandbox. Simulate response loss only in that isolated instance. After retry and replay, check that Paddle has exactly one product and one price for the test draft's markers.

## Verify the flow

For each tester, sign in through the normal Quotes flow, open the dedicated checkout route, and complete the selected tier with a Sandbox test card. Confirm the completed transaction and subscription in Paddle Sandbox and the delivered webhook in the destination log. Reload the Quotes test page and Billing to check the effective tier. On Pro, confirm an existing valid API key can authenticate. Downgrade the Sandbox subscription to Plus or cancel it immediately in the Sandbox Dashboard, then verify the corresponding plan change and the existing key’s HTTP 403. Replay the delivered webhook and confirm the plan and rate-limit state stay consistent.

Paddle’s signed `transaction.completed` and server-side reads of the transaction and subscription establish the initial association. The browser completion event only displays status. Subscription events refresh the current Sandbox state. Only an active subscription with a recognized USD price grants Plus or Pro. An inactive, canceled, paused, past-due, trialing or unrecognized subscription has no paid entitlement. Provider timestamps prevent stale subscription state from restoring access. Stored event IDs make applied delivery retries idempotent.

Run `php tests/paddle-sandbox-entitlements.php` with the disposable MySQL setup described in [Customer API verification](CUSTOMER_API.md#verification). It exercises the checkout request, signature and state handling against real isolated MySQL with synthetic Paddle responses. It does not make Sandbox purchases or certify Paddle.js, Dashboard delivery, or card processing.

## Private Billing

Billing shows a customer’s current billing period, next renewal or access-end date, and payment history from Paddle Sandbox. The history shows the charged amount, including any tax, separately from the customer’s current plan. A canceled subscription keeps its completed payment and invoice. Apply migration `042_paddle_sandbox_customer_binding.php` for unique customer ownership and stable history across subsequent checkouts.

Invoices are requested on demand after the server verifies the charge belongs to the signed-in customer. The Sandbox API key needs `transaction.read` to issue the expiring PDF link. Manage billing, Update payment method, and Cancel subscription use a fresh authenticated Paddle portal session and require `customer_portal_session.write`. If Paddle denies session creation, Billing displays the error and offers no substitute link. [Paddle portal sessions](https://developer.paddle.com/api-reference/customer-portals/create-customer-portal-session/)
