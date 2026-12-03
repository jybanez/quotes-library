SET @quotes_has_fixture_visibility = EXISTS (
    SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE()
        AND table_name='commerce_sandbox_catalog_fixtures' AND column_name='show_on_sandbox_pricing'
);
SET @quotes_fixture_visibility_ddl = IF(@quotes_has_fixture_visibility, 'DO 0',
    'ALTER TABLE commerce_sandbox_catalog_fixtures ADD COLUMN show_on_sandbox_pricing BOOLEAN NOT NULL DEFAULT FALSE');
PREPARE quotes_fixture_visibility FROM @quotes_fixture_visibility_ddl;
EXECUTE quotes_fixture_visibility;
DEALLOCATE PREPARE quotes_fixture_visibility;

DROP PROCEDURE IF EXISTS quotes_admin_sandbox_fixture_visibility;
CREATE PROCEDURE quotes_admin_sandbox_fixture_visibility(
    IN actor BIGINT UNSIGNED, IN actor_version BIGINT UNSIGNED, IN product VARCHAR(48),
    IN product_version BIGINT UNSIGNED, IN show_offer BOOLEAN)
SQL SECURITY DEFINER
MODIFIES SQL DATA
BEGIN
    DECLARE active_admin BIGINT UNSIGNED DEFAULT NULL;
    DECLARE product_kind VARCHAR(16) DEFAULT NULL;
    DECLARE latest_version BIGINT UNSIGNED DEFAULT NULL;
    SELECT id INTO active_admin FROM users WHERE id=actor AND active=TRUE
        AND role='administrator' AND access_version=actor_version FOR SHARE;
    SELECT kind INTO product_kind FROM commerce_products WHERE code=product FOR UPDATE;
    SELECT MAX(id) INTO latest_version FROM commerce_product_versions WHERE product_code=product;

    IF active_admin IS NULL THEN
        SELECT 'forbidden';
    ELSEIF latest_version IS NULL OR latest_version <> product_version OR product_kind <> 'addon'
        OR NOT EXISTS (SELECT 1 FROM commerce_sandbox_catalog_fixtures WHERE product_code=product)
        OR (show_offer AND NOT EXISTS (
            SELECT 1 FROM commerce_offers o JOIN commerce_variants v ON v.id=o.variant_id
            JOIN commerce_variant_fulfillment f ON f.variant_id=v.id
            JOIN commerce_offer_mappings m ON m.offer_id=o.id
            WHERE v.product_code=product AND o.channel='billing' AND o.state='published'
                AND f.kind='instruction' AND o.currency='USD' AND o.amount_minor>0
                AND o.billing_interval IS NULL AND o.billing_frequency IS NULL
                AND m.provider='paddle' AND m.environment='sandbox' AND m.verified_at IS NOT NULL)) THEN
        SELECT 'stale';
    ELSE
        UPDATE commerce_sandbox_catalog_fixtures SET show_on_sandbox_pricing=show_offer WHERE product_code=product;
        SELECT 'saved';
    END IF;
END;
