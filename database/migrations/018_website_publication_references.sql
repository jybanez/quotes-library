CREATE TABLE IF NOT EXISTS website_owner_publication_references (
    publication_event_id BIGINT UNSIGNED NOT NULL,
    message_id BIGINT UNSIGNED NOT NULL,
    reference_kind ENUM('owner_direction','supporting_research') NOT NULL,
    PRIMARY KEY (publication_event_id, message_id),
    FOREIGN KEY (publication_event_id) REFERENCES website_owner_publication_events(id)
) ENGINE=InnoDB;
