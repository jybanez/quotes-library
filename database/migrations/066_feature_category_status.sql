ALTER TABLE commerce_feature_categories MODIFY display_order INT UNSIGNED NOT NULL;

DROP PROCEDURE IF EXISTS quotes_admin_save_feature_category;
CREATE PROCEDURE quotes_admin_save_feature_category(
    IN actor BIGINT UNSIGNED, IN actor_version BIGINT UNSIGNED, IN item_key VARCHAR(48),
    IN expected_version INT UNSIGNED, IN item_label VARCHAR(100), IN retire BOOLEAN)
SQL SECURITY DEFINER
MODIFIES SQL DATA
BEGIN
    DECLARE active_admin BIGINT UNSIGNED DEFAULT NULL;
    DECLARE current_version INT UNSIGNED DEFAULT NULL;
    DECLARE next_order BIGINT UNSIGNED DEFAULT 0;
    DECLARE candidate VARCHAR(48);
    DECLARE suffix INT UNSIGNED DEFAULT 1;
    DECLARE EXIT HANDLER FOR 1062 SELECT 'duplicate';

    SELECT id INTO active_admin FROM users WHERE id=actor AND active=TRUE
        AND role='administrator' AND access_version=actor_version FOR SHARE;
    IF active_admin IS NULL THEN
        SELECT 'forbidden';
    ELSEIF expected_version=0 THEN
        SELECT COALESCE(MAX(CASE WHEN retired_at IS NULL THEN display_order END),0)+1 INTO next_order
            FROM commerce_feature_categories FOR UPDATE;
        SET candidate=item_key;
        WHILE EXISTS (SELECT 1 FROM commerce_feature_categories WHERE category_key=candidate) DO
            SET suffix=suffix+1;
            SET candidate=CONCAT(TRIM(TRAILING '-' FROM LEFT(item_key,47-CHAR_LENGTH(suffix))),'-',suffix);
        END WHILE;
        INSERT INTO commerce_feature_categories (category_key,label,display_order,retired_at)
        VALUES (candidate,item_label,next_order,IF(retire,UTC_TIMESTAMP(6),NULL));
        SELECT 'saved';
    ELSE
        SELECT version INTO current_version
            FROM commerce_feature_categories WHERE category_key=item_key FOR UPDATE;
        IF current_version IS NULL OR current_version<>expected_version THEN
            SELECT 'stale';
        ELSEIF retire AND EXISTS (
            SELECT 1 FROM commerce_feature_references WHERE category_key=item_key AND retired_at IS NULL
        ) THEN
            SELECT 'in_use';
        ELSE
            UPDATE commerce_feature_categories SET label=item_label,version=version+1,
                retired_at=IF(retire,COALESCE(retired_at,UTC_TIMESTAMP(6)),NULL) WHERE category_key=item_key;
            SELECT 'saved';
        END IF;
    END IF;
END;
