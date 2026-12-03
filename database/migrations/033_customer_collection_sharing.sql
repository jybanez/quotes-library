ALTER TABLE customer_collections
    ADD COLUMN public_token CHAR(48) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
    ADD UNIQUE KEY customer_collection_public_token (public_token);
