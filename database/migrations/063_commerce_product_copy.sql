CREATE TABLE IF NOT EXISTS commerce_product_copy (
    version_id BIGINT UNSIGNED PRIMARY KEY,
    caption VARCHAR(120) NOT NULL DEFAULT '',
    summary VARCHAR(360) NOT NULL DEFAULT '',
    details VARCHAR(4000) NOT NULL DEFAULT ''
) ENGINE=InnoDB;

INSERT IGNORE INTO commerce_product_copy (version_id, caption)
SELECT id, CASE product_code
    WHEN 'free' THEN 'For everyday inspiration'
    WHEN 'plus' THEN 'For a more personalized quote collection'
    WHEN 'pro' THEN 'For content creators and developers'
END
FROM commerce_product_versions
WHERE product_code IN ('free','plus','pro');

CREATE TABLE IF NOT EXISTS commerce_offer_presentation (
    offer_id BIGINT UNSIGNED NOT NULL,
    environment VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    version_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (offer_id, environment),
    FOREIGN KEY (offer_id) REFERENCES commerce_offers(id),
    FOREIGN KEY (version_id) REFERENCES commerce_product_copy(version_id)
) ENGINE=InnoDB;

DROP PROCEDURE IF EXISTS quotes_admin_save_product_copy;
CREATE PROCEDURE quotes_admin_save_product_copy(
    IN actor BIGINT UNSIGNED, IN actor_version BIGINT UNSIGNED, IN draft BIGINT UNSIGNED,
    IN copy_caption VARCHAR(120), IN copy_summary VARCHAR(360), IN copy_details VARCHAR(4000))
SQL SECURITY DEFINER
MODIFIES SQL DATA
BEGIN
    DECLARE active_admin BIGINT UNSIGNED DEFAULT NULL;
    SELECT id INTO active_admin FROM users WHERE id=actor AND active=TRUE
        AND role='administrator' AND access_version=actor_version FOR SHARE;
    IF active_admin IS NULL THEN
        SELECT 'forbidden';
    ELSEIF NOT EXISTS (
        SELECT 1 FROM commerce_product_versions v WHERE v.id=draft AND v.state='draft' AND v.actor_id=actor
    ) THEN
        SELECT 'stale';
    ELSE
        INSERT INTO commerce_product_copy (version_id,caption,summary,details)
        VALUES (draft,copy_caption,copy_summary,copy_details);
        SELECT 'saved';
    END IF;
END;

DROP PROCEDURE IF EXISTS quotes_admin_publish_product_copy;
CREATE PROCEDURE quotes_admin_publish_product_copy(
    IN actor BIGINT UNSIGNED, IN actor_version BIGINT UNSIGNED, IN offer BIGINT UNSIGNED, IN draft BIGINT UNSIGNED)
SQL SECURITY DEFINER
MODIFIES SQL DATA
BEGIN
    DECLARE active_admin BIGINT UNSIGNED DEFAULT NULL;
    SELECT id INTO active_admin FROM users WHERE id=actor AND active=TRUE
        AND role='administrator' AND access_version=actor_version FOR SHARE;
    IF active_admin IS NULL THEN
        SELECT 'forbidden';
    ELSEIF NOT EXISTS (
        SELECT 1 FROM commerce_offers o JOIN commerce_variants v ON v.id=o.variant_id
        JOIN commerce_product_versions dv ON dv.product_code=v.product_code
        JOIN commerce_product_copy c ON c.version_id=dv.id
        LEFT JOIN commerce_offer_mappings m ON m.offer_id=o.id AND m.provider='paddle' AND m.environment='sandbox'
        LEFT JOIN commerce_sandbox_display_plans d ON d.offer_id=o.id
        WHERE o.id=offer AND o.channel='billing' AND o.state='published' AND dv.id=draft
            AND (o.amount_minor=0 OR d.offer_id IS NOT NULL OR m.offer_id IS NOT NULL)
            AND NOT EXISTS (SELECT 1 FROM commerce_product_versions newer WHERE newer.product_code=v.product_code AND newer.id>draft)
    ) THEN
        SELECT 'stale';
    ELSE
        INSERT INTO commerce_offer_presentation (offer_id,environment,version_id)
        VALUES (offer,'sandbox',draft) AS incoming
        ON DUPLICATE KEY UPDATE version_id=incoming.version_id;
        SELECT 'saved';
    END IF;
END;
