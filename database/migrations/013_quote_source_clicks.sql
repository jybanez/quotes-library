CREATE TABLE IF NOT EXISTS quote_source_clicks (
    click_day DATE NOT NULL,
    view_scope ENUM('public', 'research', 'team', 'fixture') NOT NULL,
    quote_id BIGINT UNSIGNED NOT NULL,
    source_sha256 BINARY(32) NOT NULL,
    click_count BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (click_day, view_scope, quote_id, source_sha256)
) ENGINE=InnoDB;
