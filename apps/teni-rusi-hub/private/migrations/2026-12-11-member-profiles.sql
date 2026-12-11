-- Private member profile; recorded status does not grant trust or permissions.
CREATE TABLE IF NOT EXISTS trh_member_profiles (
    telegram_user_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    full_name VARCHAR(255) NULL,
    city VARCHAR(100) NULL,
    occupation VARCHAR(255) NULL,
    about TEXT NULL,
    verification_status VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'unknown',
    verification_basis VARCHAR(500) NULL,
    verification_recorded_at BIGINT UNSIGNED NULL,
    updated_at BIGINT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
