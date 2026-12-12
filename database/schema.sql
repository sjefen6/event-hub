SET time_zone = '+00:00';

CREATE TABLE users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    guid_hash BINARY(32) NOT NULL UNIQUE,
    last_event_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3)
) ENGINE=InnoDB;

CREATE TABLE endpoints (
    id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    hook_guid CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    name VARCHAR(80) NOT NULL,
    emoji VARCHAR(64) NOT NULL,
    background_color CHAR(7) CHARACTER SET ascii NOT NULL,
    icon MEDIUMBLOB NOT NULL,
    created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    UNIQUE KEY owner_endpoint (user_id, id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE events (
    user_id BIGINT UNSIGNED NOT NULL,
    id BIGINT UNSIGNED NOT NULL,
    endpoint_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    recorded_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    expires_at DATETIME(3) AS (recorded_at + INTERVAL 3 MONTH) PERSISTENT,
    PRIMARY KEY (user_id, id),
    KEY by_endpoint (user_id, endpoint_id, id),
    KEY by_time (user_id, recorded_at),
    KEY expiry (expires_at),
    FOREIGN KEY (user_id, endpoint_id) REFERENCES endpoints(user_id, id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE EVENT purge_expired_events
    ON SCHEDULE EVERY 1 MINUTE
    DO DELETE FROM events WHERE expires_at <= UTC_TIMESTAMP(3);
