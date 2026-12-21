CREATE TABLE customer_personal_quotes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    quote_text VARCHAR(1000) NOT NULL,
    attribution VARCHAR(160) NOT NULL DEFAULT '',
    quote_date DATE NULL,
    notes VARCHAR(2000) NOT NULL DEFAULT '',
    version INT UNSIGNED NOT NULL DEFAULT 1,
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    KEY personal_quote_account (user_id, id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE personal_quote_submissions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    personal_quote_id BIGINT UNSIGNED NOT NULL,
    quote_version INT UNSIGNED NOT NULL,
    quote_text VARCHAR(1000) NOT NULL,
    attribution VARCHAR(160) NOT NULL DEFAULT '',
    status ENUM('submitted', 'accepted', 'declined') NOT NULL DEFAULT 'submitted',
    candidate_id BIGINT UNSIGNED NULL,
    submitted_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY personal_quote_submission_version (personal_quote_id, quote_version),
    KEY personal_quote_review_queue (status, id),
    FOREIGN KEY (personal_quote_id) REFERENCES customer_personal_quotes(id) ON DELETE CASCADE,
    FOREIGN KEY (candidate_id) REFERENCES quotes(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE customer_quote_cards
    MODIFY quote_id BIGINT UNSIGNED NULL,
    ADD COLUMN personal_quote JSON NULL;
