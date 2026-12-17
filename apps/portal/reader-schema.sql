CREATE TABLE IF NOT EXISTS portal_readers (
    telegram_user_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    oidc_subject VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NULL UNIQUE,
    display_name VARCHAR(255) NOT NULL,
    username VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    created_at DATETIME NOT NULL,
    last_login_at DATETIME NULL,
    bot_contact_at DATETIME NULL,
    guardian_first_route VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
    dao_application_state ENUM('contact','questionnaire','submitted','declined','deferred') NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
