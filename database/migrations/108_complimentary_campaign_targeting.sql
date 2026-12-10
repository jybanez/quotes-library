ALTER TABLE discount_campaigns
    DROP CHECK discount_campaigns_chk_1,
    ADD CONSTRAINT discount_campaigns_type_fields CHECK (
        (campaign_type='paddle' AND kind IS NOT NULL AND amount IS NOT NULL
            AND access_plan_id IS NULL AND access_months IS NULL)
        OR (campaign_type='complimentary' AND kind IS NULL AND amount IS NULL
            AND access_months IS NOT NULL AND access_months BETWEEN 1 AND 120)
    );
