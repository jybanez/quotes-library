CREATE TABLE IF NOT EXISTS research_author_profiles (
    id INT UNSIGNED PRIMARY KEY,
    registry_id CHAR(9) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    display_name VARCHAR(255) NOT NULL,
    aliases JSON NOT NULL,
    short_description VARCHAR(255),
    biography_draft TEXT,
    biography_status VARCHAR(40) NOT NULL,
    reference_url VARCHAR(2048),
    portrait_research JSON NOT NULL,
    registry_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS research_quote_authors (
    quote_id BIGINT UNSIGNED PRIMARY KEY,
    research_author_id INT UNSIGNED NOT NULL,
    FOREIGN KEY (quote_id) REFERENCES quotes(id),
    FOREIGN KEY (research_author_id) REFERENCES research_author_profiles(id),
    INDEX research_author_quotes (research_author_id, quote_id)
) ENGINE=InnoDB;
