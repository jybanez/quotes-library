CREATE TABLE IF NOT EXISTS commerce_sandbox_catalog_fixtures (
    product_code VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY
) ENGINE=InnoDB;

-- Withdraw the superseded isolated purchase proof while retaining its prior test records.
UPDATE commerce_offers o JOIN commerce_variant_fulfillment f ON f.variant_id=o.variant_id
    SET o.state='retired' WHERE f.kind='test_license' AND o.channel='billing' AND o.state='published';
DROP PROCEDURE IF EXISTS quotes_admin_publish_sandbox_license;
DROP PROCEDURE IF EXISTS quotes_admin_publish_sandbox_fixture;

CREATE PROCEDURE quotes_admin_publish_sandbox_fixture(
    IN actor BIGINT UNSIGNED, IN actor_version BIGINT UNSIGNED, IN product VARCHAR(48), IN product_version BIGINT UNSIGNED,
    IN product_id VARCHAR(96), IN price_id VARCHAR(96), IN amount BIGINT UNSIGNED)
SQL SECURITY DEFINER
MODIFIES SQL DATA
BEGIN
    DECLARE active_admin BIGINT UNSIGNED DEFAULT NULL;
    DECLARE stored_kind VARCHAR(16) DEFAULT NULL;
    DECLARE latest_version BIGINT UNSIGNED DEFAULT NULL;
    DECLARE created_variant BIGINT UNSIGNED;
    DECLARE created_offer BIGINT UNSIGNED;
    SELECT id INTO active_admin FROM users WHERE id=actor AND active=TRUE
        AND role='administrator' AND access_version=actor_version FOR SHARE;
    SELECT kind INTO stored_kind FROM commerce_products WHERE code=product FOR UPDATE;
    SELECT MAX(id) INTO latest_version FROM commerce_product_versions WHERE product_code=product;
    IF active_admin IS NULL THEN
        SELECT 'forbidden';
    ELSEIF latest_version IS NULL OR latest_version <> product_version OR stored_kind <> 'addon' OR amount < 1
        OR NOT EXISTS (SELECT 1 FROM commerce_sandbox_catalog_fixtures WHERE product_code=product)
        OR NOT EXISTS (SELECT 1 FROM commerce_product_versions WHERE id=product_version AND product_code=product
            AND state='draft' AND storage_gb IS NULL AND JSON_TYPE(JSON_EXTRACT(pricing,'$.billing_cycle'))='NULL'
            AND JSON_UNQUOTE(JSON_EXTRACT(pricing,'$.unit_price.currency_code'))='USD'
            AND JSON_UNQUOTE(JSON_EXTRACT(pricing,'$.unit_price.amount'))=CAST(amount AS CHAR)
            AND JSON_LENGTH(JSON_EXTRACT(pricing,'$.unit_price_overrides'))=0)
        OR NOT EXISTS (SELECT 1 FROM commerce_sandbox_sync WHERE version_id=product_version
            AND product_code=product AND status='pending'
            AND provider_product=product_id AND provider_price=price_id) THEN
        SELECT 'stale';
    ELSE
        INSERT INTO commerce_variants (product_code,source_version,label)
            SELECT product_code,id,label FROM commerce_product_versions WHERE id=product_version;
        SET created_variant=LAST_INSERT_ID();
        INSERT INTO commerce_variant_fulfillment (variant_id,kind)
            VALUES (created_variant,'instruction');
        INSERT INTO commerce_offers (variant_id,channel,state,currency,amount_minor)
            VALUES (created_variant,'billing','published','USD',amount);
        SET created_offer=LAST_INSERT_ID();
        INSERT INTO commerce_offer_mappings (offer_id,provider,environment,provider_product,provider_price,verified_at)
            VALUES (created_offer,'paddle','sandbox',product_id,price_id,UTC_TIMESTAMP(6));
        UPDATE commerce_offers o JOIN commerce_variants v ON v.id=o.variant_id SET o.state='retired'
            WHERE v.product_code=product AND o.channel='billing' AND o.id<>created_offer;
        UPDATE commerce_sandbox_sync SET status='published',error_message=NULL WHERE version_id=product_version;
        SELECT 'published';
    END IF;
END;
