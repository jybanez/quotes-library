CREATE TABLE IF NOT EXISTS website_work_attribution (
    work_id BIGINT UNSIGNED PRIMARY KEY,
    source_url VARCHAR(2048) NOT NULL,
    source_byline TEXT NOT NULL,
    FOREIGN KEY (work_id) REFERENCES works(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS website_work_contributors (
    work_id BIGINT UNSIGNED NOT NULL,
    position INT UNSIGNED NOT NULL,
    author_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (work_id, position),
    UNIQUE KEY website_work_contributor_identity (work_id, author_id),
    FOREIGN KEY (work_id) REFERENCES website_work_attribution(work_id),
    FOREIGN KEY (author_id) REFERENCES authors(id),
    CHECK (position > 0)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS website_work_author_aliases (
    author_id BIGINT UNSIGNED NOT NULL,
    work_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (author_id, work_id),
    FOREIGN KEY (author_id) REFERENCES authors(id),
    FOREIGN KEY (work_id) REFERENCES website_work_attribution(work_id)
) ENGINE=InnoDB;
