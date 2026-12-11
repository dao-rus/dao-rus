-- Voluntary organizational mailing subscriptions and bounded delivery queue.
CREATE TABLE IF NOT EXISTS trh_broadcast_subscriptions (
    telegram_user_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    opted_in TINYINT(1) NOT NULL,
    event_at BIGINT UNSIGNED NOT NULL,
    event_id BIGINT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS trh_broadcast_campaigns (
    id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    audience VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    body TEXT NOT NULL,
    button_label VARCHAR(100) NULL,
    button_url VARCHAR(1000) NULL,
    status VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'queued',
    created_at BIGINT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS trh_broadcast_deliveries (
    campaign_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    telegram_user_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    status VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'pending',
    not_before BIGINT UNSIGNED NOT NULL DEFAULT 0,
    attempted_at BIGINT UNSIGNED NULL,
    error_code INT NULL,
    telegram_message_id BIGINT NULL,
    PRIMARY KEY (campaign_id,telegram_user_id),
    INDEX trh_broadcast_due (status,not_before)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
