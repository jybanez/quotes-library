# Paddle default payment link

The owner’s chosen URL for both Paddle dashboards is `https://quotes.wizaya.com/billing/checkout`, without a trailing slash. Paddle appends `?_ptxn=txn_…` to transaction payment links. Paddle also uses the default link for subscription payment-method updates and payment links in customer emails. Those links are separate from the new-purchase overlay that opens on Pricing or Billing.

## Release order

1. Verify the active application database from its configured DSN. Apply migration 104 and grant the existing application account SELECT and INSERT on `paddle_payment_link_transactions`. Keep both Paddle dashboard defaults and the Admin checkout mode as configured.
2. Deploy the application patch and insert the following internal rewrite before other routing rules in the HTTPS Quotes vhost. Validate the vhost syntax and reload it. Production sets `AllowOverride None`, so this rule belongs in the vhost.

   ```apache
   RewriteRule "^/billing/checkout$" "/billing/checkout/index.php" [PT,END]
   ```

3. Verify that the exact no-slash URL without a query returns a neutral HTTP 200 page without initializing Paddle or issuing a transaction. With a known test `_ptxn`, verify it stays at that URL without a 301 and opens the correct environment for its signed-in owner. Check guest, duplicate, unknown, wrong-owner and stale references. Verify the legacy `/billing/pay/` and Sandbox `/sandbox-billing/` paths already in use. Keep normal Pricing and Billing purchases on their initiating pages.
4. Verify delivery of signed `transaction.created`, `transaction.updated`, `transaction.ready`, `transaction.billed` and `transaction.past_due` notifications to the correct Quotes endpoint in each Paddle environment. The handler indexes eligible subscription-linked transactions only when their Paddle customer and subscription match an existing Quotes binding. Existing checkout drafts already have a local binding and need no backfill.
5. Run `php bin/index-paddle-payment-links.php sandbox` and `php bin/index-paddle-payment-links.php live` as dry runs. Repeat each with `--write` to index outstanding subscription payments that existed before notification delivery. Confirm recent signed events and sample local bindings before changing either default. Links without a recorded, verified Quotes owner fail closed. Keep the previous default for any environment where supported payment-method or recovery email links lack that binding. This route cannot collect a standalone invoice with no Quotes ownership record.
6. Have the owner record the old defaults in both Paddle dashboards. On separate authorization, set the exact URL first in Sandbox and verify the returned transaction link and a subscription payment-method link with an owned test account without submitting payment. Verify legacy Sandbox behavior. Then set and read back the Live default on the approved domain when authorized. Keep the Admin checkout gate independent of both defaults.

If the Sandbox cutover fails, restore its previous default in the dashboard and leave the deployed route and legacy handlers available for already issued links. Paddle does not support clearing a default once set. If Live has no previous default, confirm the common route and approved domain before setting it for the first time. A disabled new-checkout gate still allows an existing payment link only after the recorded owner, environment and provider state are verified.
