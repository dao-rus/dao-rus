-- Observed Telegram membership, independent of consent, network access and exclusions.
CREATE TABLE IF NOT EXISTS trh_roster_membership (
    hub_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    telegram_user_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    is_member TINYINT(1) NOT NULL,
    observed_at BIGINT UNSIGNED NOT NULL,
    event_update_id BIGINT UNSIGNED NULL,
    joined_at BIGINT UNSIGNED NULL,
    left_at BIGINT UNSIGNED NULL,
    PRIMARY KEY (hub_id, telegram_user_id),
    INDEX trh_roster_current (hub_id, is_member)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
