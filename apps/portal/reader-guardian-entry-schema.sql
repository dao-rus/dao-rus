-- Apply once after reader-admission-live-schema.sql and reader-network-schema.sql.
-- Existing catalog visibility remains unchanged. Bot-only profiles have no network row.
ALTER TABLE portal_readers ADD COLUMN guardian_first_route VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL;
ALTER TABLE portal_reader_network ADD COLUMN catalog_visible TINYINT(1) NOT NULL DEFAULT 1;
