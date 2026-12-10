ALTER TABLE discount_campaigns
    ADD COLUMN campaign_type ENUM('paddle','complimentary') NOT NULL DEFAULT 'paddle',
    ADD COLUMN access_plan_id BIGINT UNSIGNED NULL,
    ADD COLUMN access_months SMALLINT UNSIGNED NULL,
    MODIFY COLUMN kind ENUM('percentage','flat') NULL,
    MODIFY COLUMN amount VARCHAR(16) NULL,
    ADD FOREIGN KEY (access_plan_id) REFERENCES commerce_products(id),
    ADD CHECK (
        (campaign_type='paddle' AND kind IS NOT NULL AND amount IS NOT NULL
            AND access_plan_id IS NULL AND access_months IS NULL)
        OR (campaign_type='complimentary' AND kind IS NULL AND amount IS NULL
            AND access_plan_id IS NOT NULL AND access_months IS NOT NULL AND access_months BETWEEN 1 AND 120)
    );

CREATE TABLE IF NOT EXISTS complimentary_access_claims (
    campaign_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    plan_product_id BIGINT UNSIGNED NOT NULL,
    claimed_at DATETIME NOT NULL,
    ends_at DATETIME NOT NULL,
    PRIMARY KEY (campaign_id, user_id),
    KEY complimentary_current (user_id, ends_at),
    FOREIGN KEY (campaign_id) REFERENCES discount_campaigns(id),
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (plan_product_id) REFERENCES commerce_products(id),
    CHECK (ends_at > claimed_at)
) ENGINE=InnoDB;
