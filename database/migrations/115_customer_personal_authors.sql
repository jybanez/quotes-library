CREATE TABLE customer_personal_authors (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(160) NOT NULL,
    version INT UNSIGNED NOT NULL DEFAULT 1,
    KEY personal_author_account (user_id, name, id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE customer_personal_quotes
    ADD COLUMN personal_author_id BIGINT UNSIGNED NULL,
    ADD KEY personal_quote_author (personal_author_id, user_id),
    ADD CONSTRAINT personal_quote_author_fk FOREIGN KEY (personal_author_id)
        REFERENCES customer_personal_authors(id) ON DELETE SET NULL;
