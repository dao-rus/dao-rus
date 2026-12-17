-- Only a timestamp of confirmed delivery to the DAO reception topic; no story text.
ALTER TABLE trh_net ADD COLUMN dao_intro_posted_at BIGINT UNSIGNED NULL;
