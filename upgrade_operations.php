<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/includes/bootstrap.php';

db()->exec(
    "CREATE TABLE IF NOT EXISTS site_settings (
        setting_key VARCHAR(80) NOT NULL, setting_value TEXT NOT NULL, updated_by INT UNSIGNED DEFAULT NULL,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (setting_key),
        CONSTRAINT fk_settings_updated_by FOREIGN KEY (updated_by) REFERENCES authors (id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);
$postColumns = db()->query('SHOW COLUMNS FROM posts')->fetchAll(PDO::FETCH_COLUMN);
if (!in_array('is_featured', $postColumns, true)) {
    db()->exec('ALTER TABLE posts ADD COLUMN is_featured TINYINT(1) NOT NULL DEFAULT 0 AFTER status');
}
$postIndexes = db()->query('SHOW INDEX FROM posts')->fetchAll(PDO::FETCH_COLUMN, 2);
if (!in_array('idx_posts_featured_public', $postIndexes, true)) {
    db()->exec('CREATE INDEX idx_posts_featured_public ON posts (is_featured, status, published_at)');
}
$revisionColumns = db()->query('SHOW COLUMNS FROM post_revisions')->fetchAll(PDO::FETCH_COLUMN);
if (!in_array('is_featured', $revisionColumns, true)) {
    db()->exec('ALTER TABLE post_revisions ADD COLUMN is_featured TINYINT(1) NOT NULL DEFAULT 0 AFTER status');
}
db()->exec(
    "CREATE TABLE IF NOT EXISTS media_files (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, uploaded_by INT UNSIGNED DEFAULT NULL,
        file_path VARCHAR(255) NOT NULL, original_name VARCHAR(255) NOT NULL,
        mime_type VARCHAR(80) NOT NULL, file_size INT UNSIGNED NOT NULL,
        width INT UNSIGNED NOT NULL, height INT UNSIGNED NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id), UNIQUE KEY uq_media_file_path (file_path),
        KEY idx_media_uploaded_by_created (uploaded_by, created_at),
        KEY idx_media_mime_created (mime_type, created_at),
        CONSTRAINT fk_media_uploaded_by FOREIGN KEY (uploaded_by) REFERENCES authors (id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);
db()->exec(
    "CREATE TABLE IF NOT EXISTS activity_logs (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, actor_id INT UNSIGNED DEFAULT NULL,
        action VARCHAR(60) NOT NULL, entity_type VARCHAR(60) NOT NULL, entity_id BIGINT UNSIGNED DEFAULT NULL,
        details TEXT NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id), KEY idx_activity_logs_created (created_at),
        KEY idx_activity_logs_actor_created (actor_id, created_at),
        CONSTRAINT fk_activity_logs_actor FOREIGN KEY (actor_id) REFERENCES authors (id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);
$defaults = [
    'site_name' => 'Fieldnotes',
    'site_description' => 'An independent journal for thoughtful perspectives, useful discoveries, and the stories that stay with us.',
    'contact_email' => '',
    'contact_phone' => '',
    'logo_path' => '',
    'favicon_path' => '',
    'hero_image_path' => '',
];
$insert = db()->prepare('INSERT IGNORE INTO site_settings (setting_key, setting_value) VALUES (:key, :value)');
foreach ($defaults as $key => $value) {
    $insert->execute(['key' => $key, 'value' => $value]);
}
$indexLegacyMedia = db()->prepare(
    'INSERT IGNORE INTO media_files (file_path, original_name, mime_type, file_size, width, height)
     VALUES (:file_path, :original_name, :mime_type, :file_size, :width, :height)'
);
foreach (glob(__DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . '*') ?: [] as $legacyFile) {
    if (!is_file($legacyFile) || !preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/i', basename($legacyFile))) {
        continue;
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($legacyFile);
    $image = in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) ? @getimagesize($legacyFile) : false;
    if (!$image || $image['mime'] !== $mime) {
        continue;
    }
    $indexLegacyMedia->execute([
        'file_path' => 'uploads/' . basename($legacyFile),
        'original_name' => basename($legacyFile),
        'mime_type' => $mime,
        'file_size' => filesize($legacyFile),
        'width' => $image[0],
        'height' => $image[1],
    ]);
}
fwrite(STDOUT, "Operations, media library, featured stories, and activity-log schema are ready.\n");
