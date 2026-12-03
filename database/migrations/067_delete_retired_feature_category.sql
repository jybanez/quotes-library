DROP PROCEDURE IF EXISTS quotes_admin_delete_feature_category;
CREATE PROCEDURE quotes_admin_delete_feature_category(
    IN actor BIGINT UNSIGNED, IN actor_version BIGINT UNSIGNED, IN item_key VARCHAR(48), IN expected_version INT UNSIGNED)
SQL SECURITY DEFINER
MODIFIES SQL DATA
BEGIN
    DECLARE active_admin BIGINT UNSIGNED DEFAULT NULL;
    DECLARE current_version INT UNSIGNED DEFAULT NULL;
    DECLARE category_retired DATETIME(6) DEFAULT NULL;
    DECLARE EXIT HANDLER FOR 1451 SELECT 'referenced';

    SELECT id INTO active_admin FROM users WHERE id=actor AND active=TRUE
        AND role='administrator' AND access_version=actor_version FOR SHARE;
    IF active_admin IS NULL THEN
        SELECT 'forbidden';
    ELSE
        SELECT version,retired_at INTO current_version,category_retired
            FROM commerce_feature_categories WHERE category_key=item_key FOR UPDATE;
        IF current_version IS NULL OR current_version<>expected_version THEN
            SELECT 'stale';
        ELSEIF category_retired IS NULL THEN
            SELECT 'active';
        ELSEIF EXISTS (SELECT 1 FROM commerce_feature_references WHERE category_key=item_key) THEN
            SELECT 'referenced';
        ELSE
            DELETE FROM commerce_feature_categories WHERE category_key=item_key;
            SELECT 'deleted';
        END IF;
    END IF;
END;
