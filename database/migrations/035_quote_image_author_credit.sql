ALTER TABLE quote_rights_decisions
    ADD COLUMN author_attribution_required BOOLEAN NOT NULL DEFAULT TRUE;
