USE cms_blog;

ALTER TABLE posts
    MODIFY COLUMN status ENUM('draft', 'pending', 'published') NOT NULL DEFAULT 'draft';
