ALTER TABLE portal_readers
    MODIFY oidc_subject VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NULL,
    MODIFY last_login_at DATETIME NULL,
    ADD COLUMN bot_contact_at DATETIME NULL,
    ADD COLUMN dao_application_state ENUM('contact','questionnaire','submitted','declined','deferred') NULL;
