<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/includes/bootstrap.php';

db()->exec(
    "CREATE TABLE IF NOT EXISTS post_read_sessions (
        viewer_key CHAR(64) NOT NULL,
        post_id INT UNSIGNED NOT NULL,
        reading_session CHAR(32) NOT NULL,
        seconds_read INT UNSIGNED NOT NULL DEFAULT 0,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (viewer_key, post_id, reading_session),
        KEY idx_post_read_sessions_post_updated (post_id, updated_at),
        CONSTRAINT fk_post_read_sessions_post FOREIGN KEY (post_id)
            REFERENCES posts (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);
fwrite(STDOUT, "Persistent article reading-time table is ready.\n");
