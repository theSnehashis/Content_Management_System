USE cms_blog;

ALTER TABLE authors
    ADD COLUMN role ENUM('author', 'admin') NOT NULL DEFAULT 'author'
    AFTER password_hash;
