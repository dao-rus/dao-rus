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
