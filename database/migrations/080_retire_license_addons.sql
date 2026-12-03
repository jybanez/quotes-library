-- Retire only identified License add-ons. Keep historical offers and purchase records.
DROP PROCEDURE IF EXISTS quotes_retire_license_addons_080;
CREATE PROCEDURE quotes_retire_license_addons_080()
SQL SECURITY DEFINER
MODIFIES SQL DATA
BEGIN
    DECLARE product_code VARCHAR(48);
    DECLARE finished BOOLEAN DEFAULT FALSE;
    DECLARE license_products CURSOR FOR SELECT code FROM commerce_products WHERE kind='addon' AND sub_kind='license' ORDER BY code;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET finished=TRUE;
    OPEN license_products;
    retire_license: LOOP
        FETCH license_products INTO product_code;
        IF finished THEN LEAVE retire_license; END IF;
        UPDATE commerce_products
        SET status='retired',status_version=status_version+1 WHERE code=product_code AND status<>'retired';
        CALL quotes_remove_retired_plan_addon_rules(product_code);
    END LOOP;
    CLOSE license_products;
END;
START TRANSACTION;
UPDATE commerce_products p
JOIN (
    SELECT v.product_code
    FROM commerce_variants v JOIN commerce_variant_fulfillment f ON f.variant_id=v.id
    JOIN commerce_offers o ON o.variant_id=v.id AND o.channel='billing'
    LEFT JOIN commerce_sandbox_catalog_fixtures fixture ON fixture.product_code=v.product_code
    GROUP BY v.product_code
    HAVING MIN(f.kind='test_license' OR (f.kind='instruction' AND fixture.product_code IS NOT NULL))=1
       AND MAX(o.billing_interval IS NOT NULL)=0
) evidence ON evidence.product_code=p.code
SET p.sub_kind='license'
WHERE p.kind='addon' AND p.sub_kind IS NULL;
CALL quotes_retire_license_addons_080();
COMMIT;
DROP PROCEDURE quotes_retire_license_addons_080;

ALTER TABLE commerce_products ADD CONSTRAINT commerce_products_retired_license
    CHECK (sub_kind IS NULL OR sub_kind<>'license' OR status='retired');

DROP PROCEDURE IF EXISTS quotes_admin_save_addon_subtype;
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
        ELSEIF subtype IS NULL OR subtype<>'storage' OR stored_subtype='license' THEN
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

DROP PROCEDURE IF EXISTS quotes_admin_save_product_status;
CREATE PROCEDURE quotes_admin_save_product_status(
    IN actor BIGINT UNSIGNED, IN actor_version BIGINT UNSIGNED, IN product VARCHAR(48),
    IN expected_version BIGINT UNSIGNED, IN previous_status VARCHAR(8), IN new_status VARCHAR(8))
SQL SECURITY DEFINER
MODIFIES SQL DATA
BEGIN
    DECLARE active_admin BIGINT UNSIGNED DEFAULT NULL;
    DECLARE locked_status VARCHAR(8) DEFAULT NULL;
    DECLARE locked_kind VARCHAR(16) DEFAULT NULL;
    DECLARE locked_subtype VARCHAR(16) DEFAULT NULL;
    DECLARE latest BIGINT UNSIGNED DEFAULT NULL;
    SELECT id INTO active_admin FROM users WHERE id=actor AND active=TRUE
        AND role='administrator' AND access_version=actor_version FOR SHARE;
    IF active_admin IS NULL THEN
        SELECT 'forbidden';
    ELSE
        SELECT status,kind,sub_kind INTO locked_status,locked_kind,locked_subtype FROM commerce_products WHERE code=product FOR UPDATE;
        SELECT MAX(id) INTO latest FROM commerce_product_versions WHERE product_code=product;
        IF locked_status IS NULL OR latest IS NULL OR NOT (locked_status <=> previous_status)
            OR NOT (latest <=> expected_version) THEN
            SELECT 'stale';
        ELSEIF locked_subtype='license' AND new_status<>'retired' THEN
            SELECT 'retired_license';
        ELSEIF new_status IS NULL OR new_status NOT IN ('active','inactive','retired') THEN
            SELECT 'invalid';
        ELSE
            UPDATE commerce_products SET status=new_status,status_version=status_version+(locked_status<>new_status) WHERE code=product;
            IF locked_kind='addon' AND new_status='retired' THEN
                CALL quotes_remove_retired_plan_addon_rules(product);
            END IF;
            SELECT 'saved';
        END IF;
    END IF;
END;
