ALTER TABLE quote_rights_decisions
    ADD COLUMN translator_attribution_required BOOLEAN NOT NULL DEFAULT TRUE;
