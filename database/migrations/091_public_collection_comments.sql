CREATE TABLE public_collection_comments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    collection_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    body VARCHAR(1000) NOT NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    KEY public_collection_comment_list (collection_id, id),
    FOREIGN KEY (collection_id) REFERENCES customer_collections(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE public_collection_comment_reports (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    collection_id BIGINT UNSIGNED NOT NULL,
    comment_id BIGINT UNSIGNED NOT NULL,
    comment_revision INT UNSIGNED NOT NULL,
    reporter_id BIGINT UNSIGNED NOT NULL,
    reported_body VARCHAR(1000) NOT NULL,
    status ENUM('pending', 'dismissed', 'removed') NOT NULL DEFAULT 'pending',
    reviewed_by BIGINT UNSIGNED NULL,
    reviewed_at DATETIME(6) NULL,
    UNIQUE KEY public_collection_comment_report_once (comment_id, reporter_id, comment_revision),
    KEY public_collection_comment_report_queue (status, id),
    FOREIGN KEY (collection_id) REFERENCES customer_collections(id) ON DELETE CASCADE,
    FOREIGN KEY (reporter_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
