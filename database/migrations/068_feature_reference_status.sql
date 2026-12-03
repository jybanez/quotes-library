ALTER TABLE commerce_feature_references MODIFY display_order INT UNSIGNED NOT NULL;

DROP PROCEDURE IF EXISTS quotes_admin_save_feature_reference;
CREATE PROCEDURE quotes_admin_save_feature_reference(
    IN actor BIGINT UNSIGNED, IN actor_version BIGINT UNSIGNED, IN item_key VARCHAR(48),
    IN expected_version INT UNSIGNED, IN item_label VARCHAR(160), IN item_description VARCHAR(1000),
    IN category VARCHAR(48), IN linked_capability VARCHAR(24), IN retire BOOLEAN)
SQL SECURITY DEFINER
MODIFIES SQL DATA
save_reference: BEGIN
    DECLARE active_admin BIGINT UNSIGNED DEFAULT NULL;
    DECLARE destination VARCHAR(48) DEFAULT NULL;
    DECLARE destination_retired DATETIME(6) DEFAULT NULL;
    DECLARE previous_category VARCHAR(48) DEFAULT NULL;
    DECLARE previous_retired DATETIME(6) DEFAULT NULL;
    DECLARE current_version INT UNSIGNED DEFAULT NULL;
    DECLARE current_order INT UNSIGNED DEFAULT NULL;
    DECLARE next_order BIGINT UNSIGNED;
    DECLARE candidate VARCHAR(48);
    DECLARE suffix INT UNSIGNED DEFAULT 1;
    DECLARE duplicate_key BOOLEAN DEFAULT FALSE;

    SELECT id INTO active_admin FROM users WHERE id=actor AND active=TRUE
        AND role='administrator' AND access_version=actor_version FOR SHARE;
    IF active_admin IS NULL THEN
        SELECT 'forbidden';
        LEAVE save_reference;
    END IF;
    IF linked_capability IS NOT NULL AND linked_capability NOT IN ('collections','quote-images','api-keys') THEN
        SELECT 'capability';
        LEAVE save_reference;
    END IF;

    SELECT category_key,retired_at INTO destination,destination_retired
        FROM commerce_feature_categories WHERE category_key=category FOR UPDATE;
    IF expected_version<>0 THEN
        SELECT category_key,retired_at,version,display_order
            INTO previous_category,previous_retired,current_version,current_order
            FROM commerce_feature_references WHERE reference_key=item_key FOR UPDATE;
        IF current_version IS NULL OR current_version<>expected_version THEN
            SELECT 'stale';
            LEAVE save_reference;
        END IF;
    END IF;
    IF destination IS NULL OR (destination_retired IS NOT NULL AND NOT (
        retire AND previous_retired IS NOT NULL AND previous_category <=> category
    )) THEN
        SELECT 'category';
        LEAVE save_reference;
    END IF;

    SET next_order=current_order;
    IF expected_version=0 OR previous_category<>category THEN
        SELECT COALESCE(MAX(display_order),0)+1 INTO next_order
            FROM commerce_feature_references WHERE category_key=category AND (retired_at IS NOT NULL)=retire;
    END IF;
    IF expected_version=0 THEN
        SET candidate=item_key;
        insert_reference: LOOP
            SET duplicate_key=FALSE;
            BEGIN
                DECLARE CONTINUE HANDLER FOR 1062 SET duplicate_key=TRUE;
                INSERT INTO commerce_feature_references (reference_key,category_key,label,description,capability,display_order,retired_at)
                    VALUES (candidate,category,item_label,item_description,linked_capability,next_order,IF(retire,UTC_TIMESTAMP(6),NULL));
            END;
            IF NOT duplicate_key THEN
                LEAVE insert_reference;
            END IF;
            SET suffix=suffix+1;
            SET candidate=CONCAT(TRIM(TRAILING '-' FROM LEFT(item_key,47-CHAR_LENGTH(suffix))),'-',suffix);
        END LOOP;
    ELSE
        UPDATE commerce_feature_references SET label=item_label,description=item_description,category_key=category,
            capability=linked_capability,display_order=next_order,version=version+1,
            retired_at=IF(retire,COALESCE(retired_at,UTC_TIMESTAMP(6)),NULL)
            WHERE reference_key=item_key;
    END IF;
    SELECT 'saved';
END;
