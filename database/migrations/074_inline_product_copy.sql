DROP PROCEDURE IF EXISTS quotes_admin_update_product_copy_field;
CREATE PROCEDURE quotes_admin_update_product_copy_field(
    IN actor BIGINT UNSIGNED, IN actor_version BIGINT UNSIGNED,
    IN product VARCHAR(48), IN copy_version BIGINT UNSIGNED,
    IN copy_field VARCHAR(8), IN copy_value VARCHAR(4000))
SQL SECURITY DEFINER
MODIFIES SQL DATA
BEGIN
    DECLARE active_admin BIGINT UNSIGNED DEFAULT NULL;
    SELECT id INTO active_admin FROM users WHERE id=actor AND active=TRUE
        AND role='administrator' AND access_version=actor_version FOR SHARE;
    IF active_admin IS NULL THEN
        SELECT 'forbidden';
    ELSEIF copy_value IS NULL
        OR (copy_field='summary' AND CHAR_LENGTH(copy_value)>360)
        OR NOT EXISTS (
            SELECT 1 FROM commerce_product_versions v JOIN commerce_products p ON p.code=v.product_code
            WHERE v.id=copy_version AND p.code=product AND p.kind IN ('subscription','addon')
        ) THEN
        SELECT 'stale';
    ELSEIF copy_field='summary' THEN
        INSERT INTO commerce_product_copy (version_id,summary) VALUES (copy_version,copy_value)
        ON DUPLICATE KEY UPDATE summary=copy_value;
        SELECT 'saved';
    ELSEIF copy_field='details' THEN
        INSERT INTO commerce_product_copy (version_id,details) VALUES (copy_version,copy_value)
        ON DUPLICATE KEY UPDATE details=copy_value;
        SELECT 'saved';
    ELSE
        SELECT 'stale';
    END IF;
END;
