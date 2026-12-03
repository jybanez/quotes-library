ALTER TABLE commerce_products ADD COLUMN sub_kind ENUM('storage','license') NULL,
    ADD CONSTRAINT commerce_products_sub_kind_addon CHECK (kind='addon' OR sub_kind IS NULL);

UPDATE commerce_products p
JOIN (
    SELECT v.product_code,
        CASE
            WHEN MIN(f.kind='storage')=1 THEN 'storage'
            WHEN MIN(f.kind='test_license' OR (f.kind='instruction' AND fixture.product_code IS NOT NULL))=1
                AND MAX(o.billing_interval IS NOT NULL)=0 THEN 'license'
        END AS inferred
    FROM commerce_variants v JOIN commerce_variant_fulfillment f ON f.variant_id=v.id
    JOIN commerce_offers o ON o.variant_id=v.id AND o.channel='billing'
    LEFT JOIN commerce_sandbox_catalog_fixtures fixture ON fixture.product_code=v.product_code
    GROUP BY v.product_code
) evidence ON evidence.product_code=p.code
SET p.sub_kind=evidence.inferred
WHERE p.kind='addon' AND p.sub_kind IS NULL AND evidence.inferred IS NOT NULL;

CREATE PROCEDURE quotes_admin_save_addon_subtype(
    IN actor BIGINT UNSIGNED, IN actor_version BIGINT UNSIGNED, IN product VARCHAR(48),
    IN draft_version BIGINT UNSIGNED, IN subtype VARCHAR(16))
SQL SECURITY DEFINER
MODIFIES SQL DATA
BEGIN
    DECLARE active_admin BIGINT UNSIGNED DEFAULT NULL;
    DECLARE stored_kind VARCHAR(16) DEFAULT NULL;
    DECLARE stored_subtype VARCHAR(16) DEFAULT NULL;
    SELECT id INTO active_admin FROM users WHERE id=actor AND active=TRUE
        AND role='administrator' AND access_version=actor_version FOR SHARE;
    IF active_admin IS NULL THEN
        SELECT 'forbidden';
    ELSE
        SELECT kind,sub_kind INTO stored_kind,stored_subtype FROM commerce_products WHERE code=product FOR UPDATE;
        IF stored_kind IS NULL OR stored_kind<>'addon' OR NOT (draft_version <=> (
            SELECT MAX(id) FROM commerce_product_versions WHERE product_code=product AND state='draft'
        )) THEN
            SELECT 'stale';
        ELSEIF subtype IS NULL OR subtype NOT IN ('storage','license') THEN
            SELECT 'invalid';
        ELSEIF NOT (stored_subtype <=> subtype) AND EXISTS (
            SELECT 1 FROM commerce_offers o JOIN commerce_variants v ON v.id=o.variant_id
            WHERE v.product_code=product AND o.channel='billing'
        ) THEN
            SELECT 'locked';
        ELSE
            UPDATE commerce_products SET sub_kind=subtype WHERE code=product;
            SELECT 'saved';
        END IF;
    END IF;
END;
