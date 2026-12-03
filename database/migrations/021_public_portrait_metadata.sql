ALTER TABLE public_author_profiles
    ADD COLUMN portrait_alt VARCHAR(255) NULL,
    ADD COLUMN portrait_source_url VARCHAR(2048) NULL,
    ADD COLUMN portrait_evidence JSON NULL;
