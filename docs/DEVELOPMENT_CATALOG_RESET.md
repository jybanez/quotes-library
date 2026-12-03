# Development catalog and Paddle Sandbox reset

Task #1524 covers the `wizaya_quotes` development schema on local Wamp and Quotes Library's Paddle Sandbox records. The shared database and Paddle account remain unchanged during preparation. All counts below are read-only inventory results. The deletion sequence was exercised in disposable MySQL.

## Approved reset result

After approval in Syndicatum #23819, a private development backup was restored into a separate disposable schema before any reset changes. Customer media, quotes, users, Feature Library records, 081, and the migration ledger were verified in the restore. The scoped reset removed 483 rows across the 24 allowlisted tables. All 24 tables were empty on readback. Checksums matched for all 55 protected tables, including 2,928 quotes, 61 users, the customer media tables, and 14 Feature Library categories and 18 references. The 081 Product ID column, all 83 migration entries, and both static account plan overrides were retained.

Paddle confirmed 11 subscription cancellations, three direct transaction cancellations, 26 price archives, and 18 product archives. The remaining subscription-origin ready transaction was canceled during subscription cleanup, so no Dashboard action remained. Final scoped readback showed 15 canceled subscriptions, 28 archived prices, 19 archived products, eight canceled transactions, and 31 completed transactions retained. Customer records were outside the mutation scope.

Sandbox checkout and webhook handling were paused while executing the reset. Signed old events were ignored without a provider read and recreated no local billing rows. The original Sandbox configuration was restored with the catalog empty and no checkout offers.

## Local deletion allowlist

Delete the following 24 tables' rows in the order shown. The source list is [the maintenance allowlist](../database/maintenance/development-catalog-reset-tables.php). The development foreign-key inventory had no delete-scope or order violations. All 28 local provider mappings in scope are Sandbox mappings.

| Order | Table | Rows |
| ---: | --- | ---: |
| 1 | `paddle_sandbox_events` | 51 |
| 2 | `commerce_sandbox_license_orders` | 1 |
| 3 | `commerce_sandbox_license_test_accounts` | 1 |
| 4 | `paddle_sandbox_accounts` | 19 |
| 5 | `commerce_subscription_addon_history` | 33 |
| 6 | `commerce_addon_eligibility` | 18 |
| 7 | `commerce_offer_country_prices` | 6 |
| 8 | `commerce_offer_mappings` | 28 |
| 9 | `commerce_offer_presentation` | 6 |
| 10 | `commerce_sandbox_display_plans` | 7 |
| 11 | `commerce_offers` | 36 |
| 12 | `commerce_variant_fulfillment` | 36 |
| 13 | `commerce_variants` | 36 |
| 14 | `commerce_sandbox_sync` | 24 |
| 15 | `commerce_sandbox_catalog_fixtures` | 2 |
| 16 | `commerce_plan_addon_rules` | 0 |
| 17 | `commerce_plan_addon_retirement_versions` | 6 |
| 18 | `commerce_plan_addon_versions` | 1 |
| 19 | `commerce_plan_feature_references` | 47 |
| 20 | `commerce_plan_feature_versions` | 3 |
| 21 | `commerce_plan_terms` | 20 |
| 22 | `commerce_product_copy` | 26 |
| 23 | `commerce_product_versions` | 54 |
| 24 | `commerce_products` | 22 |
| | **Total** | **483** |

Protect all tables outside this allowlist, including the 2,928 quote rows and related editorial, publication, citation, author, archival, and customer-library records. Keep the 61 users, their sessions and account data, the 14 Feature Library categories and 18 references, and all 83 migration entries. Plan-to-feature assignments and feature versions depend on the deleted products. The reusable categories and references remain. Use transactional `DELETE` with foreign keys enabled. Retain the 081 Product ID column and its next generated value. The Sandbox configuration belongs to a separate operator step.

## Empty-catalog rehearsal

The disposable entitlement suite removed the 24 scoped tables' rows with foreign keys enabled. It compared the complete fixture rows for quotes, users, and both reusable Feature Library tables. Product IDs remained enabled by 081. A former paid Sandbox customer reverted to Free and checkout for an old plan returned HTTP 422 before calling Paddle. Validly signed old `transaction.completed` and subscription lifecycle events were ignored without provider reads. Neither event replay recreated an account or event row.

