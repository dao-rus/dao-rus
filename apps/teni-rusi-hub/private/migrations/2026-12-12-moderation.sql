-- Soft lexical moderation, no message text or author IDs stored.
CREATE TABLE IF NOT EXISTS trh_moderation_settings (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    hub_enabled TINYINT(1) NOT NULL,
    dao_enabled TINYINT(1) NOT NULL,
    dictionary TEXT NOT NULL,
    warnings TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS trh_moderation_rotation (
    chat_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    next_index INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS trh_moderation_claims (
    chat_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    message_id BIGINT UNSIGNED NOT NULL,
    claimed_at BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (chat_id,message_id),
    INDEX trh_moderation_age (chat_id,claimed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
