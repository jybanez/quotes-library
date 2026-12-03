ALTER TABLE commerce_plan_addon_versions ADD COLUMN inherits_legacy BOOLEAN NOT NULL DEFAULT FALSE;
ALTER TABLE commerce_plan_addon_rules ADD COLUMN excluded BOOLEAN NOT NULL DEFAULT FALSE;
ALTER TABLE commerce_products ADD COLUMN status_version BIGINT UNSIGNED NOT NULL DEFAULT 0;

DROP PROCEDURE IF EXISTS quotes_admin_set_addon_plan;
CREATE PROCEDURE quotes_admin_set_addon_plan(
    IN actor BIGINT UNSIGNED, IN actor_version BIGINT UNSIGNED, IN target_plan VARCHAR(48),
    IN target_addon VARCHAR(48), IN expected_version INT UNSIGNED, IN assign_addon BOOLEAN,
    IN minimum_quantity INT UNSIGNED, IN maximum_quantity INT UNSIGNED)
SQL SECURITY DEFINER
MODIFIES SQL DATA
BEGIN
    DECLARE active_admin BIGINT UNSIGNED DEFAULT NULL;
    DECLARE plan_status VARCHAR(8) DEFAULT NULL;
    DECLARE addon_status VARCHAR(8) DEFAULT NULL;
    DECLARE saved_version INT UNSIGNED DEFAULT 0;
    DECLARE retirement_version INT UNSIGNED DEFAULT 0;
    DECLARE current_version INT UNSIGNED;
    DECLARE inherit_policy BOOLEAN DEFAULT TRUE;
    SELECT id INTO active_admin FROM users WHERE id=actor AND active=TRUE
        AND role='administrator' AND access_version=actor_version FOR SHARE;
    IF active_admin IS NULL THEN
        SELECT 'forbidden';
    ELSE
        SELECT status INTO plan_status FROM commerce_products WHERE code=target_plan AND kind='subscription' FOR UPDATE;
        SELECT status INTO addon_status FROM commerce_products WHERE code=target_addon AND kind='addon' FOR SHARE;
        SELECT version,inherits_legacy INTO saved_version,inherit_policy
            FROM commerce_plan_addon_versions WHERE product_code=target_plan FOR UPDATE;
        SELECT version INTO retirement_version FROM commerce_plan_addon_retirement_versions WHERE product_code=target_plan FOR UPDATE;
        SET current_version=GREATEST(saved_version,retirement_version);
        IF plan_status IS NULL OR addon_status IS NULL OR addon_status='retired' OR (assign_addon AND plan_status='retired')
            OR expected_version IS NULL OR expected_version<>current_version OR current_version=4294967295 THEN
            SELECT 'stale';
        ELSEIF assign_addon IS NULL OR minimum_quantity IS NULL OR maximum_quantity IS NULL
            OR minimum_quantity<1 OR maximum_quantity<minimum_quantity OR target_plan=target_addon THEN
            SELECT 'invalid';
        ELSE
            INSERT INTO commerce_plan_addon_versions (product_code,version,saved_by,inherits_legacy)
                VALUES (target_plan,current_version+1,actor,inherit_policy) AS incoming
                ON DUPLICATE KEY UPDATE version=incoming.version,saved_by=incoming.saved_by,saved_at=UTC_TIMESTAMP(6);
            IF assign_addon OR inherit_policy THEN
                INSERT INTO commerce_plan_addon_rules (plan_code,addon_code,min_quantity,max_quantity,excluded)
                    VALUES (target_plan,target_addon,minimum_quantity,maximum_quantity,NOT assign_addon) AS incoming
                    ON DUPLICATE KEY UPDATE excluded=incoming.excluded;
            ELSE
                DELETE FROM commerce_plan_addon_rules WHERE plan_code=target_plan AND addon_code=target_addon;
            END IF;
            SELECT 'saved';
        END IF;
    END IF;
END;

