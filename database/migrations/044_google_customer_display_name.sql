ALTER TABLE customer_google_flows ADD COLUMN google_display_name VARCHAR(150) CHARACTER SET utf8mb4 NULL;

CREATE PROCEDURE import_quotes_google_display_name(IN account_id BIGINT UNSIGNED, IN display_name VARCHAR(150) CHARACTER SET utf8mb4)
    SQL SECURITY DEFINER
    MODIFIES SQL DATA
    UPDATE users SET full_name = display_name
    WHERE id = account_id AND role = 'customer' AND active = TRUE
        AND COALESCE(TRIM(full_name), '') = '';
