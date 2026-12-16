-- Diagnostic details for future delivery attempts; historical errors have no description.
ALTER TABLE trh_broadcast_deliveries ADD COLUMN error_detail VARCHAR(512) NULL;
ALTER TABLE trh_broadcast_deliveries ADD COLUMN retry_count INT UNSIGNED NOT NULL DEFAULT 0;
