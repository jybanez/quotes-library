CREATE TABLE IF NOT EXISTS website_author_lookup_aliases (
    author_id BIGINT UNSIGNED NOT NULL,
    normalized_alias VARCHAR(255) NOT NULL,
    PRIMARY KEY (author_id, normalized_alias),
    KEY website_author_alias_lookup (normalized_alias, author_id),
    FOREIGN KEY (author_id) REFERENCES authors(id)
) ENGINE=InnoDB;
