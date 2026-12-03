CREATE TABLE IF NOT EXISTS commerce_feature_categories (
    category_key VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    label VARCHAR(100) NOT NULL,
    display_order SMALLINT UNSIGNED NOT NULL,
    version INT UNSIGNED NOT NULL DEFAULT 1,
    retired_at DATETIME(6) NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS commerce_feature_references (
    reference_key VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    category_key VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    label VARCHAR(160) NOT NULL,
    description VARCHAR(1000) NOT NULL DEFAULT '',
    capability VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin NULL,
    display_order SMALLINT UNSIGNED NOT NULL,
    version INT UNSIGNED NOT NULL DEFAULT 1,
    retired_at DATETIME(6) NULL,
    FOREIGN KEY (category_key) REFERENCES commerce_feature_categories(category_key),
    INDEX (category_key, retired_at, display_order, reference_key),
    CHECK (capability IS NULL OR capability IN ('collections','quote-images','api-keys'))
) ENGINE=InnoDB;

INSERT IGNORE INTO commerce_feature_categories (category_key,label,display_order) VALUES
    ('discover-engage','Discover and engage',10),
    ('collections','Collections',20),
    ('creator-developer','Creator and developer tools',30);

INSERT IGNORE INTO commerce_feature_references (reference_key,category_key,label,capability,display_order) VALUES
    ('browse-public-quotes','discover-engage','Browse public quotes and view details',NULL,10),
    ('react-share-quotes','discover-engage','React to quotes and share them',NULL,20),
    ('quote-reflections','discover-engage','Write, like, and reply to reflections',NULL,30),
    ('random-quote-slideshow','discover-engage','Random quote slideshow with music',NULL,40),
    ('publish-collections','collections','Create and publish collections','collections',10),
    ('collection-slideshows','collections','Collection slideshows with music','collections',20),
    ('branded-quote-cards','creator-developer','Branded quote cards with Download, Share & Copy','quote-images',10),
    ('api-access','creator-developer','API access','api-keys',20);

DROP PROCEDURE IF EXISTS quotes_admin_save_feature_category;
CREATE PROCEDURE quotes_admin_save_feature_category(
    IN actor BIGINT UNSIGNED, IN actor_version BIGINT UNSIGNED, IN item_key VARCHAR(48),
    IN expected_version INT UNSIGNED, IN item_label VARCHAR(100), IN item_order SMALLINT UNSIGNED, IN retire BOOLEAN)
SQL SECURITY DEFINER
MODIFIES SQL DATA
BEGIN
    DECLARE active_admin BIGINT UNSIGNED DEFAULT NULL;
    DECLARE current_version INT UNSIGNED DEFAULT NULL;
    DECLARE retired DATETIME(6) DEFAULT NULL;
    DECLARE EXIT HANDLER FOR 1062 SELECT 'duplicate';
    SELECT id INTO active_admin FROM users WHERE id=actor AND active=TRUE
        AND role='administrator' AND access_version=actor_version FOR SHARE;
    IF active_admin IS NULL THEN
        SELECT 'forbidden';
    ELSEIF expected_version=0 THEN
        INSERT INTO commerce_feature_categories (category_key,label,display_order) VALUES (item_key,item_label,item_order);
        SELECT 'saved';
    ELSE
        SELECT version,retired_at INTO current_version,retired
            FROM commerce_feature_categories WHERE category_key=item_key FOR UPDATE;
        IF current_version IS NULL OR current_version<>expected_version OR retired IS NOT NULL THEN
            SELECT 'stale';
        ELSEIF retire AND EXISTS (
            SELECT 1 FROM commerce_feature_references WHERE category_key=item_key AND retired_at IS NULL
        ) THEN
            SELECT 'in_use';
        ELSE
            UPDATE commerce_feature_categories SET label=item_label,display_order=item_order,
                version=version+1,retired_at=IF(retire,UTC_TIMESTAMP(6),NULL) WHERE category_key=item_key;
            SELECT 'saved';
        END IF;
    END IF;
END;

DROP PROCEDURE IF EXISTS quotes_admin_save_feature_reference;
CREATE PROCEDURE quotes_admin_save_feature_reference(
    IN actor BIGINT UNSIGNED, IN actor_version BIGINT UNSIGNED, IN item_key VARCHAR(48),
    IN expected_version INT UNSIGNED, IN item_label VARCHAR(160), IN item_description VARCHAR(1000),
    IN category VARCHAR(48), IN linked_capability VARCHAR(24), IN item_order SMALLINT UNSIGNED, IN retire BOOLEAN)
SQL SECURITY DEFINER
MODIFIES SQL DATA
BEGIN
    DECLARE active_admin BIGINT UNSIGNED DEFAULT NULL;
    DECLARE active_category VARCHAR(48) DEFAULT NULL;
    DECLARE EXIT HANDLER FOR 1062 SELECT 'duplicate';
    SELECT id INTO active_admin FROM users WHERE id=actor AND active=TRUE
        AND role='administrator' AND access_version=actor_version FOR SHARE;
    IF active_admin IS NULL THEN
        SELECT 'forbidden';
    ELSEIF linked_capability IS NOT NULL AND linked_capability NOT IN ('collections','quote-images','api-keys') THEN
        SELECT 'capability';
    ELSE
        SELECT category_key INTO active_category FROM commerce_feature_categories
            WHERE category_key=category AND retired_at IS NULL FOR SHARE;
        IF active_category IS NULL THEN
            SELECT 'category';
        ELSEIF expected_version=0 THEN
            INSERT INTO commerce_feature_references (reference_key,category_key,label,description,capability,display_order)
            VALUES (item_key,category,item_label,item_description,linked_capability,item_order);
            SELECT 'saved';
        ELSE
            UPDATE commerce_feature_references SET label=item_label,description=item_description,category_key=category,
                capability=linked_capability,display_order=item_order,version=version+1,retired_at=IF(retire,UTC_TIMESTAMP(6),NULL)
            WHERE reference_key=item_key AND version=expected_version AND retired_at IS NULL;
            SELECT IF(ROW_COUNT()=1,'saved','stale');
        END IF;
    END IF;
END;
