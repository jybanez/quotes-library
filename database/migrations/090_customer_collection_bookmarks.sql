CREATE TABLE customer_collection_bookmarks (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    collection_id BIGINT UNSIGNED NOT NULL,
    UNIQUE KEY customer_collection_bookmark_target (user_id, collection_id),
    KEY customer_collection_bookmark_list (user_id, id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (collection_id) REFERENCES customer_collections(id) ON DELETE CASCADE
) ENGINE=InnoDB;
