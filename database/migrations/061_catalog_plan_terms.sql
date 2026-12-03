CREATE TABLE IF NOT EXISTS commerce_plan_terms (
    source_version BIGINT UNSIGNED PRIMARY KEY,
    capabilities JSON NOT NULL,
    upgrade_to VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NULL
) ENGINE=InnoDB;

INSERT IGNORE INTO commerce_plan_terms (source_version,capabilities,upgrade_to)
SELECT v.source_version, CASE v.product_code
    WHEN 'plus' THEN JSON_ARRAY('collections','storage-addons')
    WHEN 'pro' THEN JSON_ARRAY('collections','quote-images','api-keys','storage-addons') ELSE JSON_ARRAY() END,
    IF(v.product_code='plus','pro',NULL)
FROM commerce_variants v JOIN commerce_variant_fulfillment f ON f.variant_id=v.id AND f.kind='plan';

ALTER TABLE paddle_sandbox_accounts MODIFY plan VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'free';
SET @quotes_has_plan_offer = EXISTS (
    SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE()
       AND table_name='paddle_sandbox_accounts' AND column_name='plan_offer_id'
);
SET @quotes_plan_offer_ddl = IF(@quotes_has_plan_offer, 'DO 0',
    'ALTER TABLE paddle_sandbox_accounts ADD COLUMN plan_offer_id BIGINT UNSIGNED NULL');
PREPARE quotes_plan_offer_columns FROM @quotes_plan_offer_ddl;
EXECUTE quotes_plan_offer_columns;
DEALLOCATE PREPARE quotes_plan_offer_columns;

UPDATE paddle_sandbox_accounts a
JOIN (
    SELECT v.product_code, f.capacity_gb, MIN(o.id) AS offer_id
    FROM commerce_offers o JOIN commerce_variants v ON v.id=o.variant_id
    JOIN commerce_variant_fulfillment f ON f.variant_id=v.id AND f.kind='plan'
    JOIN commerce_offer_mappings m ON m.offer_id=o.id AND m.provider='paddle' AND m.environment='sandbox'
    WHERE o.channel='billing'
    GROUP BY v.product_code,f.capacity_gb
) known ON known.product_code=a.plan AND known.capacity_gb=a.base_storage_gb
SET a.plan_offer_id=known.offer_id
WHERE a.plan_offer_id IS NULL AND a.subscription_status='active';

DROP PROCEDURE IF EXISTS quotes_admin_save_plan_terms;
CREATE PROCEDURE quotes_admin_save_plan_terms(
    IN actor BIGINT UNSIGNED, IN actor_version BIGINT UNSIGNED, IN version_id BIGINT UNSIGNED,
    IN terms JSON, IN upgrade VARCHAR(48))
SQL SECURITY DEFINER
MODIFIES SQL DATA
BEGIN
    DECLARE active_admin BIGINT UNSIGNED DEFAULT NULL;
    SELECT id INTO active_admin FROM users WHERE id=actor AND active=TRUE
        AND role='administrator' AND access_version=actor_version FOR SHARE;
    IF active_admin IS NULL THEN
        SELECT 'forbidden';
    ELSEIF NOT EXISTS (SELECT 1 FROM commerce_product_versions v JOIN commerce_products p ON p.code=v.product_code
          WHERE v.id=version_id AND v.state='draft' AND v.actor_id=actor AND p.kind='subscription')
        OR (upgrade IS NOT NULL AND NOT EXISTS (
          SELECT 1 FROM commerce_offers o JOIN commerce_variants v ON v.id=o.variant_id
          JOIN commerce_offer_mappings m ON m.offer_id=o.id
          JOIN commerce_variant_fulfillment f ON f.variant_id=v.id AND f.kind='plan'
          WHERE v.product_code=upgrade AND o.channel='billing' AND o.state='published' AND m.provider='paddle'
            AND m.environment='sandbox')) THEN
        SELECT 'invalid';
    ELSE
        INSERT INTO commerce_plan_terms (source_version,capabilities,upgrade_to) VALUES (version_id,terms,upgrade);
        SELECT 'saved';
    END IF;
END;

DROP PROCEDURE IF EXISTS quotes_admin_publish_sandbox_offer;
CREATE PROCEDURE quotes_admin_publish_sandbox_offer(
    IN actor BIGINT UNSIGNED, IN actor_version BIGINT UNSIGNED, IN product VARCHAR(48),
    IN product_version BIGINT UNSIGNED, IN product_id VARCHAR(96), IN price_id VARCHAR(96))
