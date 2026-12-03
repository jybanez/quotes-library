CREATE TABLE IF NOT EXISTS customer_notifications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    recipient_id BIGINT UNSIGNED NOT NULL,
    actor_id BIGINT UNSIGNED NOT NULL,
    quote_id BIGINT UNSIGNED NOT NULL,
    reply_id BIGINT UNSIGNED NULL,
    kind ENUM('quote_reaction','reflection_reply') NOT NULL,
    source_id BIGINT UNSIGNED NOT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    read_at DATETIME(6) NULL,
    UNIQUE KEY unique_notice (recipient_id, actor_id, quote_id, kind, source_id),
    KEY recipient_feed (recipient_id, id),
    KEY recipient_unread (recipient_id, read_at),
    FOREIGN KEY (recipient_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (quote_id) REFERENCES quotes(id) ON DELETE CASCADE,
    FOREIGN KEY (reply_id) REFERENCES reflection_replies(id) ON DELETE CASCADE
) ENGINE=InnoDB;
