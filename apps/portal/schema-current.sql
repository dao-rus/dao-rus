-- Structure only, captured from HostiMan on 2026-12-06. No rows or counters.
CREATE TABLE `rubrics` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `parent_id` int unsigned DEFAULT NULL,
  `sort_order` int NOT NULL DEFAULT '0',
  `slug` varchar(191) NOT NULL,
  `description` text,
  `link_block_title` varchar(255) DEFAULT NULL,
  `link_block` text,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`),
  KEY `idx_rubrics_parent_order` (`parent_id`,`sort_order`,`id`),
  CONSTRAINT `fk_rubrics_parent` FOREIGN KEY (`parent_id`) REFERENCES `rubrics` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `authors` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `slug` varchar(191) NOT NULL,
  `bio` text,
  `avatar` varchar(512) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `articles` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `lead` text NOT NULL,
  `rub_id` int unsigned DEFAULT NULL,
  `author_id` int unsigned DEFAULT NULL,
  `content` mediumtext NOT NULL,
  `date` datetime DEFAULT NULL COMMENT 'Publication time in UTC',
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `slug` varchar(191) NOT NULL,
  `cover` varchar(512) DEFAULT NULL,
  `status` enum('draft','published') NOT NULL DEFAULT 'draft',
  `show_cover` tinyint(1) NOT NULL DEFAULT '1',
  `kind` enum('article','news') NOT NULL DEFAULT 'article',
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`),
  KEY `idx_articles_kind_public` (`kind`,`status`,`date`,`id`),
  KEY `idx_articles_public` (`status`,`date`,`id`),
  KEY `idx_articles_rubric` (`rub_id`,`status`,`date`,`id`),
  KEY `idx_articles_author` (`author_id`,`status`,`date`,`id`),
  CONSTRAINT `fk_articles_author` FOREIGN KEY (`author_id`) REFERENCES `authors` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_articles_rubric` FOREIGN KEY (`rub_id`) REFERENCES `rubrics` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `chk_articles_publish_date` CHECK (((`status` <> _utf8mb4'published') or (`date` is not null)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `media` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `path` varchar(191) NOT NULL,
  `title` varchar(255) NOT NULL,
  `alt` varchar(255) NOT NULL DEFAULT '',
  `date` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `path` (`path`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `portal_operations` (
  `operation_id` varchar(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `payload_hash` char(64) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL,
  `response_json` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`operation_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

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

