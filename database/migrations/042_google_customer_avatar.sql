ALTER TABLE customer_google_flows ADD COLUMN picture_url VARCHAR(2048) CHARACTER SET ascii COLLATE ascii_bin NULL;

CREATE PROCEDURE import_quotes_google_avatar(
    IN account_id BIGINT UNSIGNED,
    IN photo MEDIUMBLOB,
    IN photo_version CHAR(64))
    SQL SECURITY DEFINER
    MODIFIES SQL DATA
    UPDATE users SET avatar_webp = photo, avatar_version = photo_version
    WHERE id = account_id AND role = 'customer' AND active = TRUE
        AND avatar_webp IS NULL AND avatar_version IS NULL;
