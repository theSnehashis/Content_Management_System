<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/includes/bootstrap.php';

db()->exec(
    "CREATE TABLE IF NOT EXISTS newsletter_subscribers (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        email VARCHAR(190) NOT NULL,
        status ENUM('pending', 'active', 'unsubscribed') NOT NULL DEFAULT 'pending',
        confirm_token_hash CHAR(64) DEFAULT NULL,
        unsubscribe_token_hash CHAR(64) DEFAULT NULL,
        token_expires_at DATETIME DEFAULT NULL,
        confirmation_sent_at DATETIME DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        confirmed_at DATETIME DEFAULT NULL,
        unsubscribed_at DATETIME DEFAULT NULL,
        PRIMARY KEY (id), UNIQUE KEY uq_newsletter_email (email),
        UNIQUE KEY uq_newsletter_confirm_token (confirm_token_hash),
        UNIQUE KEY uq_newsletter_unsubscribe_token (unsubscribe_token_hash),
        KEY idx_newsletter_status_created (status, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);
$columns = db()->query('SHOW COLUMNS FROM newsletter_subscribers')->fetchAll(PDO::FETCH_COLUMN);
if (!in_array('confirmation_sent_at', $columns, true)) {
    db()->exec('ALTER TABLE newsletter_subscribers ADD COLUMN confirmation_sent_at DATETIME DEFAULT NULL AFTER token_expires_at');
}
fwrite(STDOUT, "Newsletter subscriber table is ready.\n");