The disposable browser run showed empty Subscription and Add-on lists and confirmed that the generated-ID New Add-on editor still opens. Feature Library, Users & Roles, the signed-in quote library, and the customer dashboard loaded. Pricing showed zero plan cards and purchase links. A Free user without a billing binding was redirected from Billing to Pricing. The quote, user, Feature Library, and migration-ledger fingerprints matched. The development configuration has two static account plan overrides. Those settings are separate from Sandbox entitlements and remain in force unless the owner changes that scope.

## Local operation and recovery after approval

1. Confirm the target and approved scope. Pause new checkout, catalog edits, and Sandbox webhook processing. Disable Sandbox integration on the intended development instance before changing records. Keep it disabled through any provider cleanup or credential cutover.
2. Capture a restorable database backup, migration ledger, and exact local provider ownership manifest. Store IDs and checkout references privately. Recheck the allowlist, counts, dependency order, and mapping environments. Fingerprint all protected tables before the reset. Review any drift before proceeding.
3. Run the ordered deletes inside one transaction. Verify the allowlist tables are empty and protected snapshots still match before committing. Roll back if any statement or verification fails. Keep the maintenance window open until the application has verified sign-in, quote access, the Feature Library, and the absent offers and checkouts.
4. Re-enable Sandbox only after its destination and private configuration are verified. For an existing account, reject old checkout references and associations via the empty account table and fresh checkout IDs. For a fresh workspace, use its new signing secret and client/API credentials. Keep the prior destination paused or disconnected according to the approved plan.
5. If local recovery is required after commit, restore only the scoped data from the backup with billing disabled and verify provider state before restoring access. A locally restored binding cannot undo a completed provider cancellation. Re-read and reconcile any restored provider-backed account and preserve newer quote and user changes. Provider archives can be reversed by the operator when appropriate, while canceled subscriptions require a new subscription.

## Existing Paddle Sandbox account

Limit any approved cleanup to IDs proven by Quotes Library's Sandbox offer mappings, sync jobs, exact checkout transactions, and linked subscriptions. Include renewal transactions linked to those subscriptions in the inventory. Locally recorded provider IDs that fail readback remain evidence for review, not mutation targets. Hold a product if any sibling price lacks ownership evidence. Treat customers, notification destinations, and records owned by another integration as retained unless separately identified and approved.

Read-only Paddle Sandbox results for the locally linked records follow. Product readback included two IDs resolved through the known price records. All 18 active products' complete price lists matched the local Sandbox price allowlist. The inventory does not cover unlinked records elsewhere in the provider account.

| Provider resource | Scoped read-only result | Candidate action after approval |
| --- | --- | --- |
| Prices | 28 total, 26 active, 2 archived | Archive the 26 verified active prices |
| Products | 19 total, 18 active, 1 archived | Archive the 18 verified active products after checking sibling prices again |
| Subscriptions | 15 total, 11 active, 4 canceled | Cancel the 11 verified active subscriptions |
| Transactions | 39 unique, 4 ready, 4 canceled, 31 completed | Three ready transactions meet API eligibility. One ready subscription-origin transaction needs Dashboard review. Keep completed history |
| Customers | 16 linked IDs, all direct reads returned HTTP 403 | Retain all customer records |

Cancel owned eligible subscriptions to stop future renewal. Archive verified prices and products through their update endpoints. Only eligible open transactions can be canceled through the API. Subscription-origin transactions and automatically collected past-due transactions require separate handling. Paddle retains completed transactions and does not delete them during this cleanup. [Paddle product and price archival](https://developer.paddle.com/api-reference/about/delete-entities/) · [Transaction status restrictions](https://developer.paddle.com/api-reference/transactions/update-transaction/) · [Subscription cancellation](https://developer.paddle.com/build/subscriptions/cancel-subscriptions/)

## Fresh Paddle Sandbox workspace

Use a fresh Sandbox workspace if the goal is a working Sandbox with no prior account history. The old workspace retains its completed payments. The operator configures the approved checkout origin, default payment link, notification destination, and new private Sandbox API key, client token, and signing secret. Use Sandbox credentials only. Re-create development products through the 081 Admin Products UI and verify clean mappings, a test checkout, signed notification delivery, matching entitlement, and replay behavior. Keep the old workspace and its records unchanged until a separate cleanup is approved. [Paddle Sandbox environments](https://developer.paddle.com/sdks/sandbox/)
