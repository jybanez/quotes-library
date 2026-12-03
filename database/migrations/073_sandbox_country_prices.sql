ALTER TABLE paddle_sandbox_accounts
    ADD COLUMN checkout_country CHAR(2) CHARACTER SET ascii NULL,
    ADD COLUMN checkout_currency CHAR(3) CHARACTER SET ascii NULL;

CREATE PROCEDURE quotes_admin_publish_sandbox_country_prices(
    IN actor BIGINT UNSIGNED, IN actor_version BIGINT UNSIGNED, IN product_version BIGINT UNSIGNED)
SQL SECURITY DEFINER
MODIFIES SQL DATA
BEGIN
    DECLARE active_admin BIGINT UNSIGNED DEFAULT NULL;
    DECLARE target_offer BIGINT UNSIGNED DEFAULT NULL;
    DECLARE pricing JSON;
    SELECT id INTO active_admin FROM users WHERE id=actor AND active=TRUE AND role='administrator'
        AND access_version=actor_version FOR SHARE;
    IF active_admin IS NULL THEN
        SELECT 'forbidden';
    ELSE
        SELECT o.id,v.pricing INTO target_offer,pricing FROM commerce_product_versions v
            JOIN commerce_sandbox_sync sync ON sync.version_id=v.id AND sync.status='published'
            JOIN commerce_variants cv ON cv.source_version=v.id AND cv.product_code=v.product_code
            JOIN commerce_variant_fulfillment f ON f.variant_id=cv.id AND f.kind IN ('plan','storage')
            JOIN commerce_offers o ON o.variant_id=cv.id AND o.channel='billing' AND o.state='published'
            JOIN commerce_offer_mappings m ON m.offer_id=o.id AND m.provider='paddle' AND m.environment='sandbox'
                AND m.provider_price=sync.provider_price AND m.verified_at IS NOT NULL
            WHERE v.id=product_version AND v.product_code=sync.product_code;
        IF target_offer IS NULL THEN
            SELECT 'stale';
        ELSE
            INSERT INTO commerce_offer_country_prices (offer_id,country,currency,amount_minor)
            SELECT target_offer,j.country,j.currency,j.amount_minor
            FROM JSON_TABLE(pricing,'$.unit_price_overrides[*]' COLUMNS (
                currency CHAR(3) PATH '$.unit_price.currency_code' ERROR ON EMPTY ERROR ON ERROR,
                amount_minor BIGINT UNSIGNED PATH '$.unit_price.amount' ERROR ON EMPTY ERROR ON ERROR,
                NESTED PATH '$.country_codes[*]' COLUMNS (country CHAR(2) PATH '$' ERROR ON ERROR)
            )) j;
            SELECT 'published';
        END IF;
    END IF;
END;
