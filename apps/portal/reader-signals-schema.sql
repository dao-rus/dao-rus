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