SQL SECURITY DEFINER
MODIFIES SQL DATA
BEGIN
    DECLARE active_admin BIGINT UNSIGNED DEFAULT NULL;
    DECLARE product_kind VARCHAR(16) DEFAULT NULL;
    DECLARE latest_version BIGINT UNSIGNED DEFAULT NULL;
    DECLARE created_variant BIGINT UNSIGNED;
    DECLARE created_offer BIGINT UNSIGNED;
    DECLARE previous_offer BIGINT UNSIGNED DEFAULT NULL;
    SELECT id INTO active_admin FROM users WHERE id=actor AND active=TRUE
        AND role='administrator' AND access_version=actor_version FOR SHARE;
    SELECT kind INTO product_kind FROM commerce_products WHERE code=product FOR UPDATE;
    SELECT MAX(id) INTO latest_version FROM commerce_product_versions WHERE product_code=product;
    IF active_admin IS NULL THEN
        SELECT 'forbidden';
    ELSEIF latest_version IS NULL OR latest_version <> product_version
        OR NOT (product_kind='addon' OR (product_kind='subscription' AND product<>'free'))
        OR NOT EXISTS (SELECT 1 FROM commerce_sandbox_sync WHERE version_id=product_version
            AND product_code=product AND status='pending' AND provider_product=product_id AND provider_price=price_id) THEN
        SELECT 'stale';
    ELSE
        SELECT MAX(o.id) INTO previous_offer FROM commerce_offers o JOIN commerce_variants v ON v.id=o.variant_id
            LEFT JOIN commerce_offer_mappings m ON m.offer_id=o.id AND m.provider='paddle' AND m.environment='sandbox'
            LEFT JOIN commerce_sandbox_display_plans d ON d.offer_id=o.id
            WHERE v.product_code=product AND o.channel='billing' AND o.state='published'
                AND (m.offer_id IS NOT NULL OR d.offer_id IS NOT NULL);
        INSERT INTO commerce_variants (product_code,source_version,label)
            SELECT product_code,id,label FROM commerce_product_versions WHERE id=product_version;
        SET created_variant=LAST_INSERT_ID();
        INSERT INTO commerce_variant_fulfillment (variant_id,kind,capacity_gb)
            SELECT created_variant,IF(product_kind='addon','storage','plan'),storage_gb
            FROM commerce_product_versions WHERE id=product_version;
        INSERT INTO commerce_offers (variant_id,channel,state,currency,amount_minor,billing_interval,billing_frequency)
            SELECT created_variant,'billing','published','USD',monthly_usd_cents,'month',1
            FROM commerce_product_versions WHERE id=product_version;
        SET created_offer=LAST_INSERT_ID();
        INSERT INTO commerce_offer_mappings (offer_id,provider,environment,provider_product,provider_price,verified_at)
            VALUES (created_offer,'paddle','sandbox',product_id,price_id,UTC_TIMESTAMP(6));

        IF product_kind='subscription' THEN
            INSERT IGNORE INTO commerce_plan_terms (source_version,capabilities,upgrade_to)
                SELECT product_version, COALESCE(t.capabilities,JSON_ARRAY()), t.upgrade_to
                FROM (SELECT 1) seed LEFT JOIN commerce_offers old ON old.id=previous_offer
                LEFT JOIN commerce_variants v ON v.id=old.variant_id
                LEFT JOIN commerce_plan_terms t ON t.source_version=v.source_version;
            IF EXISTS (SELECT 1 FROM commerce_plan_terms WHERE source_version=product_version
                       AND JSON_CONTAINS(capabilities,JSON_QUOTE('storage-addons'))) THEN
                INSERT INTO commerce_addon_eligibility
                    (addon_offer_id,parent_offer_id,attachment_scope,min_quantity,max_quantity)
                    SELECT addon_offer_id,created_offer,attachment_scope,min_quantity,max_quantity
                    FROM commerce_addon_eligibility WHERE parent_offer_id=previous_offer;
                IF NOT EXISTS (SELECT 1 FROM commerce_addon_eligibility WHERE parent_offer_id=created_offer) THEN
                    INSERT INTO commerce_addon_eligibility
                        (addon_offer_id,parent_offer_id,attachment_scope,min_quantity,max_quantity)
                        SELECT a.id,created_offer,'subscription',1,MIN(e.max_quantity)
                        FROM commerce_offers a JOIN commerce_variant_fulfillment af ON af.variant_id=a.variant_id
                        JOIN commerce_addon_eligibility e ON e.addon_offer_id=a.id
                        JOIN commerce_offer_mappings m ON m.offer_id=a.id AND m.provider='paddle' AND m.environment='sandbox'
                        WHERE a.channel='billing' AND a.state='published' AND af.kind='storage' GROUP BY a.id;
                END IF;
            END IF;
        ELSEIF previous_offer IS NOT NULL THEN
            INSERT INTO commerce_addon_eligibility
                (addon_offer_id,parent_offer_id,attachment_scope,min_quantity,max_quantity)
                SELECT created_offer,parent_offer_id,attachment_scope,min_quantity,max_quantity
                FROM commerce_addon_eligibility WHERE addon_offer_id=previous_offer;
        ELSE
            INSERT INTO commerce_addon_eligibility
                (addon_offer_id,parent_offer_id,attachment_scope,min_quantity,max_quantity)
                SELECT created_offer,o.id,'subscription',1,100 FROM commerce_offers o
                JOIN commerce_variants v ON v.id=o.variant_id
                JOIN commerce_variant_fulfillment f ON f.variant_id=v.id AND f.kind='plan'
                JOIN commerce_plan_terms t ON t.source_version=v.source_version
                JOIN commerce_offer_mappings m ON m.offer_id=o.id AND m.provider='paddle' AND m.environment='sandbox'
                WHERE o.channel='billing' AND JSON_CONTAINS(t.capabilities,JSON_QUOTE('storage-addons'));
        END IF;

        UPDATE commerce_offers SET state='retired' WHERE id=previous_offer;
        UPDATE commerce_sandbox_sync SET status='published',error_message=NULL WHERE version_id=product_version;
        SELECT 'published';
    END IF;
END;
