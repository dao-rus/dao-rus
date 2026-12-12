CREATE TABLE IF NOT EXISTS portal_trust_roots (
 telegram_user_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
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
 FOREIGN KEY (verifier_id) REFERENCES portal_readers(telegram_user_id) ON DELETE RESTRICT,
 FOREIGN KEY (subject_id) REFERENCES portal_readers(telegram_user_id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS portal_trust_lock (
 id INT PRIMARY KEY
) ENGINE=InnoDB;
INSERT IGNORE INTO portal_trust_lock (id) VALUES (1);
