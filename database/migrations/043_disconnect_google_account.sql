CREATE PROCEDURE disconnect_quotes_google_account(IN account_id BIGINT UNSIGNED, IN subject VARCHAR(255))
    SQL SECURITY DEFINER
    MODIFIES SQL DATA
    BEGIN
        DELETE FROM customer_google_identities
        WHERE user_id = account_id AND google_subject = BINARY subject;
        SELECT ROW_COUNT();
    END;
