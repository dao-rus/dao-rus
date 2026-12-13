CREATE TABLE IF NOT EXISTS portal_code_recommendations (
 id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 version INT UNSIGNED NOT NULL,
 category VARCHAR(120) NOT NULL,
 title VARCHAR(200) NOT NULL,
 body TEXT NOT NULL,
 decision_ref VARCHAR(500) NOT NULL,
 status ENUM('draft','published','archived') NOT NULL,
 position INT UNSIGNED NOT NULL DEFAULT 100,
 updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS portal_code_revisions (
 recommendation_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 version INT UNSIGNED NOT NULL,
 category VARCHAR(120) NOT NULL,
 title VARCHAR(200) NOT NULL,
 body TEXT NOT NULL,
 decision_ref VARCHAR(500) NOT NULL,
 status ENUM('draft','published','archived') NOT NULL,
 position INT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL,
 PRIMARY KEY(recommendation_id,version),
 FOREIGN KEY(recommendation_id) REFERENCES portal_code_recommendations(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS portal_code_comments (
 id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 section_key VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 section_version INT UNSIGNED NOT NULL,
 author_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 parent_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
 body TEXT NULL,
 created_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 deleted_at DATETIME NULL,
 hidden_at DATETIME NULL,
 hidden_reason VARCHAR(500) NULL,
 pinned_at DATETIME NULL,
 INDEX idx_code_section(section_key,parent_id,created_at),
 INDEX idx_code_author(author_id,created_at),
 FOREIGN KEY(author_id) REFERENCES portal_readers(telegram_user_id) ON DELETE RESTRICT,
 FOREIGN KEY(parent_id) REFERENCES portal_code_comments(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS portal_code_helpful (
 comment_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 reader_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 PRIMARY KEY(comment_id,reader_id),
 FOREIGN KEY(comment_id) REFERENCES portal_code_comments(id) ON DELETE CASCADE,
 FOREIGN KEY(reader_id) REFERENCES portal_readers(telegram_user_id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS portal_code_reads (
 reader_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 comment_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 PRIMARY KEY(reader_id,comment_id),
 FOREIGN KEY(comment_id) REFERENCES portal_code_comments(id) ON DELETE CASCADE,
 FOREIGN KEY(reader_id) REFERENCES portal_readers(telegram_user_id) ON DELETE CASCADE
) ENGINE=InnoDB;