DROP PROCEDURE IF EXISTS quotes_remove_retired_plan_addon_rules;
CREATE PROCEDURE quotes_remove_retired_plan_addon_rules(IN target_addon VARCHAR(48))
SQL SECURITY DEFINER
MODIFIES SQL DATA
BEGIN
    INSERT INTO commerce_plan_addon_retirement_versions (product_code,version)
    SELECT affected.plan_code, GREATEST(COALESCE(saved.version,0),COALESCE(retirement.version,0))+1 AS next_version
    FROM (
        SELECT r.plan_code FROM commerce_plan_addon_rules r JOIN commerce_products a ON a.code=r.addon_code
        WHERE a.kind='addon' AND a.status='retired' AND (target_addon IS NULL OR a.code=target_addon)
        UNION DISTINCT
        SELECT parent.product_code FROM commerce_addon_eligibility e
        JOIN commerce_offers o ON o.id=e.addon_offer_id
        JOIN commerce_variants v ON v.id=o.variant_id
        JOIN commerce_products a ON a.code=v.product_code
        JOIN commerce_offers parent_offer ON parent_offer.id=e.parent_offer_id
        JOIN commerce_variants parent ON parent.id=parent_offer.variant_id
        JOIN commerce_products p ON p.code=parent.product_code
        LEFT JOIN commerce_plan_addon_versions explicit_policy ON explicit_policy.product_code=parent.product_code AND explicit_policy.inherits_legacy=FALSE
        WHERE e.attachment_scope='subscription' AND p.kind='subscription' AND explicit_policy.product_code IS NULL
            AND a.kind='addon' AND a.status='retired' AND (target_addon IS NULL OR a.code=target_addon)
    ) affected
    LEFT JOIN commerce_plan_addon_versions saved ON saved.product_code=affected.plan_code
    LEFT JOIN commerce_plan_addon_retirement_versions retirement ON retirement.product_code=affected.plan_code
    ON DUPLICATE KEY UPDATE version=GREATEST(COALESCE(saved.version,0),commerce_plan_addon_retirement_versions.version)+1;

    -- Keep the previous range available to webhook reconciliation and existing items.
    INSERT INTO commerce_subscription_addon_history (addon_offer_id,parent_offer_id,min_quantity,max_quantity)
    SELECT e.addon_offer_id,e.parent_offer_id,e.min_quantity,e.max_quantity
    FROM commerce_addon_eligibility e JOIN commerce_offers o ON o.id=e.addon_offer_id
    JOIN commerce_variants v ON v.id=o.variant_id JOIN commerce_products a ON a.code=v.product_code
    WHERE e.attachment_scope='subscription' AND a.kind='addon' AND a.status='retired'
        AND (target_addon IS NULL OR a.code=target_addon)
    ON DUPLICATE KEY UPDATE min_quantity=LEAST(commerce_subscription_addon_history.min_quantity,e.min_quantity),
        max_quantity=GREATEST(commerce_subscription_addon_history.max_quantity,e.max_quantity);

    DELETE e FROM commerce_addon_eligibility e JOIN commerce_offers o ON o.id=e.addon_offer_id
    JOIN commerce_variants v ON v.id=o.variant_id JOIN commerce_products a ON a.code=v.product_code
    WHERE e.attachment_scope='subscription' AND a.kind='addon' AND a.status='retired'
        AND (target_addon IS NULL OR a.code=target_addon);

    DELETE r FROM commerce_plan_addon_rules r JOIN commerce_products a ON a.code=r.addon_code
    WHERE a.kind='addon' AND a.status='retired' AND (target_addon IS NULL OR a.code=target_addon);
END;

DROP PROCEDURE IF EXISTS quotes_admin_save_plan_addons;
CREATE PROCEDURE quotes_admin_save_plan_addons(
    IN actor BIGINT UNSIGNED, IN actor_version BIGINT UNSIGNED, IN target_plan VARCHAR(48),
    IN expected_version INT UNSIGNED, IN selection JSON)
SQL SECURITY DEFINER
MODIFIES SQL DATA
BEGIN
    DECLARE active_admin BIGINT UNSIGNED DEFAULT NULL;
    DECLARE plan_kind VARCHAR(16) DEFAULT NULL;
    DECLARE current_version INT UNSIGNED DEFAULT 0;
    DECLARE saved_version INT UNSIGNED DEFAULT 0;
    DECLARE retirement_version INT UNSIGNED DEFAULT 0;
    DECLARE valid_count INT UNSIGNED;
    SELECT id INTO active_admin FROM users WHERE id=actor AND active=TRUE
        AND role='administrator' AND access_version=actor_version FOR SHARE;
    SELECT kind INTO plan_kind FROM commerce_products WHERE code=target_plan FOR UPDATE;
    SELECT version INTO saved_version FROM commerce_plan_addon_versions WHERE product_code=target_plan FOR UPDATE;
    SELECT version INTO retirement_version FROM commerce_plan_addon_retirement_versions WHERE product_code=target_plan FOR UPDATE;
    SET current_version=GREATEST(saved_version,retirement_version);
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
            WHERE p.kind='addon' AND p.status<>'retired' AND j.min_quantity>0 AND j.max_quantity>=j.min_quantity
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
                ON DUPLICATE KEY UPDATE version=incoming.version,saved_by=incoming.saved_by,saved_at=UTC_TIMESTAMP(6),inherits_legacy=FALSE;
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
    DECLARE latest BIGINT UNSIGNED DEFAULT NULL;
    SELECT id INTO active_admin FROM users WHERE id=actor AND active=TRUE
        AND role='administrator' AND access_version=actor_version FOR SHARE;
    IF active_admin IS NULL THEN
        SELECT 'forbidden';
    ELSE
        SELECT status,kind INTO locked_status,locked_kind FROM commerce_products WHERE code=product FOR UPDATE;
        SELECT MAX(id) INTO latest FROM commerce_product_versions WHERE product_code=product;
        IF locked_status IS NULL OR latest IS NULL OR NOT (locked_status <=> previous_status)
            OR NOT (latest <=> expected_version) THEN
            SELECT 'stale';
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