CREATE TABLE IF NOT EXISTS portal_reader_avatars (
    telegram_user_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    avatar_webp MEDIUMBLOB NOT NULL,
    updated_at DATETIME NOT NULL,
    CONSTRAINT fk_reader_avatar FOREIGN KEY (telegram_user_id) REFERENCES portal_readers(telegram_user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

CREATE TABLE IF NOT EXISTS portal_reader_network (
 telegram_user_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 public_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 listed TINYINT(1) NOT NULL DEFAULT 0, -- legacy flag retained for rollback
 catalog_visible TINYINT(1) NOT NULL DEFAULT 1,
 show_avatar TINYINT(1) NOT NULL DEFAULT 0,
 show_contact TINYINT(1) NOT NULL DEFAULT 0,
 updated_at DATETIME NOT NULL,
 FOREIGN KEY (telegram_user_id) REFERENCES portal_readers(telegram_user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS portal_reader_signals (
 id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 telegram_user_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 kind ENUM('need','search','can','have','know','skill','want','doing','idea','dating') NOT NULL,
 label VARCHAR(120) NOT NULL,
 description TEXT NOT NULL,
 visibility ENUM('private','members','network_blind','match_only','circle') NOT NULL DEFAULT 'private',
 status ENUM('active','archived') NOT NULL DEFAULT 'active',
 created_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 INDEX idx_signal_owner (telegram_user_id,status,updated_at),
 INDEX idx_signal_feed (kind,status,visibility,updated_at),
 FOREIGN KEY (telegram_user_id) REFERENCES portal_readers(telegram_user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS portal_trust_roots (
 telegram_user_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 singleton TINYINT GENERATED ALWAYS AS (1) STORED UNIQUE,
 created_at DATETIME NOT NULL,
 FOREIGN KEY (telegram_user_id) REFERENCES portal_readers(telegram_user_id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS portal_trust_edges (
 id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 verifier_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 subject_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 created_at DATETIME NOT NULL,
 revoked_at DATETIME NULL,
 active_slot TINYINT GENERATED ALWAYS AS (IF(revoked_at IS NULL,1,NULL)) STORED,
 UNIQUE KEY uq_active_pair (verifier_id,subject_id,active_slot),
 INDEX idx_trust_subject (subject_id,active_slot),
 CHECK (verifier_id<>subject_id),
 FOREIGN KEY (verifier_id) REFERENCES portal_readers(telegram_user_id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS portal_trust_lock (
 id INT PRIMARY KEY
) ENGINE=InnoDB;
INSERT IGNORE INTO portal_trust_lock (id) VALUES (1);

CREATE TABLE IF NOT EXISTS portal_darus_rules (
 kind VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 version INT UNSIGNED NOT NULL,
 tariff DECIMAL(20,6) NOT NULL,
 active TINYINT NOT NULL,
 created_at DATETIME NOT NULL,
 PRIMARY KEY (kind,version),
 CHECK (version>0 AND tariff>0 AND active IN (0,1))
) ENGINE=InnoDB;
INSERT IGNORE INTO portal_darus_rules(kind,version,tariff,active,created_at) VALUES
 ('verification_created',1,0.1,1,UTC_TIMESTAMP()),
 ('residence_first_filled',1,0.1,1,UTC_TIMESTAMP()),
 ('interest_first_added',1,0.1,1,UTC_TIMESTAMP()),
 ('need_first_created',1,0.2,1,UTC_TIMESTAMP()),
 ('have_first_created',1,0.2,1,UTC_TIMESTAMP());
CREATE TABLE IF NOT EXISTS portal_darus_ledger (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 owner_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 kind VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 source_key VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 source_attestation_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL UNIQUE,
 rule_version INT UNSIGNED NOT NULL,
 amount DECIMAL(20,6) NOT NULL,
 origin ENUM('live','recovered') NOT NULL,
 created_at DATETIME NOT NULL,
 UNIQUE KEY uq_darus_claim (owner_id,kind,source_key),
 INDEX idx_darus_history (owner_id,created_at,id),
 CHECK (amount>=0),
 CHECK ((kind='verification_created' AND source_attestation_id IS NOT NULL AND source_key<>owner_id) OR (kind<>'verification_created' AND source_attestation_id IS NULL AND source_key='once')),
 FOREIGN KEY (owner_id) REFERENCES portal_readers(telegram_user_id) ON DELETE RESTRICT,
 FOREIGN KEY (kind,rule_version) REFERENCES portal_darus_rules(kind,version) ON DELETE RESTRICT,
 FOREIGN KEY (source_attestation_id) REFERENCES portal_trust_edges(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS portal_reader_activity (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 owner_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 kind VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 created_at DATETIME NOT NULL,
 INDEX idx_activity_owner (owner_id,created_at,id),
 FOREIGN KEY (owner_id) REFERENCES portal_readers(telegram_user_id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS portal_karma_signals (
 id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 actor_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 subject_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 sign TINYINT NOT NULL,
 created_at DATETIME NOT NULL,
 revoked_at DATETIME NULL,
 active_slot TINYINT GENERATED ALWAYS AS (IF(revoked_at IS NULL,1,NULL)) STORED,
 UNIQUE KEY uq_karma_active (actor_id,subject_id,active_slot),
 INDEX idx_karma_subject (subject_id,active_slot),
 CHECK (actor_id<>subject_id AND sign IN (-1,1)),
 FOREIGN KEY (actor_id) REFERENCES portal_readers(telegram_user_id) ON DELETE RESTRICT,
 FOREIGN KEY (subject_id) REFERENCES portal_readers(telegram_user_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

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
