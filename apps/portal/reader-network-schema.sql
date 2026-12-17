CREATE TABLE IF NOT EXISTS portal_reader_network (
 telegram_user_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 public_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 listed TINYINT(1) NOT NULL DEFAULT 0, -- legacy flag retained for rollback
 catalog_visible TINYINT(1) NOT NULL DEFAULT 1, -- existing portal users retain visibility
 show_avatar TINYINT(1) NOT NULL DEFAULT 0,
 show_contact TINYINT(1) NOT NULL DEFAULT 0,
 updated_at DATETIME NOT NULL,
 FOREIGN KEY (telegram_user_id) REFERENCES portal_readers(telegram_user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
