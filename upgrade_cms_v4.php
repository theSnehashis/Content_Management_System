<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/includes/bootstrap.php';
$pdo = db();

$addColumn = static function (PDO $pdo, string $table, string $column, string $definition): void {
    $check = $pdo->prepare(
        'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c'
    );
    $check->execute(['t' => $table, 'c' => $column]);
    if ((int) $check->fetchColumn() === 0) {
        $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
        echo "Added column {$table}.{$column}\n";
    }
};

// Posts: monetization, i18n, social captions, edit locking
$addColumn($pdo, 'posts', 'access_level', "ENUM('free','members') NOT NULL DEFAULT 'free' AFTER `is_featured`");
$addColumn($pdo, 'posts', 'lang', "VARCHAR(10) NOT NULL DEFAULT 'en' AFTER `access_level`");
$addColumn($pdo, 'posts', 'social_twitter_copy', "VARCHAR(280) NOT NULL DEFAULT '' AFTER `meta_description`");
$addColumn($pdo, 'posts', 'social_linkedin_copy', "VARCHAR(500) NOT NULL DEFAULT '' AFTER `social_twitter_copy`");
$addColumn($pdo, 'posts', 'locked_by', "INT UNSIGNED DEFAULT NULL AFTER `trashed_at`");
$addColumn($pdo, 'posts', 'locked_at', "DATETIME DEFAULT NULL AFTER `locked_by`");

// Authors: membership flag
$addColumn($pdo, 'authors', 'is_member', "TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_active`");

// Homepage drag-and-drop layout builder blocks
$pdo->exec("CREATE TABLE IF NOT EXISTS homepage_blocks (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    block_key VARCHAR(40) NOT NULL,
    label VARCHAR(100) NOT NULL,
    is_enabled TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_homepage_block_key (block_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

if ((int) $pdo->query('SELECT COUNT(*) FROM homepage_blocks')->fetchColumn() === 0) {
    $ins = $pdo->prepare('INSERT INTO homepage_blocks (block_key, label, is_enabled, sort_order) VALUES (?, ?, 1, ?)');
    foreach ([
        ['masthead', 'Editorial Masthead Hero', 1],
        ['topics', 'Quick Topics Pill Strip', 2],
        ['most_read', 'Most Read Section', 3],
        ['featured', 'Editor Picks Showcase', 4],
        ['latest', 'Latest Stories & Filter Bar', 5],
        ['interlude', 'Editorial Pull-Quote Interlude', 6],
    ] as $b) {
        $ins->execute($b);
    }
    echo "Seeded homepage_blocks.\n";
}

echo "CMS v4 migration complete!\n";
