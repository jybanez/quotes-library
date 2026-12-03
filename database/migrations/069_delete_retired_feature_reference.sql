DROP PROCEDURE IF EXISTS quotes_admin_delete_feature_reference;
CREATE PROCEDURE quotes_admin_delete_feature_reference(
    IN actor BIGINT UNSIGNED, IN actor_version BIGINT UNSIGNED, IN item_key VARCHAR(48), IN expected_version INT UNSIGNED)
SQL SECURITY DEFINER
MODIFIES SQL DATA
BEGIN
    DECLARE active_admin BIGINT UNSIGNED DEFAULT NULL;
    DECLARE current_version INT UNSIGNED DEFAULT NULL;
    DECLARE reference_retired DATETIME(6) DEFAULT NULL;
    DECLARE EXIT HANDLER FOR 1451 SELECT 'referenced';

    SELECT id INTO active_admin FROM users WHERE id=actor AND active=TRUE
        AND role='administrator' AND access_version=actor_version FOR SHARE;
    IF active_admin IS NULL THEN
        SELECT 'forbidden';
    ELSE
        SELECT version,retired_at INTO current_version,reference_retired
            FROM commerce_feature_references WHERE reference_key=item_key FOR UPDATE;
        IF current_version IS NULL OR current_version<>expected_version THEN
            SELECT 'stale';
        ELSEIF reference_retired IS NULL THEN
            SELECT 'active';
        ELSEIF EXISTS (
            SELECT 1 FROM information_schema.referential_constraints
            WHERE unique_constraint_schema=DATABASE() AND referenced_table_name='commerce_feature_references'
                AND delete_rule NOT IN ('RESTRICT','NO ACTION')
        ) THEN
            SELECT 'reference_policy';
        ELSE
            DELETE FROM commerce_feature_references WHERE reference_key=item_key;
            SELECT 'deleted';
        END IF;
    END IF;
END;
