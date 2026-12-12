-- Verified evidence of a private conversation with the reception bot.
ALTER TABLE trh_people ADD COLUMN private_contact_at BIGINT UNSIGNED NULL;
-- Recover only historical evidence, not all known people or group observers.
UPDATE trh_people p JOIN trh_slots t ON t.hub_id=p.hub_id AND t.telegram_user_id=p.telegram_user_id
SET p.private_contact_at=t.last_start_date
WHERE p.private_contact_at IS NULL AND t.last_start_date>0;
UPDATE trh_people p JOIN trh_broadcast_subscriptions s ON s.telegram_user_id=p.telegram_user_id
SET p.private_contact_at=s.event_at
WHERE p.private_contact_at IS NULL AND s.event_at>0;
