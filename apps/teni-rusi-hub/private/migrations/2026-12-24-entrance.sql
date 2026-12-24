-- «Приёмная»: which post is about whom, and what has become of each answer. No message texts.
CREATE TABLE IF NOT EXISTS trh_entrance_posts (
    hub_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    message_id BIGINT UNSIGNED NOT NULL,
    telegram_user_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    posted_at BIGINT UNSIGNED NOT NULL,
    answered_at BIGINT UNSIGNED NULL,
    nudged_at BIGINT UNSIGNED NULL,
    accepted_at BIGINT UNSIGNED NULL,
    PRIMARY KEY (hub_id, message_id),
    INDEX trh_entrance_person (hub_id, telegram_user_id, posted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS trh_entrance_notes (
    id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    hub_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    telegram_user_id VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    kind ENUM('answer','accept') NOT NULL,
    state ENUM('sent','blocked','done','withdrawn') NOT NULL,
    head VARCHAR(700) NOT NULL,
    link VARCHAR(255) NULL,
    sent_at BIGINT UNSIGNED NOT NULL,
    remind_at BIGINT UNSIGNED NULL,
    private_message_id BIGINT UNSIGNED NULL,
    reminder_message_id BIGINT UNSIGNED NULL,
    status_message_id BIGINT UNSIGNED NULL,
    INDEX trh_entrance_note_person (hub_id, telegram_user_id, state),
    INDEX trh_entrance_note_due (hub_id, state, remind_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
