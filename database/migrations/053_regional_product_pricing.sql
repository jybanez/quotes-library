ALTER TABLE commerce_product_versions ADD COLUMN pricing JSON NULL;

CREATE PROCEDURE quotes_admin_save_product_pricing(
    IN actor BIGINT UNSIGNED, IN actor_version BIGINT UNSIGNED, IN product VARCHAR(48),
    IN product_kind VARCHAR(16), IN expected_version BIGINT UNSIGNED, IN product_label VARCHAR(100),
    IN monthly_cents INT UNSIGNED, IN gb INT UNSIGNED, IN draft_pricing JSON)
    SQL SECURITY DEFINER
    MODIFIES SQL DATA
    BEGIN
        DECLARE actor_role VARCHAR(16) DEFAULT NULL;
        DECLARE saved_kind VARCHAR(16) DEFAULT NULL;
        DECLARE latest_version BIGINT UNSIGNED;
        SELECT role INTO actor_role FROM users WHERE id = actor AND active = TRUE AND access_version = actor_version FOR SHARE;
        IF actor_role IS NULL OR actor_role <> 'administrator' THEN
            SELECT 'forbidden';
        ELSE
            IF expected_version = 0 THEN
                INSERT IGNORE INTO commerce_products (code, kind) VALUES (product, product_kind);
            END IF;
            SELECT kind INTO saved_kind FROM commerce_products WHERE code = product FOR UPDATE;
            SELECT COALESCE(MAX(id), 0) INTO latest_version FROM commerce_product_versions WHERE product_code = product;
            IF saved_kind IS NULL OR latest_version <> expected_version OR product_kind <> saved_kind THEN
                SELECT 'stale';
            ELSE
                INSERT INTO commerce_product_versions (product_code, state, label, monthly_usd_cents, storage_gb, actor_id, pricing)
                    VALUES (product, 'draft', product_label, monthly_cents, gb, actor, draft_pricing);
                SELECT 'saved';
            END IF;
        END IF;
    END;
