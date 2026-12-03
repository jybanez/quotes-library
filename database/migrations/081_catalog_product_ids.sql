-- Add stable identities without changing code-based references during the first cutover stage.
ALTER TABLE commerce_products
    ADD COLUMN id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    ADD UNIQUE KEY commerce_products_id (id);
