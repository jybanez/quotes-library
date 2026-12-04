CREATE TABLE IF NOT EXISTS commerce_product_order (
    product_id BIGINT UNSIGNED PRIMARY KEY,
    position BIGINT UNSIGNED NOT NULL,
    FOREIGN KEY (product_id) REFERENCES commerce_products(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS commerce_product_order_revisions (
    kind ENUM('subscription', 'addon') PRIMARY KEY,
    revision BIGINT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB;

INSERT IGNORE INTO commerce_product_order_revisions (kind) VALUES ('subscription'), ('addon');

DROP PROCEDURE IF EXISTS quotes_admin_reorder_products;
CREATE PROCEDURE quotes_admin_reorder_products(
    IN actor BIGINT UNSIGNED, IN actor_version BIGINT UNSIGNED, IN product_kind VARCHAR(16),
    IN expected_revision BIGINT UNSIGNED, IN ordered_ids JSON)
SQL SECURITY DEFINER
MODIFIES SQL DATA
BEGIN
    DECLARE active_admin BIGINT UNSIGNED DEFAULT NULL;
    DECLARE live_revision BIGINT UNSIGNED DEFAULT NULL;
    DECLARE matched_products INT;
    DECLARE entries INT;

    SELECT id INTO active_admin FROM users WHERE id=actor AND active=TRUE
        AND role='administrator' AND access_version=actor_version FOR SHARE;
    SET entries = JSON_LENGTH(ordered_ids);
    IF active_admin IS NULL THEN
        SELECT 'forbidden' AS result;
    ELSEIF product_kind NOT IN ('subscription', 'addon') OR JSON_TYPE(ordered_ids)<>'ARRAY'
        OR entries<2 OR entries>65535 THEN
        SELECT 'invalid' AS result;
    ELSE
        SELECT revision INTO live_revision FROM commerce_product_order_revisions
            WHERE kind=product_kind FOR UPDATE;
        SELECT COUNT(DISTINCT p.id) INTO matched_products
            FROM JSON_TABLE(ordered_ids,'$[*]' COLUMNS (id BIGINT UNSIGNED PATH '$' ERROR ON ERROR)) requested
            JOIN commerce_products p ON p.id=requested.id AND p.kind=product_kind;
        IF NOT (live_revision <=> expected_revision) THEN
            SELECT 'stale' AS result;
        ELSEIF matched_products<>entries THEN
            SELECT 'invalid' AS result;
        ELSE
            -- Assign the requested products only to the positions they already occupy as a group.
            INSERT INTO commerce_product_order (product_id, position)
            SELECT requested.id, slots.position
            FROM JSON_TABLE(ordered_ids,'$[*]' COLUMNS (
                ordinal FOR ORDINALITY, id BIGINT UNSIGNED PATH '$' ERROR ON ERROR
            )) requested
            JOIN (
                SELECT COALESCE(saved.position, p.id) AS position,
                    ROW_NUMBER() OVER (ORDER BY COALESCE(saved.position, p.id)) AS ordinal
                FROM JSON_TABLE(ordered_ids,'$[*]' COLUMNS (id BIGINT UNSIGNED PATH '$' ERROR ON ERROR)) selected
                JOIN commerce_products p ON p.id=selected.id
                LEFT JOIN commerce_product_order saved ON saved.product_id=p.id
            ) slots ON slots.ordinal=requested.ordinal
            ON DUPLICATE KEY UPDATE position=slots.position;

            UPDATE commerce_product_order_revisions SET revision=revision+1 WHERE kind=product_kind;
            SELECT 'saved' AS result, CAST(live_revision+1 AS CHAR) AS revision;
        END IF;
    END IF;
END;
