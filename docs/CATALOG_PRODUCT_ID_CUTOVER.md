# Catalog Product ID cutover

**Archived rehearsal.** Task #1522 was narrowed to migration 081 and the generated-ID Admin Products UI. The 082 migration and manifest are retained under `database/rehearsals/product-id-relations/`. The remaining sections record the earlier trial and are preserved as historical evidence. Use the [081 rollout guide](CATALOG_PRODUCT_ID_DEVELOPMENT_ROLLOUT.md) for the supported application.

Tasks #1522 and #1523 use database-generated unsigned `BIGINT` product IDs. Admin URLs, row keys, and assignment payloads serialize the IDs as decimal strings. Migration 081 adds the unique identity. Migration 082 backfills numeric references and adds foreign keys and insert/update triggers so existing code-based writers populate the numeric columns. Set `product_id_reads` to `true` in the rehearsal application's database configuration to activate numeric relational reads. The default keeps code-based reads.

## Reference inventory and disposable backfill

The full compatibility rehearsal contained 17 products with 17 distinct IDs after migration. The table lists before and after row counts and the number of valid non-null references. Each row had zero unresolved aliases and zero mismatched numeric references. Legacy columns remain readable and writable for compatibility.

| Existing field | Numeric FK | Rows before / after | Alias references / numeric references |
| --- | --- | ---: | ---: |
| `commerce_product_versions.product_code` | `product_id` | 29 / 29 | 29 / 29 |
| `commerce_variants.product_code` | `product_id` | 21 / 21 | 21 / 21 |
| `commerce_sandbox_sync.product_code` | `product_id` | 8 / 8 | 8 / 8 |
| `commerce_plan_feature_references.product_code` | `product_id` | 1 / 1 | 1 / 1 |
| `commerce_plan_feature_versions.product_code` | `product_id` | 4 / 4 | 4 / 4 |
| `commerce_plan_addon_versions.product_code` | `product_id` | 3 / 3 | 3 / 3 |
| `commerce_plan_addon_retirement_versions.product_code` | `product_id` | 3 / 3 | 3 / 3 |
| `commerce_plan_addon_rules.plan_code` | `plan_product_id` | 4 / 4 | 4 / 4 |
| `commerce_plan_addon_rules.addon_code` | `addon_product_id` | 4 / 4 | 4 / 4 |
| `commerce_plan_terms.upgrade_to` | `upgrade_product_id` | 10 / 10 | 4 / 4 |
| `commerce_sandbox_catalog_fixtures.product_code` | `product_id` | 3 / 3 | 3 / 3 |
| `paddle_sandbox_accounts.plan` | `plan_product_id` | 5 / 5 | 5 / 5 |

- `commerce_products.code` remains a unique compatibility alias for old links and established code-based interfaces. Existing `free`, `plus`, `pro`, and `extra_storage` labels keep their business meaning. Configuration-backed plan aliases continue to resolve against the catalog. New records use a generated internal alias scoped to the administrator and create token for safe publication retries.
- `commerce_product_versions.id`, `commerce_variants.id`, `commerce_offers.id`, and `commerce_sandbox_sync.version_id` retain their existing version, variant, offer, and job identities. Product IDs are a distinct key.
- `commerce_plan_terms.source_version`, `commerce_sandbox_sync.preserve_plan_addons_from`, `commerce_sandbox_display_plans.offer_id`, `paddle_sandbox_accounts.plan_offer_id`, and add-on eligibility/history offer references already refer to a specific version or offer. They retain that meaning. Regional prices and offer presentation also keep their offer IDs.
- Paddle transaction, subscription, checkout reference, customer, event, product, and price identifiers retain their provider or checkout meaning. Provider mappings and webhook idempotency continue to use their existing identifiers. The disposable backfill comparison preserved the mapping, offer, historical eligibility, and recorded event rows byte for byte and kept the previously purchased quota.

## Rehearsal and cutover sequence

1. Keep the shared site and database outside rehearsal. Use disposable MySQL and a restricted HTTPS Sandbox checkout and webhook target. Confirm the Sandbox credential can read transactions, subscriptions, prices, and events, and confirm the target has its own private signing secret.
2. Take and restore a database backup in isolation. Record product counts and the identity and reference counts above, plus the offer, Paddle mapping, checkout, account, quota, and event snapshots. Check all legacy aliases resolve to a product before applying 082.
3. Apply 081 and 082 with catalog and billing writes paused. Verify exactly one unique ID per product. For each field in the archived `product-id-references.php` manifest, compare `COUNT(*)`, the count of non-null aliases and IDs, unresolved non-null aliases, and all code/ID mismatches using a null-safe comparison. Stop if either error count is nonzero or if timestamps, aliases, provider identifiers, or historical records change unexpectedly.
4. Exercise the legacy product-pricing procedure and the numeric Admin Products routes with the triggers active. Verify legacy links reach the same product. Use distinct create tokens for independent creates and reuse the same token for a retry after a provider failure. Save eligibility from both assignment editors. Recheck code/ID parity.
5. Set `product_id_reads` to `true` only after 082 completes and counts reconcile. Restart the test PHP workers to clear configuration caches. Verify numeric list and details reads, plan and add-on eligibility, pricing, offers, and installed entitlement and quota behavior.
6. Before shared rollout approval, use Paddle Sandbox test payments for an existing mapped plan and a newly created plan. For each, capture the checkout transaction, valid Paddle-signed delivered event and replay result, unchanged provider mapping, effective plan and capabilities, and storage quota. Use the isolated destination. Simulated provider responses and locally signed fixture events cover application behavior while this external verification is pending.
7. After approval, repeat steps 2–5 in the agreed maintenance window with an approved build and verified backup. Keep compatibility columns, triggers, and existing aliases. Observe real application health before reopening writes and the webhook queue.

## Read-path recovery

If numeric reads fail, set `product_id_reads` to `false` and restart PHP workers. Keep 081, 082, their triggers, and the generated IDs installed. Legacy reads must find products and assignments created while numeric reads were enabled. Compare the grid and both assignment editors and recheck entitlement, quota, and mapping snapshots. The disposable recovery drill exercised that rollback, wrote another product while legacy reads were active, re-enabled numeric reads, and found zero mismatches in all 12 reference columns. It also issued a code-only product write through the existing stored procedure and verified that numeric reads found it.

If 082 stops partway, leave numeric reads off. Find and resolve the failing alias or DDL step from the migration error, rerun 082 from the existing 081 schema, and recheck each reference before enabling numeric reads. 082 checks for existing columns, triggers, and constraints before creating them. Preserve any post-migration writes. A restore is reserved for corruption or failed recovery and must include a plan to reconcile newer catalog operations and replay missed provider events before reopening writes.

Paddle provider readback returned HTTP 200 for the current Plus and Pro prices and matched the expected price IDs, amounts, and cadences. Actual checkout and Paddle-delivered signed reconciliation are pending provisioning of the isolated target. The available key returned HTTP 403 on event history, notification settings, and checkout settings. The Sandbox operator can provision a destination and provide restricted access for event evidence. [Paddle API permissions](https://developer.paddle.com/api-reference/about/permissions/)
