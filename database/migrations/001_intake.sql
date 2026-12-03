CREATE TABLE IF NOT EXISTS users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(254) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('administrator','reviewer','publisher','customer') NOT NULL,
    active BOOLEAN NOT NULL DEFAULT TRUE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS categories (
    id VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    label VARCHAR(100) NOT NULL
) ENGINE=InnoDB;
INSERT IGNORE INTO categories (id, label) VALUES
    ('hope','Hope & Encouragement'), ('kindness','Kindness & Compassion'),
    ('growth','Growth & Learning'), ('gratitude','Gratitude'),
    ('creativity','Creativity & Ideas'), ('peace','Peace & Reflection'),
    ('resilience','Resilience'), ('wisdom','Wisdom');
CREATE TABLE IF NOT EXISTS authors (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS works (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS import_batches (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    actor_id BIGINT UNSIGNED NOT NULL,
    category_id VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    filename VARCHAR(160) NOT NULL,
    file_sha256 CHAR(64) CHARACTER SET ascii NOT NULL,
    imported INT UNSIGNED NOT NULL,
    skipped INT UNSIGNED NOT NULL,
    invalid INT UNSIGNED NOT NULL,
    row_report JSON NOT NULL,
    created_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    FOREIGN KEY (actor_id) REFERENCES users(id),
    FOREIGN KEY (category_id) REFERENCES categories(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS quotes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    exact_text TEXT NOT NULL,
    language VARCHAR(12) NOT NULL DEFAULT 'en',
    candidate_id VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin UNIQUE,
    research_author_label VARCHAR(255),
    source_dataset VARCHAR(80),
    source_record_id VARCHAR(128),
    dataset_url VARCHAR(2048),
    import_batch_id BIGINT UNSIGNED,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    source_status ENUM('candidate','source_traced','source_verified','disputed','rejected') NOT NULL DEFAULT 'candidate',
    editorial_status VARCHAR(24) NOT NULL DEFAULT 'pending',
    legal_status VARCHAR(24) NOT NULL DEFAULT 'not_reviewed',
    publication_status VARCHAR(24) NOT NULL DEFAULT 'internal_only',
    author_id BIGINT UNSIGNED,
    attribution_status ENUM('unresolved','credited','anonymous_documented') NOT NULL DEFAULT 'unresolved',
    work_id BIGINT UNSIGNED,
    edition VARCHAR(255),
    locator VARCHAR(255),
    translator VARCHAR(255),
    evidence_url VARCHAR(2048),
    evidence TEXT,
    review_version INT UNSIGNED NOT NULL DEFAULT 0,
    FOREIGN KEY (import_batch_id) REFERENCES import_batches(id),
    FOREIGN KEY (created_by) REFERENCES users(id),
    FOREIGN KEY (author_id) REFERENCES authors(id),
    FOREIGN KEY (work_id) REFERENCES works(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS quote_categories (
    quote_id BIGINT UNSIGNED NOT NULL,
    category_id VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    PRIMARY KEY (quote_id, category_id),
    FOREIGN KEY (quote_id) REFERENCES quotes(id),
    FOREIGN KEY (category_id) REFERENCES categories(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS quote_review_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    quote_id BIGINT UNSIGNED NOT NULL,
    actor_id BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    previous_status VARCHAR(24) NOT NULL,
    decision VARCHAR(24) NOT NULL,
    reason TEXT NOT NULL,
    evidence_snapshot JSON NOT NULL,
    FOREIGN KEY (quote_id) REFERENCES quotes(id),
    FOREIGN KEY (actor_id) REFERENCES users(id)
) ENGINE=InnoDB;
