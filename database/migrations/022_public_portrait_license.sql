ALTER TABLE public_author_profiles
    ADD COLUMN portrait_license_url VARCHAR(2048) NULL,
    ADD COLUMN portrait_license_label VARCHAR(120) NULL;
