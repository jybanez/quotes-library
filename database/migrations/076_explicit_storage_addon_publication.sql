-- Preserve existing offer-level eligibility when publishing a replacement.
-- New assignments are managed separately by commerce_plan_addon_rules.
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
            INSERT INTO commerce_addon_eligibility
                (addon_offer_id,parent_offer_id,attachment_scope,min_quantity,max_quantity)
                SELECT addon_offer_id,created_offer,attachment_scope,min_quantity,max_quantity
                FROM commerce_addon_eligibility WHERE parent_offer_id=previous_offer;
        ELSEIF previous_offer IS NOT NULL THEN
            INSERT INTO commerce_addon_eligibility
                (addon_offer_id,parent_offer_id,attachment_scope,min_quantity,max_quantity)
                SELECT created_offer,parent_offer_id,attachment_scope,min_quantity,max_quantity
                FROM commerce_addon_eligibility WHERE addon_offer_id=previous_offer;
        END IF;

        UPDATE commerce_offers SET state='retired' WHERE id=previous_offer;
        UPDATE commerce_sandbox_sync SET status='published',error_message=NULL WHERE version_id=product_version;
        SELECT 'published';
    END IF;
END;
