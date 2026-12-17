CREATE TABLE IF NOT EXISTS trh_admission_profiles (
    id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    hub_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    telegram_user_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    state ENUM('pending','confirmed') NOT NULL DEFAULT 'pending',
    story TEXT NULL,
    data_json TEXT NOT NULL,
    created_at BIGINT UNSIGNED NOT NULL,
    confirmed_at BIGINT UNSIGNED NULL,
    INDEX trh_admission_owner (hub_id,telegram_user_id,state,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
