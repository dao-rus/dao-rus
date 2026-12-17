-- Existing rows keep their previous permissions; NULL = no Guardian choice recorded.
ALTER TABLE trh_people ADD COLUMN guardian_link_status ENUM('connected','declined') NULL, ADD COLUMN guardian_link_event BIGINT UNSIGNED NULL;
