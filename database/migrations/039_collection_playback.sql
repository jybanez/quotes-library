ALTER TABLE customer_collections
    ADD COLUMN quote_seconds SMALLINT UNSIGNED NOT NULL DEFAULT 15,
    ADD COLUMN autoplay BOOLEAN NOT NULL DEFAULT TRUE,
    ADD COLUMN music_enabled BOOLEAN NOT NULL DEFAULT FALSE;

CREATE TABLE customer_collection_tracks (
    collection_id BIGINT UNSIGNED NOT NULL,
    track_id BIGINT UNSIGNED NOT NULL,
    position SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (collection_id, track_id),
    UNIQUE KEY collection_track_position (collection_id, position),
    FOREIGN KEY (collection_id) REFERENCES customer_collections(id) ON DELETE CASCADE,
    FOREIGN KEY (track_id) REFERENCES customer_music(id) ON DELETE CASCADE
) ENGINE=InnoDB;
