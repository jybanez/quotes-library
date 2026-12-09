ALTER TABLE paddle_live_accounts
    ADD COLUMN checkout_customer_id CHAR(30) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER checkout_offer_id;
