DROP PROCEDURE IF EXISTS quotes_admin_reorder_features;
CREATE PROCEDURE quotes_admin_reorder_features(
    IN actor BIGINT UNSIGNED, IN actor_version BIGINT UNSIGNED, IN category VARCHAR(48),
    IN ordered_items JSON)
SQL SECURITY DEFINER
MODIFIES SQL DATA
BEGIN
    DECLARE active_admin BIGINT UNSIGNED DEFAULT NULL;
    DECLARE active_category VARCHAR(48) DEFAULT NULL;
    DECLARE entries INT;
    DECLARE distinct_keys INT;
    DECLARE active_rows INT;
    DECLARE matched_rows INT;

    SELECT id INTO active_admin FROM users WHERE id=actor AND active=TRUE
        AND role='administrator' AND access_version=actor_version FOR SHARE;
    SELECT COUNT(*),COUNT(DISTINCT item_key) INTO entries,distinct_keys
        FROM JSON_TABLE(ordered_items,'$[*]' COLUMNS (
            item_key VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin PATH '$.key'
        )) items;

    IF active_admin IS NULL THEN
        SELECT 'forbidden';
    ELSEIF entries=0 OR entries>65535 OR entries<>distinct_keys THEN
        SELECT 'invalid';
    ELSEIF category IS NULL THEN
        SELECT COUNT(*) INTO active_rows FROM commerce_feature_categories WHERE retired_at IS NULL FOR UPDATE;
        SELECT COUNT(*) INTO matched_rows FROM commerce_feature_categories c
            JOIN JSON_TABLE(ordered_items,'$[*]' COLUMNS (
                item_key VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin PATH '$.key',
                item_version INT UNSIGNED PATH '$.version'
            )) items ON c.category_key=items.item_key AND c.version=items.item_version
            WHERE c.retired_at IS NULL FOR UPDATE OF c;
        IF active_rows<>entries OR matched_rows<>entries THEN
            SELECT 'stale';
        ELSE
            UPDATE commerce_feature_categories c JOIN JSON_TABLE(ordered_items,'$[*]' COLUMNS (
                item_key VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin PATH '$.key',
                item_position FOR ORDINALITY
            )) items ON c.category_key=items.item_key
            SET c.display_order=items.item_position,c.version=c.version+1;
            SELECT 'saved';
        END IF;
    ELSE
        SELECT category_key INTO active_category FROM commerce_feature_categories
            WHERE category_key=category AND retired_at IS NULL FOR UPDATE;
        SELECT COUNT(*) INTO active_rows FROM commerce_feature_references
            WHERE category_key=category AND retired_at IS NULL FOR UPDATE;
        SELECT COUNT(*) INTO matched_rows FROM commerce_feature_references r
            JOIN JSON_TABLE(ordered_items,'$[*]' COLUMNS (
                item_key VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin PATH '$.key',
                item_version INT UNSIGNED PATH '$.version'
            )) items ON r.reference_key=items.item_key AND r.version=items.item_version
            WHERE r.category_key=category AND r.retired_at IS NULL FOR UPDATE OF r;
        IF active_category IS NULL OR active_rows<>entries OR matched_rows<>entries THEN
            SELECT 'stale';
        ELSE
            UPDATE commerce_feature_references r JOIN JSON_TABLE(ordered_items,'$[*]' COLUMNS (
                item_key VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin PATH '$.key',
                item_position FOR ORDINALITY
            )) items ON r.reference_key=items.item_key
            SET r.display_order=items.item_position,r.version=r.version+1;
            SELECT 'saved';
        END IF;
    END IF;
END;
