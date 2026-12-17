CREATE TABLE IF NOT EXISTS portal_reader_profiles (
 telegram_user_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 display_name VARCHAR(255) NULL,
 bio TEXT NOT NULL,
 bio_visibility ENUM('private','members') NOT NULL DEFAULT 'private',
 residence_name VARCHAR(200) NULL,
 residence_key VARCHAR(200) COLLATE utf8mb4_bin NULL,
 occupation VARCHAR(255) NULL,
 education VARCHAR(255) NULL,
 family_status VARCHAR(100) NULL,
 age TINYINT UNSIGNED NULL,
 birth_date DATE NULL,
 facts_visibility ENUM('private','members') NOT NULL DEFAULT 'private',
 updated_at DATETIME NOT NULL,
 INDEX idx_reader_residence (residence_key),
 FOREIGN KEY (telegram_user_id) REFERENCES portal_readers(telegram_user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS portal_reader_interests (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 telegram_user_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 label VARCHAR(80) NOT NULL,
 normalized_label VARCHAR(80) COLLATE utf8mb4_bin NOT NULL,
 visibility ENUM('private','members') NOT NULL DEFAULT 'private',
 created_at DATETIME NOT NULL,
 UNIQUE KEY uq_reader_interest (telegram_user_id,normalized_label),
 INDEX idx_reader_interest (normalized_label,visibility),
 FOREIGN KEY (telegram_user_id) REFERENCES portal_readers(telegram_user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS portal_reader_resources (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 telegram_user_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 url VARCHAR(2048) NOT NULL,
 url_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 visibility ENUM('private','members') NOT NULL DEFAULT 'private',
 created_at DATETIME NOT NULL,
 UNIQUE KEY uq_reader_resource (telegram_user_id,url_hash),
 FOREIGN KEY (telegram_user_id) REFERENCES portal_readers(telegram_user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS portal_reader_admission_imports (
    draft_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    telegram_user_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    imported_at DATETIME NOT NULL,
    INDEX idx_admission_import_owner (telegram_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
