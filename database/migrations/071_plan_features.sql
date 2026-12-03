CREATE TABLE commerce_plan_feature_versions (
    product_code VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    version INT UNSIGNED NOT NULL,
    storage_gb INT UNSIGNED NULL,
    saved_by BIGINT UNSIGNED NOT NULL,
    saved_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (product_code,version),
    FOREIGN KEY (product_code) REFERENCES commerce_products(code),
    FOREIGN KEY (saved_by) REFERENCES users(id),
    CHECK (storage_gb IS NULL OR storage_gb <= 1000000)
) ENGINE=InnoDB;

CREATE TABLE commerce_plan_feature_references (
    product_code VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    reference_key VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    PRIMARY KEY (product_code,reference_key),
    FOREIGN KEY (product_code) REFERENCES commerce_products(code),
    FOREIGN KEY (reference_key) REFERENCES commerce_feature_references(reference_key)
) ENGINE=InnoDB;

-- Preserve the four baseline entries and the capability-based comparison for existing real plans.
INSERT INTO commerce_plan_feature_references (product_code,reference_key)
SELECT p.code,r.reference_key
FROM commerce_products p
JOIN commerce_feature_references r ON r.reference_key IN
    ('browse-public-quotes','react-share-quotes','quote-reflections','random-quote-slideshow',
     'publish-collections','collection-slideshows','branded-quote-cards','api-access')
LEFT JOIN commerce_offers o ON o.id=(
    SELECT MAX(offer.id) FROM commerce_offers offer
    JOIN commerce_variants variant ON variant.id=offer.variant_id
    JOIN commerce_variant_fulfillment fulfillment ON fulfillment.variant_id=variant.id AND fulfillment.kind='plan'
    LEFT JOIN commerce_offer_mappings mapping ON mapping.offer_id=offer.id AND mapping.provider='paddle' AND mapping.environment='sandbox'
    WHERE variant.product_code=p.code AND offer.channel='billing' AND offer.state='published'
      AND (mapping.offer_id IS NOT NULL OR p.code='free')
)
LEFT JOIN commerce_variants v ON v.id=o.variant_id
LEFT JOIN commerce_plan_terms t ON t.source_version=COALESCE(v.source_version,(
    SELECT MAX(legacy.id) FROM commerce_product_versions legacy WHERE legacy.product_code=p.code AND legacy.state='current'
))
WHERE p.kind='subscription' AND (o.id IS NOT NULL OR EXISTS (
    SELECT 1 FROM commerce_product_versions legacy WHERE legacy.product_code=p.code AND legacy.state='current'
)) AND (r.reference_key IN ('browse-public-quotes','react-share-quotes','quote-reflections','random-quote-slideshow')
    OR JSON_CONTAINS(t.capabilities,JSON_QUOTE(CASE r.reference_key
        WHEN 'publish-collections' THEN 'collections' WHEN 'collection-slideshows' THEN 'collections'
        WHEN 'branded-quote-cards' THEN 'quote-images' WHEN 'api-access' THEN 'api-keys' END)));

ALTER TABLE paddle_sandbox_accounts
    ADD COLUMN checkout_storage_gb INT UNSIGNED NULL,
    ADD COLUMN change_storage_gb INT UNSIGNED NULL;

CREATE PROCEDURE quotes_admin_save_plan_features(
    IN actor BIGINT UNSIGNED, IN actor_version BIGINT UNSIGNED, IN plan_code VARCHAR(48),
    IN expected_version INT UNSIGNED, IN included_gb INT UNSIGNED, IN assigned JSON)
SQL SECURITY DEFINER
MODIFIES SQL DATA
BEGIN
    DECLARE active_admin BIGINT UNSIGNED DEFAULT NULL;
    DECLARE plan_kind VARCHAR(16) DEFAULT NULL;
    DECLARE current_version INT UNSIGNED;
    DECLARE current_storage INT UNSIGNED DEFAULT NULL;
    DECLARE valid_count INT UNSIGNED;
    DECLARE existing_count INT UNSIGNED;
    DECLARE overlap_count INT UNSIGNED;

    SELECT id INTO active_admin FROM users WHERE id=actor AND active=TRUE
        AND role='administrator' AND access_version=actor_version FOR SHARE;
    SELECT kind INTO plan_kind FROM commerce_products WHERE code=plan_code FOR UPDATE;
    SELECT COALESCE(MAX(version),0) INTO current_version FROM commerce_plan_feature_versions WHERE product_code=plan_code;
    IF active_admin IS NULL THEN
        SELECT 'forbidden';
    ELSEIF plan_kind IS NULL OR plan_kind<>'subscription' THEN
        SELECT 'not_found';
    ELSEIF expected_version IS NULL OR current_version<>expected_version OR current_version=4294967295 THEN
        SELECT 'stale';
    ELSEIF included_gb>1000000 OR assigned IS NULL OR JSON_TYPE(assigned)<>'ARRAY' THEN
        SELECT 'invalid';
    ELSE
        SELECT COUNT(DISTINCT r.reference_key) INTO valid_count
            FROM JSON_TABLE(assigned,'$[*]' COLUMNS (ref_key VARCHAR(48) PATH '$' ERROR ON ERROR)) j
            JOIN commerce_feature_references r ON r.reference_key=CONVERT(j.ref_key USING ascii) COLLATE ascii_bin
            JOIN commerce_feature_categories c ON c.category_key=r.category_key
            LEFT JOIN commerce_plan_feature_references a ON a.product_code=plan_code AND a.reference_key=r.reference_key
            WHERE (r.retired_at IS NULL AND c.retired_at IS NULL) OR a.reference_key IS NOT NULL
            FOR SHARE OF r, c;
        IF valid_count<>JSON_LENGTH(assigned) THEN
            SELECT 'unavailable';
        ELSE
            IF current_version<>0 THEN
                SELECT storage_gb INTO current_storage FROM commerce_plan_feature_versions
                    WHERE product_code=plan_code AND version=current_version;
            END IF;
            SELECT COUNT(*), COALESCE(SUM(JSON_CONTAINS(assigned,JSON_QUOTE(reference_key))),0)
                INTO existing_count,overlap_count FROM commerce_plan_feature_references WHERE product_code=plan_code;
            IF NOT (included_gb <=> current_storage) OR existing_count<>valid_count OR overlap_count<>valid_count THEN
                INSERT INTO commerce_plan_feature_versions (product_code,version,storage_gb,saved_by)
                    VALUES (plan_code,current_version+1,included_gb,actor);
                DELETE FROM commerce_plan_feature_references WHERE product_code=plan_code
                    AND NOT JSON_CONTAINS(assigned,JSON_QUOTE(reference_key));
                INSERT IGNORE INTO commerce_plan_feature_references (product_code,reference_key)
                    SELECT plan_code,r.reference_key
                    FROM JSON_TABLE(assigned,'$[*]' COLUMNS (ref_key VARCHAR(48) PATH '$' ERROR ON ERROR)) j
                    JOIN commerce_feature_references r ON r.reference_key=CONVERT(j.ref_key USING ascii) COLLATE ascii_bin;
            END IF;
            SELECT 'saved';
        END IF;
    END IF;
END;
