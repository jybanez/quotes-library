ALTER TABLE paddle_sandbox_accounts
    ADD COLUMN checkout_transaction CHAR(30) CHARACTER SET ascii COLLATE ascii_bin UNIQUE,
    ADD COLUMN storage_units SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    ADD COLUMN change_pending CHAR(64) CHARACTER SET ascii COLLATE ascii_bin;
