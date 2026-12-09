ALTER TABLE paddle_live_webhook_receipts
    MODIFY event_id VARCHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL;
