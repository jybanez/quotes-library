SET @quotes_product_status_ddl = IF(EXISTS (
    SELECT 1 FROM information_schema.columns
    WHERE table_schema=DATABASE() AND table_name='commerce_products' AND column_name='status'
), 'DO 0', 'ALTER TABLE commerce_products ADD COLUMN status ENUM(''active'',''inactive'',''retired'') NULL');
PREPARE quotes_product_status_column FROM @quotes_product_status_ddl;
EXECUTE quotes_product_status_column;
DEALLOCATE PREPARE quotes_product_status_column;

UPDATE commerce_products p SET status = CASE
    WHEN EXISTS (
        SELECT 1 FROM commerce_variants v
        JOIN commerce_offers o ON o.variant_id=v.id AND o.channel='billing' AND o.state='published'
        JOIN commerce_variant_fulfillment f ON f.variant_id=v.id
        LEFT JOIN commerce_offer_mappings m ON m.offer_id=o.id AND m.provider='paddle' AND m.environment='sandbox'
        LEFT JOIN commerce_sandbox_display_plans d ON d.offer_id=o.id
        LEFT JOIN commerce_sandbox_catalog_fixtures t ON t.product_code=v.product_code
        WHERE v.product_code=p.code AND (
            (f.kind='plan' AND (m.offer_id IS NOT NULL OR o.amount_minor=0))
            OR (f.kind='storage' AND m.offer_id IS NOT NULL)
            OR d.offer_id IS NOT NULL
            OR (f.kind='instruction' AND t.show_on_sandbox_pricing AND m.verified_at IS NOT NULL)
        )
    ) THEN 'active'
    WHEN EXISTS (
        SELECT 1 FROM commerce_variants v
        JOIN commerce_offers o ON o.variant_id=v.id AND o.channel='billing' AND o.state='retired'
        JOIN commerce_offer_mappings m ON m.offer_id=o.id AND m.provider='paddle' AND m.environment='sandbox'
        WHERE v.product_code=p.code
    ) AND NOT EXISTS (
        SELECT 1 FROM commerce_variants v JOIN commerce_offers o
            ON o.variant_id=v.id AND o.channel='billing' AND o.state='published'
        WHERE v.product_code=p.code
    ) THEN 'retired'
    ELSE 'inactive'
END WHERE p.status IS NULL;

ALTER TABLE commerce_products MODIFY COLUMN status ENUM('active','inactive','retired') NOT NULL DEFAULT 'inactive';

DROP PROCEDURE IF EXISTS quotes_admin_save_product_status;
CREATE PROCEDURE quotes_admin_save_product_status(
    IN actor BIGINT UNSIGNED, IN actor_version BIGINT UNSIGNED, IN product VARCHAR(48),
    IN expected_version BIGINT UNSIGNED, IN previous_status VARCHAR(8), IN new_status VARCHAR(8))
SQL SECURITY DEFINER
MODIFIES SQL DATA
BEGIN
    DECLARE active_admin BIGINT UNSIGNED DEFAULT NULL;
    DECLARE locked_status VARCHAR(8) DEFAULT NULL;
    DECLARE latest BIGINT UNSIGNED DEFAULT NULL;
    SELECT id INTO active_admin FROM users WHERE id=actor AND active=TRUE
        AND role='administrator' AND access_version=actor_version FOR SHARE;
    IF active_admin IS NULL THEN
        SELECT 'forbidden';
    ELSE
        SELECT status INTO locked_status FROM commerce_products WHERE code=product FOR UPDATE;
        SELECT MAX(id) INTO latest FROM commerce_product_versions WHERE product_code=product;
        IF locked_status IS NULL OR latest IS NULL OR NOT (locked_status <=> previous_status)
            OR NOT (latest <=> expected_version) THEN
            SELECT 'stale';
        ELSEIF new_status IS NULL OR new_status NOT IN ('active','inactive','retired') THEN
            SELECT 'invalid';
        ELSE
            UPDATE commerce_products SET status=new_status WHERE code=product;
            SELECT 'saved';
        END IF;
    END IF;
END;
