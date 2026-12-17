-- First join to the DAO Telegram chat. No foreign key: dates are kept for people who register later.
-- exact=0: the archive has no join event, the person already wrote in the chat by this time.
CREATE TABLE IF NOT EXISTS portal_reader_dao_joins (
 telegram_user_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 joined_at DATETIME NOT NULL,
 exact TINYINT(1) NOT NULL,
 source VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
