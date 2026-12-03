CREATE TABLE IF NOT EXISTS commerce_sandbox_display_plans (
    offer_id BIGINT UNSIGNED PRIMARY KEY,
    FOREIGN KEY (offer_id) REFERENCES commerce_offers(id)
) ENGINE=InnoDB;

DROP PROCEDURE IF EXISTS quotes_admin_sandbox_display_plan;
CREATE PROCEDURE quotes_admin_sandbox_display_plan(
    IN actor BIGINT UNSIGNED, IN actor_version BIGINT UNSIGNED, IN product VARCHAR(48),
    IN product_version BIGINT UNSIGNED, IN publication_action VARCHAR(12))
SQL SECURITY DEFINER
MODIFIES SQL DATA
BEGIN
    DECLARE active_admin BIGINT UNSIGNED DEFAULT NULL;
    DECLARE product_kind VARCHAR(16) DEFAULT NULL;
    DECLARE latest_version BIGINT UNSIGNED DEFAULT NULL;
    DECLARE published_offer BIGINT UNSIGNED DEFAULT NULL;
    DECLARE created_variant BIGINT UNSIGNED;
    DECLARE created_offer BIGINT UNSIGNED;

    SELECT id INTO active_admin FROM users WHERE id=actor AND active=TRUE
        AND role='administrator' AND access_version=actor_version FOR SHARE;
    SELECT kind INTO product_kind FROM commerce_products WHERE code=product FOR UPDATE;
    SELECT MAX(id) INTO latest_version FROM commerce_product_versions WHERE product_code=product;
    SELECT MAX(o.id) INTO published_offer FROM commerce_sandbox_display_plans d
        JOIN commerce_offers o ON o.id=d.offer_id JOIN commerce_variants v ON v.id=o.variant_id
        WHERE v.product_code=product AND o.state='published';

    IF active_admin IS NULL THEN
        SELECT 'forbidden';
    ELSEIF latest_version IS NULL OR latest_version <> product_version OR product_kind <> 'subscription'
        OR product IN ('free','plus','pro')
        OR EXISTS (SELECT 1 FROM commerce_sandbox_catalog_fixtures WHERE product_code=product)
        OR publication_action NOT IN ('publish','withdraw') THEN
        SELECT 'stale';
    ELSEIF publication_action='withdraw' THEN
        UPDATE commerce_offers SET state='retired' WHERE id=published_offer;
        SELECT 'withdrawn';
    ELSEIF NOT EXISTS (SELECT 1 FROM commerce_product_versions WHERE id=product_version AND state='draft'
        AND monthly_usd_cents>0 AND storage_gb=0
        AND JSON_UNQUOTE(JSON_EXTRACT(pricing,'$.unit_price.currency_code'))='USD'
        AND JSON_UNQUOTE(JSON_EXTRACT(pricing,'$.billing_cycle.interval'))='month'
        AND JSON_UNQUOTE(JSON_EXTRACT(pricing,'$.billing_cycle.frequency'))='1'
        AND JSON_LENGTH(JSON_EXTRACT(pricing,'$.unit_price_overrides'))=0) THEN
        SELECT 'invalid';
    ELSE
        INSERT INTO commerce_variants (product_code,source_version,label)
            SELECT product_code,id,label FROM commerce_product_versions WHERE id=product_version;
        SET created_variant=LAST_INSERT_ID();
        INSERT INTO commerce_variant_fulfillment (variant_id,kind)
            VALUES (created_variant,'instruction');
        INSERT INTO commerce_offers (variant_id,channel,state,currency,amount_minor,billing_interval,billing_frequency)
            SELECT created_variant,'billing','published','USD',monthly_usd_cents,'month',1
            FROM commerce_product_versions WHERE id=product_version;
        SET created_offer=LAST_INSERT_ID();
        INSERT INTO commerce_sandbox_display_plans (offer_id) VALUES (created_offer);
        UPDATE commerce_offers SET state='retired' WHERE id=published_offer;
        SELECT 'published';
    END IF;
END;
