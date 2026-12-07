USE cms_blog;

ALTER TABLE posts
    ADD COLUMN content_format ENUM('plain', 'html') NOT NULL DEFAULT 'plain' AFTER content,
    ADD COLUMN featured_image VARCHAR(255) DEFAULT NULL AFTER status,
    ADD COLUMN seo_title VARCHAR(180) NOT NULL DEFAULT '' AFTER featured_image,
    ADD COLUMN meta_description VARCHAR(320) NOT NULL DEFAULT '' AFTER seo_title,
    ADD COLUMN scheduled_at DATETIME DEFAULT NULL AFTER published_at,
    ADD COLUMN trashed_at DATETIME DEFAULT NULL AFTER scheduled_at,
    MODIFY COLUMN status ENUM('draft', 'pending', 'published', 'scheduled', 'trash') NOT NULL DEFAULT 'draft';

CREATE TABLE IF NOT EXISTS post_revisions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    post_id INT UNSIGNED NOT NULL,
    editor_id INT UNSIGNED NOT NULL,
    title VARCHAR(180) NOT NULL,
    slug VARCHAR(200) NOT NULL,
    excerpt VARCHAR(320) NOT NULL DEFAULT '',
    content MEDIUMTEXT NOT NULL,
    content_format ENUM('plain', 'html') NOT NULL DEFAULT 'plain',
    category VARCHAR(60) NOT NULL DEFAULT 'Journal',
    status ENUM('draft', 'pending', 'published', 'scheduled', 'trash') NOT NULL,
    featured_image VARCHAR(255) DEFAULT NULL,
    seo_title VARCHAR(180) NOT NULL DEFAULT '',
    meta_description VARCHAR(320) NOT NULL DEFAULT '',
    scheduled_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_post_revisions_post_date (post_id, created_at),
    CONSTRAINT fk_post_revisions_post FOREIGN KEY (post_id)
        REFERENCES posts (id) ON DELETE CASCADE,
    CONSTRAINT fk_post_revisions_editor FOREIGN KEY (editor_id)
        REFERENCES authors (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE post_revisions ADD COLUMN published_at DATETIME DEFAULT NULL AFTER scheduled_at;
