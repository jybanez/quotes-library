# Development rollout for Admin Product IDs

This rollout activates the completed #1523 Admin Products UI. The documented development target is `https://quotes.wizaya.com`, served from `C:\wamp64\www\quotes` with MySQL schema `wizaya_quotes` on `127.0.0.1`. The target was checked before rollout. Migration 080 was recorded, 081 and 082 were absent, and numeric relational reads were off.

## Apply only migration 081

1. Use the reviewed build containing the #1523 UI, `bin/migrate-catalog-product-ids.php`, and `database/migrations/081_catalog_product_ids.sql`. Keep the existing quote, catalog, and billing records. No reset is needed.
2. The Admin UI detects the 081 Product ID column. Existing catalog and billing relations continue to resolve through product codes.
3. From the development app directory, run this command with the existing database administrator environment if needed.

   ```powershell
   & 'C:/wamp64/bin/php/php8.3.28/php.exe' -d xdebug.mode=off bin/migrate-catalog-product-ids.php wizaya_quotes
   ```

   The dedicated entry point executes the single 081 file, checks that the number of products equals the number of unique IDs, and records that migration in `schema_migrations`. It uses the normal schema and catalog locks. Repeating the command verifies the same schema and IDs. Use this entry point for a migration-only run. The general runner also executes its quote-source backfill. The archived 082 migration is outside its discovery directory.

4. Verify that the ledger contains `081_catalog_product_ids.sql` and omits `082_catalog_product_references.php`. Verify that `commerce_products.id` exists and `commerce_variants.product_id` and `commerce_product_versions.product_id` remain absent. Restart the development PHP workers if needed to load the reviewed build and configuration.
5. In Admin Products, create one disposable Subscription and one disposable Storage Add-on without a manual code. Edit each, verify its ID stays stable and the Helper save confirmation appears, and open an existing code-based detail link such as `?section=admin-products&product=plus`. The detail must display the same numeric ID exposed by the catalog and emit a numeric edit link. Use Sandbox test records for this smoke check.

## Disposable verification

The dedicated command and its idempotent retry passed on disposable MySQL. The ledger contained 080 and 081, and the numeric relational columns were absent. The test hashed a synthetic quote row before and after the migration and browser smoke and found identical results.

Chrome at 1200 and 375 px passed Subscription and Storage Add-on create and edit, unchanged IDs after rename, Helper confirmation, targeted grid refresh, code-based Plus details, legacy search, and both assignment editors. The test used simulated Paddle provider responses.

## Development rollout result

The scoped runner applied 081 on the Wamp development target. The ledger records 080 and 081. All 22 catalog products have unique unsigned `BIGINT` auto-increment IDs. The 12 columns from 082 are absent and `product_id_reads` is off.

The ordered snapshot of all 2,928 quote rows matched before and after. Extended checksums matched across 45 protected tables, including offer and provider mappings, historical eligibility, and billing records. All original product fields and legacy aliases matched. The application database account read numeric catalog rows and resolved the original Plus and Extra Storage aliases to the same IDs. The rollout required no reset.

## Recovery and scope

If the UI rollout needs to be reverted, restore the previous compatible app build while retaining the 081 column, generated IDs, legacy aliases, and migration ledger entry. The 082 relational migration and its isolated checkout rehearsal are historical artifacts outside the approved 081-only scope.
