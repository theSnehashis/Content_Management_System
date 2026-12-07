USE cms_blog;

ALTER TABLE authors
    MODIFY COLUMN role ENUM('admin', 'super_admin', 'editor', 'author', 'reader') NOT NULL DEFAULT 'author',
    ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER role,
    ADD COLUMN bio VARCHAR(500) NOT NULL DEFAULT '' AFTER is_active,
    ADD COLUMN website VARCHAR(255) NOT NULL DEFAULT '' AFTER bio;

UPDATE authors SET role = 'super_admin' WHERE role = 'admin';

ALTER TABLE authors
    MODIFY COLUMN role ENUM('super_admin', 'editor', 'author', 'reader') NOT NULL DEFAULT 'author';

CREATE TABLE IF NOT EXISTS password_resets (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    author_id INT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_password_resets_token (token_hash),
    KEY idx_password_resets_author (author_id, expires_at),
    CONSTRAINT fk_password_resets_author FOREIGN KEY (author_id)
        REFERENCES authors (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
