-- Rus portal: initial content schema (MySQL 8).
CREATE TABLE IF NOT EXISTS rubrics (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    parent_id INT UNSIGNED NULL,
    sort_order INT NOT NULL DEFAULT 0,
    slug VARCHAR(191) NOT NULL UNIQUE,
    description TEXT NULL,
    INDEX idx_rubrics_parent_order (parent_id, sort_order, id),
    CONSTRAINT fk_rubrics_parent FOREIGN KEY (parent_id) REFERENCES rubrics(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS authors (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    slug VARCHAR(191) NOT NULL UNIQUE,
    bio TEXT NULL,
    avatar VARCHAR(512) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS articles (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    `lead` TEXT NOT NULL,
    rub_id INT UNSIGNED NOT NULL,
    author_id INT UNSIGNED NOT NULL,
    content MEDIUMTEXT NOT NULL,
    `date` DATETIME NULL COMMENT 'Publication time in UTC',
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    slug VARCHAR(191) NOT NULL UNIQUE,
    cover VARCHAR(512) NULL,
    status ENUM('draft','published') NOT NULL DEFAULT 'draft',
    INDEX idx_articles_public (status, `date`, id),
    INDEX idx_articles_rubric (rub_id, status, `date`, id),
    INDEX idx_articles_author (author_id, status, `date`, id),
    CONSTRAINT fk_articles_rubric FOREIGN KEY (rub_id) REFERENCES rubrics(id) ON DELETE RESTRICT,
    CONSTRAINT fk_articles_author FOREIGN KEY (author_id) REFERENCES authors(id) ON DELETE RESTRICT,
    CONSTRAINT chk_articles_publish_date CHECK (status <> 'published' OR `date` IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
