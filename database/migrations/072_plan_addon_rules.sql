CREATE TABLE commerce_plan_addon_versions (
    product_code VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    version INT UNSIGNED NOT NULL,
    saved_by BIGINT UNSIGNED NOT NULL,
    saved_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    FOREIGN KEY (product_code) REFERENCES commerce_products(code),
    FOREIGN KEY (saved_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE commerce_plan_addon_rules (
    plan_code VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    addon_code VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    min_quantity INT UNSIGNED NOT NULL,
    max_quantity INT UNSIGNED NOT NULL,
    PRIMARY KEY (plan_code,addon_code),
    FOREIGN KEY (plan_code) REFERENCES commerce_plan_addon_versions(product_code),
    FOREIGN KEY (addon_code) REFERENCES commerce_products(code),
    CHECK (min_quantity > 0 AND max_quantity >= min_quantity AND plan_code <> addon_code)
) ENGINE=InnoDB;

CREATE TABLE commerce_subscription_addon_history (
    addon_offer_id BIGINT UNSIGNED NOT NULL,
    parent_offer_id BIGINT UNSIGNED NOT NULL,
    min_quantity INT UNSIGNED NOT NULL,
    max_quantity INT UNSIGNED NOT NULL,
    PRIMARY KEY (addon_offer_id,parent_offer_id),
    FOREIGN KEY (addon_offer_id) REFERENCES commerce_offers(id),
    FOREIGN KEY (parent_offer_id) REFERENCES commerce_offers(id),
    CHECK (min_quantity > 0 AND max_quantity >= min_quantity AND addon_offer_id <> parent_offer_id)
) ENGINE=InnoDB;

-- Plans inherit their existing offer rules until an administrator saves a selection.
-- An explicit empty selection has a version row and zero rule rows.
CREATE PROCEDURE quotes_admin_save_plan_addons(
    IN actor BIGINT UNSIGNED, IN actor_version BIGINT UNSIGNED, IN target_plan VARCHAR(48),
    IN expected_version INT UNSIGNED, IN selection JSON)
SQL SECURITY DEFINER
MODIFIES SQL DATA
BEGIN
    DECLARE active_admin BIGINT UNSIGNED DEFAULT NULL;
    DECLARE plan_kind VARCHAR(16) DEFAULT NULL;
    DECLARE current_version INT UNSIGNED DEFAULT 0;
    DECLARE valid_count INT UNSIGNED;
    SELECT id INTO active_admin FROM users WHERE id=actor AND active=TRUE
        AND role='administrator' AND access_version=actor_version FOR SHARE;
    SELECT kind INTO plan_kind FROM commerce_products WHERE code=target_plan FOR UPDATE;
    SELECT COALESCE(MAX(version),0) INTO current_version FROM commerce_plan_addon_versions WHERE product_code=target_plan;
    IF active_admin IS NULL THEN
        SELECT 'forbidden';
    ELSEIF plan_kind IS NULL OR plan_kind<>'subscription' THEN
        SELECT 'not_found';
    ELSEIF expected_version IS NULL OR current_version<>expected_version OR current_version=4294967295 THEN
        SELECT 'stale';
    ELSEIF selection IS NULL OR JSON_TYPE(selection)<>'ARRAY' THEN
        SELECT 'invalid';
    ELSE
        SELECT COUNT(DISTINCT p.code) INTO valid_count
            FROM JSON_TABLE(selection,'$[*]' COLUMNS (
                addon_code VARCHAR(48) PATH '$.code' ERROR ON EMPTY ERROR ON ERROR,
                min_quantity INT UNSIGNED PATH '$.minimum' ERROR ON EMPTY ERROR ON ERROR,
                max_quantity INT UNSIGNED PATH '$.maximum' ERROR ON EMPTY ERROR ON ERROR
            )) j JOIN commerce_products p ON p.code=CONVERT(j.addon_code USING ascii) COLLATE ascii_bin
            WHERE p.kind='addon' AND j.min_quantity>0 AND j.max_quantity>=j.min_quantity
                AND (NOT EXISTS (
                    SELECT 1 FROM commerce_variants v JOIN commerce_offers o ON o.variant_id=v.id
                    WHERE v.product_code=p.code AND o.channel='marketplace'
                ) OR EXISTS (
                    SELECT 1 FROM commerce_variants v JOIN commerce_offers o ON o.variant_id=v.id
                    WHERE v.product_code=p.code AND o.channel='billing'
                ))
            FOR SHARE OF p;
        IF valid_count<>JSON_LENGTH(selection) THEN
            SELECT 'invalid';
        ELSE
            INSERT INTO commerce_plan_addon_versions (product_code,version,saved_by)
                VALUES (target_plan,current_version+1,actor) AS incoming
                ON DUPLICATE KEY UPDATE version=incoming.version,saved_by=incoming.saved_by,saved_at=UTC_TIMESTAMP(6);
            DELETE FROM commerce_plan_addon_rules WHERE plan_code=target_plan;
            INSERT INTO commerce_plan_addon_rules (plan_code,addon_code,min_quantity,max_quantity)
                SELECT target_plan,p.code,j.min_quantity,j.max_quantity
                FROM JSON_TABLE(selection,'$[*]' COLUMNS (
                    addon_code VARCHAR(48) PATH '$.code',
                    min_quantity INT UNSIGNED PATH '$.minimum',
                    max_quantity INT UNSIGNED PATH '$.maximum'
                )) j JOIN commerce_products p ON p.code=CONVERT(j.addon_code USING ascii) COLLATE ascii_bin;
            SELECT 'saved';
        END IF;
    END IF;
END;
