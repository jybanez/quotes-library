ALTER TABLE commerce_sandbox_sync ADD COLUMN preserve_plan_addons_from BIGINT UNSIGNED NULL;

CREATE PROCEDURE quotes_admin_preserve_plan_publication_data(
    IN actor BIGINT UNSIGNED, IN actor_version BIGINT UNSIGNED, IN target_version BIGINT UNSIGNED)
SQL SECURITY DEFINER
MODIFIES SQL DATA
BEGIN
    DECLARE active_admin BIGINT UNSIGNED DEFAULT NULL;
    DECLARE old_offer BIGINT UNSIGNED DEFAULT NULL;
    DECLARE new_offer BIGINT UNSIGNED DEFAULT NULL;
    SELECT id INTO active_admin FROM users WHERE id=actor AND active=TRUE
        AND role='administrator' AND access_version=actor_version FOR SHARE;
    IF active_admin IS NULL THEN
        SELECT 'forbidden';
    ELSE
        SELECT previous.id, published.id INTO old_offer,new_offer
        FROM commerce_sandbox_sync job
        JOIN commerce_variants v ON v.source_version=job.version_id AND v.product_code=job.product_code
        JOIN commerce_variant_fulfillment f ON f.variant_id=v.id AND f.kind='plan'
        JOIN commerce_offers published ON published.variant_id=v.id AND published.channel='billing' AND published.state='published'
        JOIN commerce_offer_mappings m ON m.offer_id=published.id AND m.provider='paddle'
            AND m.environment='sandbox' AND m.provider_price=job.provider_price AND m.verified_at IS NOT NULL
        JOIN commerce_offers previous ON previous.id=job.preserve_plan_addons_from
            AND previous.channel='billing' AND previous.state='retired'
        JOIN commerce_variants prior_variant ON prior_variant.id=previous.variant_id AND prior_variant.product_code=job.product_code
        WHERE job.version_id=target_version AND job.status='published';

        IF old_offer IS NULL OR new_offer IS NULL THEN
            SELECT 'stale';
        ELSE
            DELETE FROM commerce_addon_eligibility WHERE parent_offer_id=new_offer AND attachment_scope='subscription';
            INSERT INTO commerce_addon_eligibility (addon_offer_id,parent_offer_id,attachment_scope,min_quantity,max_quantity)
            SELECT addon_offer_id,new_offer,attachment_scope,min_quantity,max_quantity
            FROM commerce_addon_eligibility WHERE parent_offer_id=old_offer AND attachment_scope='subscription';

            INSERT INTO commerce_product_copy (version_id,caption,summary,details)
            SELECT updated.version_id,updated.caption,updated.summary,updated.details FROM (
                SELECT target_version AS version_id,COALESCE(c.caption,'') AS caption,
                    COALESCE(c.summary,'') AS summary,COALESCE(c.details,'') AS details
                FROM commerce_offers o JOIN commerce_variants v ON v.id=o.variant_id
                LEFT JOIN commerce_offer_presentation p ON p.offer_id=o.id AND p.environment='sandbox'
                LEFT JOIN commerce_product_copy c ON c.version_id=COALESCE(p.version_id,v.source_version)
                WHERE o.id=old_offer
            ) updated
            ON DUPLICATE KEY UPDATE caption=updated.caption,summary=updated.summary,details=updated.details;
            SELECT 'saved';
        END IF;
    END IF;
END;
