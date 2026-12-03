CREATE PROCEDURE quotes_admin_publish_free_plan(
    IN actor BIGINT UNSIGNED, IN actor_version BIGINT UNSIGNED, IN product_version BIGINT UNSIGNED)
SQL SECURITY DEFINER
MODIFIES SQL DATA
BEGIN
    DECLARE active_admin BIGINT UNSIGNED DEFAULT NULL;
    DECLARE locked_code VARCHAR(48) DEFAULT NULL;
    DECLARE latest_version BIGINT UNSIGNED DEFAULT NULL;
    DECLARE created_variant BIGINT UNSIGNED;
    SELECT id INTO active_admin FROM users WHERE id=actor AND active=TRUE
        AND role='administrator' AND access_version=actor_version FOR SHARE;
    SELECT code INTO locked_code FROM commerce_products WHERE code='free' AND kind='subscription' FOR UPDATE;
    SELECT MAX(id) INTO latest_version FROM commerce_product_versions WHERE product_code='free';
    IF active_admin IS NULL THEN
        SELECT 'forbidden';
    ELSEIF locked_code IS NULL OR latest_version IS NULL OR latest_version <> product_version
        OR NOT EXISTS (SELECT 1 FROM commerce_product_versions WHERE id=product_version
            AND product_code='free' AND state='draft' AND actor_id=actor
            AND JSON_UNQUOTE(JSON_EXTRACT(pricing,'$.unit_price.amount'))='0'
            AND JSON_UNQUOTE(JSON_EXTRACT(pricing,'$.unit_price.currency_code'))='USD'
            AND JSON_LENGTH(JSON_EXTRACT(pricing,'$.unit_price_overrides'))=0) THEN
        SELECT 'stale';
    ELSE
        INSERT INTO commerce_variants (product_code,source_version,label)
            SELECT product_code,id,label FROM commerce_product_versions WHERE id=product_version;
        SET created_variant=LAST_INSERT_ID();
        INSERT INTO commerce_variant_fulfillment (variant_id,kind,capacity_gb)
            SELECT created_variant,'plan',storage_gb FROM commerce_product_versions WHERE id=product_version;
        UPDATE commerce_offers o JOIN commerce_variants v ON v.id=o.variant_id
            SET o.state='retired' WHERE v.product_code='free' AND o.channel='billing' AND o.state='published';
        INSERT INTO commerce_offers (variant_id,channel,state,currency,amount_minor)
            VALUES (created_variant,'billing','published','USD',0);
        UPDATE commerce_product_versions SET state='current' WHERE id=product_version;
        SELECT 'published';
    END IF;
END;
