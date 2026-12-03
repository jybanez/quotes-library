ALTER TABLE paddle_sandbox_accounts
    ADD COLUMN cancellation_effective_at DATETIME(6),
    ADD COLUMN cancellation_requested_at DATETIME(6);
