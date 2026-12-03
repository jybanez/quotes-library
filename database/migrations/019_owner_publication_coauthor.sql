CREATE TABLE IF NOT EXISTS website_owner_approval_coauthor (
    approval_id BIGINT UNSIGNED PRIMARY KEY,
    author_id BIGINT UNSIGNED NOT NULL,
    primary_credit VARCHAR(255) NOT NULL,
    coauthor_credit VARCHAR(255) NOT NULL,
    KEY website_owner_coauthor_profile (author_id, approval_id),
    FOREIGN KEY (approval_id) REFERENCES website_owner_approvals(id),
    FOREIGN KEY (author_id) REFERENCES authors(id)
) ENGINE=InnoDB;
