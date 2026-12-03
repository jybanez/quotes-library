CREATE TABLE IF NOT EXISTS commerce_variants (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_code VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    source_version BIGINT UNSIGNED NOT NULL,
    label VARCHAR(100) NOT NULL,
    UNIQUE (product_code, source_version),
    FOREIGN KEY (product_code) REFERENCES commerce_products(code)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS commerce_offers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    variant_id BIGINT UNSIGNED NOT NULL,
    channel ENUM('billing','marketplace') NOT NULL,
    state ENUM('published','retired') NOT NULL,
    currency CHAR(3) CHARACTER SET ascii NOT NULL,
    amount_minor BIGINT UNSIGNED NOT NULL,
    billing_interval ENUM('day','week','month','year') NULL,
    billing_frequency INT UNSIGNED NULL,
    FOREIGN KEY (variant_id) REFERENCES commerce_variants(id),
    INDEX (variant_id, channel),
    CHECK ((billing_interval IS NULL AND billing_frequency IS NULL)
        OR (billing_interval IS NOT NULL AND billing_frequency > 0))
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS commerce_offer_country_prices (
    offer_id BIGINT UNSIGNED NOT NULL,
    country CHAR(2) CHARACTER SET ascii NOT NULL,
    currency CHAR(3) CHARACTER SET ascii NOT NULL,
    amount_minor BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (offer_id, country),
    FOREIGN KEY (offer_id) REFERENCES commerce_offers(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS commerce_offer_mappings (
    offer_id BIGINT UNSIGNED NOT NULL,
    provider VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    environment VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    provider_product VARCHAR(96) CHARACTER SET ascii COLLATE ascii_bin NULL,
    provider_price VARCHAR(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    verified_at DATETIME(6) NULL,
    PRIMARY KEY (offer_id, provider, environment),
    UNIQUE (provider, environment, provider_price),
    FOREIGN KEY (offer_id) REFERENCES commerce_offers(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS commerce_variant_fulfillment (
    variant_id BIGINT UNSIGNED PRIMARY KEY,
    kind ENUM('plan','storage','inventory','instruction') NOT NULL,
    capacity_gb INT UNSIGNED NULL,
    inventory_sku VARCHAR(100) NULL,
    instruction VARCHAR(255) NULL,
    FOREIGN KEY (variant_id) REFERENCES commerce_variants(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS commerce_addon_eligibility (
    addon_offer_id BIGINT UNSIGNED NOT NULL,
    parent_offer_id BIGINT UNSIGNED NOT NULL,
    attachment_scope ENUM('subscription','merchandise_line') NOT NULL,
    min_quantity INT UNSIGNED NOT NULL,
    max_quantity INT UNSIGNED NOT NULL,
    PRIMARY KEY (addon_offer_id, parent_offer_id),
    FOREIGN KEY (addon_offer_id) REFERENCES commerce_offers(id),
    FOREIGN KEY (parent_offer_id) REFERENCES commerce_offers(id),
    CHECK (min_quantity > 0 AND max_quantity >= min_quantity AND addon_offer_id <> parent_offer_id)
) ENGINE=InnoDB;

INSERT IGNORE INTO commerce_variants (product_code, source_version, label)
SELECT product_code, v.id, v.label FROM commerce_product_versions v
WHERE v.id IN (SELECT MAX(id) FROM commerce_product_versions WHERE state='current' GROUP BY product_code)
  AND v.product_code IN ('free','plus','pro','extra_storage');

INSERT IGNORE INTO commerce_variant_fulfillment (variant_id, kind, capacity_gb)
SELECT v.id, IF(v.product_code='extra_storage','storage','plan'),
    IF(v.product_code='extra_storage',5,COALESCE(s.storage_gb, 0))
FROM commerce_variants v JOIN commerce_product_versions s ON s.id=v.source_version
WHERE v.product_code IN ('free','plus','pro','extra_storage');

INSERT INTO commerce_offers (variant_id, channel, state, currency, amount_minor, billing_interval, billing_frequency)
SELECT v.id,'billing','published','USD',
    CASE v.product_code WHEN 'plus' THEN 399 WHEN 'pro' THEN 999 WHEN 'extra_storage' THEN 250 ELSE 0 END,
    IF(v.product_code='free',NULL,'month'), IF(v.product_code='free',NULL,1)
FROM commerce_variants v WHERE v.product_code IN ('free','plus','pro','extra_storage')
    AND NOT EXISTS (SELECT 1 FROM commerce_offers o WHERE o.variant_id=v.id AND o.channel='billing');

INSERT IGNORE INTO commerce_offer_mappings (offer_id, provider, environment, provider_price)
SELECT o.id,'paddle','sandbox',
    CASE v.product_code WHEN 'plus' THEN 'pri_01m8mbteaes0nd658hnyengte2'
    WHEN 'pro' THEN 'pri_01m8mbtfz1a55adkh09ejv2e66' ELSE 'pri_01m8ps1hb0gmtejfavz577vd3e' END
FROM commerce_offers o JOIN commerce_variants v ON v.id=o.variant_id
WHERE o.channel='billing' AND v.product_code IN ('plus','pro','extra_storage');

INSERT IGNORE INTO commerce_addon_eligibility
    (addon_offer_id, parent_offer_id, attachment_scope, min_quantity, max_quantity)
SELECT addon.id, parent.id, 'subscription', 1, 100
FROM commerce_offers addon JOIN commerce_variants a ON a.id=addon.variant_id
CROSS JOIN commerce_offers parent JOIN commerce_variants p ON p.id=parent.variant_id
WHERE a.product_code='extra_storage' AND p.product_code IN ('plus','pro')
    AND addon.channel='billing' AND parent.channel='billing';

SET @quotes_commerce_backfill = NOT EXISTS (
    SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE()
        AND table_name='paddle_sandbox_accounts' AND column_name='storage_gb'
);
SET @quotes_commerce_ddl = IF(@quotes_commerce_backfill,
    'ALTER TABLE paddle_sandbox_accounts ADD COLUMN storage_gb INT UNSIGNED NOT NULL DEFAULT 0,
        ADD COLUMN catalog_reconciliation BOOLEAN NOT NULL DEFAULT FALSE',
    'DO 0');
PREPARE quotes_commerce_columns FROM @quotes_commerce_ddl;
EXECUTE quotes_commerce_columns;
DEALLOCATE PREPARE quotes_commerce_columns;
UPDATE paddle_sandbox_accounts SET storage_gb=storage_units*5 WHERE storage_gb=0 AND storage_units>0;

DROP PROCEDURE IF EXISTS quotes_admin_publish_storage;
CREATE PROCEDURE quotes_admin_publish_storage(
    IN actor BIGINT UNSIGNED, IN actor_version BIGINT UNSIGNED, IN product VARCHAR(48),
    IN product_version BIGINT UNSIGNED, IN provider_product_id VARCHAR(96), IN price_id VARCHAR(96),
    IN max_units INT UNSIGNED, IN plus_eligible BOOLEAN, IN pro_eligible BOOLEAN)
SQL SECURITY DEFINER
MODIFIES SQL DATA
BEGIN
    DECLARE active_admin BIGINT UNSIGNED DEFAULT NULL;
    DECLARE locked_kind VARCHAR(16) DEFAULT NULL;
    DECLARE version_id BIGINT UNSIGNED;
    DECLARE created_variant BIGINT UNSIGNED;
    DECLARE created_offer BIGINT UNSIGNED;
    SELECT id INTO active_admin FROM users WHERE id=actor AND active=TRUE
        AND role='administrator' AND access_version=actor_version FOR SHARE;
    SELECT kind INTO locked_kind FROM commerce_products WHERE code=product FOR UPDATE;
    SELECT MAX(id) INTO version_id FROM commerce_product_versions WHERE product_code=product;
    IF active_admin IS NULL THEN
        SELECT 'forbidden';
    ELSEIF locked_kind IS NULL OR locked_kind <> 'addon' OR version_id <> product_version
        OR product IN ('free','plus','pro','extra_storage') OR max_units NOT BETWEEN 1 AND 100
        OR (NOT plus_eligible AND NOT pro_eligible) THEN
        SELECT 'stale';
    ELSEIF EXISTS (SELECT 1 FROM commerce_variants WHERE product_code=product AND source_version=product_version)
        OR EXISTS (SELECT 1 FROM commerce_offer_mappings WHERE provider='paddle' AND environment='sandbox' AND provider_price=price_id) THEN
        SELECT 'duplicate';
    ELSE
        INSERT INTO commerce_variants (product_code, source_version, label)
            SELECT product_code, id, label FROM commerce_product_versions WHERE id=product_version AND state='draft';
        SET created_variant=LAST_INSERT_ID();
        INSERT INTO commerce_variant_fulfillment (variant_id, kind, capacity_gb)
            SELECT created_variant,'storage',storage_gb FROM commerce_product_versions WHERE id=product_version;
        INSERT INTO commerce_offers (variant_id, channel, state, currency, amount_minor, billing_interval, billing_frequency)
            SELECT created_variant,'billing','published','USD',monthly_usd_cents,'month',1 FROM commerce_product_versions WHERE id=product_version;
        SET created_offer=LAST_INSERT_ID();
        INSERT INTO commerce_offer_mappings (offer_id, provider, environment, provider_product, provider_price, verified_at)
            VALUES (created_offer,'paddle','sandbox',provider_product_id,price_id,UTC_TIMESTAMP(6));
        INSERT INTO commerce_addon_eligibility (addon_offer_id,parent_offer_id,attachment_scope,min_quantity,max_quantity)
            SELECT created_offer,o.id,'subscription',1,max_units FROM commerce_offers o
            JOIN commerce_variants v ON v.id=o.variant_id JOIN commerce_variant_fulfillment f ON f.variant_id=v.id
            WHERE f.kind='plan' AND o.channel='billing' AND o.state='published'
                AND ((plus_eligible AND v.product_code='plus') OR (pro_eligible AND v.product_code='pro'));
        UPDATE commerce_offers o JOIN commerce_variants v ON v.id=o.variant_id SET o.state='retired'
            WHERE v.product_code=product AND o.channel='billing' AND o.id<>created_offer;
        SELECT 'published';
    END IF;
END;
