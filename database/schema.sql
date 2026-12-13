SET time_zone = '+00:00';

CREATE TABLE IF NOT EXISTS users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    guid_hash BINARY(32) NOT NULL UNIQUE,
    last_event_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS endpoints (
    id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    hook_guid CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    name VARCHAR(80) NOT NULL,
    emoji VARCHAR(64) NOT NULL,
    background_color CHAR(7) CHARACTER SET ascii NOT NULL,
    toggle VARCHAR(16) CHARACTER SET ascii,
    icon MEDIUMBLOB NOT NULL,
    created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    UNIQUE KEY owner_endpoint (user_id, id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS events (
    user_id BIGINT UNSIGNED NOT NULL,
    id BIGINT UNSIGNED NOT NULL,
    endpoint_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    event_key CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    state VARCHAR(8) CHARACTER SET ascii,
    recorded_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    deleted_at DATETIME(3),
    expires_at DATETIME(3) AS (recorded_at + INTERVAL 3 MONTH) PERSISTENT,
    PRIMARY KEY (user_id, id),
    UNIQUE KEY by_key (endpoint_id, event_key),
    KEY by_endpoint (user_id, endpoint_id, id),
    KEY by_time (user_id, recorded_at),
    KEY expiry (expires_at),
    FOREIGN KEY (user_id, endpoint_id) REFERENCES endpoints(user_id, id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Add the columns that tables created by an earlier version lack.
-- Events recorded before the upgrade keep an empty key and an empty state.
ALTER TABLE endpoints
    ADD COLUMN IF NOT EXISTS toggle VARCHAR(16) CHARACTER SET ascii AFTER background_color;
ALTER TABLE events
    ADD COLUMN IF NOT EXISTS event_key CHAR(36) CHARACTER SET ascii COLLATE ascii_bin AFTER endpoint_id,
    ADD COLUMN IF NOT EXISTS state VARCHAR(8) CHARACTER SET ascii AFTER event_key,
    ADD COLUMN IF NOT EXISTS deleted_at DATETIME(3) AFTER recorded_at,
    ADD UNIQUE KEY IF NOT EXISTS by_key (endpoint_id, event_key);
