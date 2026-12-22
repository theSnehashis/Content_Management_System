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

$addIndex = static function (PDO $pdo, string $table, string $indexName, string $sql): void {
    $check = $pdo->prepare(
        'SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND INDEX_NAME = :i'
    );
    $check->execute(['t' => $table, 'i' => $indexName]);
    if ((int) $check->fetchColumn() === 0) {
        $pdo->exec($sql);
        echo "Added index {$table}.{$indexName}\n";
    }
};

// Authors: public slug, avatar, socials, email preferences, 2FA TOTP
$addColumn($pdo, 'authors', 'slug', "VARCHAR(120) DEFAULT NULL AFTER `name`");
$addColumn($pdo, 'authors', 'avatar_path', "VARCHAR(255) NOT NULL DEFAULT '' AFTER `website`");
$addColumn($pdo, 'authors', 'social_twitter', "VARCHAR(190) NOT NULL DEFAULT '' AFTER `avatar_path`");
$addColumn($pdo, 'authors', 'social_instagram', "VARCHAR(190) NOT NULL DEFAULT '' AFTER `social_twitter`");
$addColumn($pdo, 'authors', 'email_digest_opt_in', "TINYINT(1) NOT NULL DEFAULT 1 AFTER `social_instagram`");
$addColumn($pdo, 'authors', 'totp_secret', "VARCHAR(64) DEFAULT NULL AFTER `email_digest_opt_in`");
$addColumn($pdo, 'authors', 'totp_enabled', "TINYINT(1) NOT NULL DEFAULT 0 AFTER `totp_secret`");
$addIndex($pdo, 'authors', 'uq_authors_slug', 'ALTER TABLE authors ADD UNIQUE KEY uq_authors_slug (slug)');

// Populate missing author slugs
$authors = $pdo->query("SELECT id, name FROM authors WHERE slug IS NULL OR slug = ''")->fetchAll();
foreach ($authors as $a) {
    $base = slugify((string) $a['name']);
    $slug = $base;
    $suffix = 2;
    while (true) {
        $q = $pdo->prepare('SELECT 1 FROM authors WHERE slug = ? AND id <> ? LIMIT 1');
        $q->execute([$slug, $a['id']]);
        if (!$q->fetchColumn()) break;
        $slug = $base . '-' . $suffix++;
    }
    $pdo->prepare('UPDATE authors SET slug = ? WHERE id = ?')->execute([$slug, $a['id']]);
    echo "Generated author slug: {$slug}\n";
}

// Media files: alt text, title, caption, focal point, folder
$addColumn($pdo, 'media_files', 'title', "VARCHAR(180) NOT NULL DEFAULT '' AFTER `original_name`");
$addColumn($pdo, 'media_files', 'alt_text', "VARCHAR(255) NOT NULL DEFAULT '' AFTER `title`");
$addColumn($pdo, 'media_files', 'caption', "VARCHAR(320) NOT NULL DEFAULT '' AFTER `alt_text`");
$addColumn($pdo, 'media_files', 'focal_x', "TINYINT UNSIGNED NOT NULL DEFAULT 50 AFTER `caption`");
$addColumn($pdo, 'media_files', 'focal_y', "TINYINT UNSIGNED NOT NULL DEFAULT 50 AFTER `focal_x`");
$addColumn($pdo, 'media_files', 'folder', "VARCHAR(60) NOT NULL DEFAULT 'general' AFTER `focal_y`");

// Posts: FULLTEXT index for fast relevance search
$addIndex($pdo, 'posts', 'ft_posts_search', 'ALTER TABLE posts ADD FULLTEXT KEY ft_posts_search (title, excerpt, content)');

// Editorial Review Notes (internal comments on submissions)
$pdo->exec("CREATE TABLE IF NOT EXISTS post_review_notes (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    post_id INT UNSIGNED NOT NULL,
    author_id INT UNSIGNED DEFAULT NULL,
    note TEXT NOT NULL,
    decision ENUM('comment','changes_requested','approved') NOT NULL DEFAULT 'comment',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_review_notes_post (post_id, created_at),
    CONSTRAINT fk_review_notes_post FOREIGN KEY (post_id) REFERENCES posts (id) ON DELETE CASCADE,
    CONSTRAINT fk_review_notes_author FOREIGN KEY (author_id) REFERENCES authors (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

// Static Pages CMS
$pdo->exec("CREATE TABLE IF NOT EXISTS pages (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    title VARCHAR(180) NOT NULL,
    slug VARCHAR(180) NOT NULL,
    content MEDIUMTEXT NOT NULL,
    meta_description VARCHAR(320) NOT NULL DEFAULT '',
    status ENUM('draft','published') NOT NULL DEFAULT 'published',
    author_id INT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pages_slug (slug),
    CONSTRAINT fk_pages_author FOREIGN KEY (author_id) REFERENCES authors (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

// Navigation Menus
$pdo->exec("CREATE TABLE IF NOT EXISTS menu_items (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    location ENUM('header','footer') NOT NULL DEFAULT 'header',
    label VARCHAR(80) NOT NULL,
    url VARCHAR(255) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    is_visible TINYINT(1) NOT NULL DEFAULT 1,
    open_new_tab TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_menu_location_order (location, is_visible, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

// Series / Collections
$pdo->exec("CREATE TABLE IF NOT EXISTS series (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    title VARCHAR(160) NOT NULL,
    slug VARCHAR(180) NOT NULL,
    description VARCHAR(500) NOT NULL DEFAULT '',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_series_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$addColumn($pdo, 'posts', 'series_id', "INT UNSIGNED DEFAULT NULL AFTER `category`");
$addColumn($pdo, 'posts', 'series_order', "INT UNSIGNED NOT NULL DEFAULT 1 AFTER `series_id`");

// Redirect Manager (301/302)
$pdo->exec("CREATE TABLE IF NOT EXISTS redirects (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    source_path VARCHAR(255) NOT NULL,
    target_path VARCHAR(255) NOT NULL,
    status_code SMALLINT UNSIGNED NOT NULL DEFAULT 301,
    hit_count INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_redirects_source (source_path)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

// Newsletter Campaigns
$pdo->exec("CREATE TABLE IF NOT EXISTS newsletter_campaigns (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    subject VARCHAR(200) NOT NULL,
    body MEDIUMTEXT NOT NULL,
    status ENUM('draft','queued','sent') NOT NULL DEFAULT 'draft',
    recipient_count INT UNSIGNED NOT NULL DEFAULT 0,
    created_by INT UNSIGNED DEFAULT NULL,
    sent_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_campaigns_status (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

// Outbound Webhooks
$pdo->exec("CREATE TABLE IF NOT EXISTS webhooks (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    event_name VARCHAR(60) NOT NULL DEFAULT 'post.published',
    target_url VARCHAR(500) NOT NULL,
    secret VARCHAR(128) NOT NULL DEFAULT '',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_status SMALLINT UNSIGNED DEFAULT NULL,
    last_triggered_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

// Rate Limiting
$pdo->exec("CREATE TABLE IF NOT EXISTS rate_limits (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rate_key VARCHAR(190) NOT NULL,
    action VARCHAR(60) NOT NULL,
    ip_hash CHAR(64) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_rate_lookup (rate_key, action, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

// Active User Sessions
$pdo->exec("CREATE TABLE IF NOT EXISTS user_sessions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    session_hash CHAR(64) NOT NULL,
    user_agent VARCHAR(255) NOT NULL DEFAULT '',
    ip_masked VARCHAR(64) NOT NULL DEFAULT '',
    last_seen_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_user_sessions_hash (session_hash),
    KEY idx_user_sessions_user (user_id, last_seen_at),
    CONSTRAINT fk_user_sessions_user FOREIGN KEY (user_id) REFERENCES authors (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

// Headless REST API Keys
$pdo->exec("CREATE TABLE IF NOT EXISTS api_keys (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    key_prefix VARCHAR(16) NOT NULL,
    key_hash CHAR(64) NOT NULL,
    created_by INT UNSIGNED DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_used_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_api_keys_hash (key_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

// Seed default static pages (if empty)
if ((int) $pdo->query('SELECT COUNT(*) FROM pages')->fetchColumn() === 0) {
    $firstAuthorId = (int) $pdo->query('SELECT id FROM authors ORDER BY id ASC LIMIT 1')->fetchColumn() ?: null;
    $seedPages = [
        ['About Fieldnotes', 'about', '<h2>An independent journal</h2><p>Fieldnotes is a calm home for long-form essays on places, craft, culture, and deliberate living. We publish thoughtful writing meant to be read slowly and revisited often.</p><h2>Our editorial promise</h2><p>Every story is reviewed by our editorial desk before publication. No popups, no noisy trackers—just generous typography and enduring ideas.</p>', 'Learn about Fieldnotes, our editorial mission, and how we publish.'],
        ['Editorial Guidelines', 'editorial-guidelines', '<h2>What we publish</h2><p>We welcome original essays between 600 and 2,500 words about architecture, design, craft, travel, literature, and everyday observation.</p><h2>Submission process</h2><p>Register for an author account, draft privately in the studio, and submit for review. Editors may leave private feedback notes before approving publication.</p>', 'Guidelines for contributing original essays to Fieldnotes.'],
        ['Privacy Policy', 'privacy', '<h2>Your privacy matters</h2><p>We store only what is required to run your account, moderate comments, save reading lists, and send newsletters you explicitly confirm.</p><p>You may unsubscribe from email newsletters or remove your account at any time.</p>', 'How Fieldnotes collects, uses, and protects reader information.'],
    ];
    $ins = $pdo->prepare('INSERT INTO pages (title, slug, content, meta_description, status, author_id) VALUES (?, ?, ?, ?, "published", ?)');
    foreach ($seedPages as [$t, $s, $c, $m]) {
        $ins->execute([$t, $s, $c, $m, $firstAuthorId]);
    }
    echo "Seeded 3 static pages.\n";
}

// Seed default menu items (if empty)
if ((int) $pdo->query('SELECT COUNT(*) FROM menu_items')->fetchColumn() === 0) {
    $ins = $pdo->prepare('INSERT INTO menu_items (location, label, url, sort_order, is_visible) VALUES (?, ?, ?, ?, 1)');
    $defaults = [
        ['header', 'Stories', 'index.php', 1],
        ['header', 'About', 'page/about/', 2],
        ['footer', 'All stories', 'index.php', 1],
        ['footer', 'About', 'page/about/', 2],
        ['footer', 'Editorial Guidelines', 'page/editorial-guidelines/', 3],
        ['footer', 'Privacy Policy', 'page/privacy/', 4],
        ['footer', 'RSS feed', 'feed.xml', 5],
        ['footer', 'Sitemap', 'sitemap.xml', 6],
    ];
    foreach ($defaults as $item) {
        $ins->execute($item);
    }
    echo "Seeded default navigation menus.\n";
}

// Seed a sample Series (if empty)
if ((int) $pdo->query('SELECT COUNT(*) FROM series')->fetchColumn() === 0) {
    $pdo->prepare('INSERT INTO series (title, slug, description) VALUES (?, ?, ?)')->execute([
        'Notes on Slow Living',
        'notes-on-slow-living',
        'A three-part editorial series on attention, craft, and deliberate daily rituals.',
    ]);
    $seriesId = (int) $pdo->lastInsertId();
    $order = 1;
    foreach (['morning-light-in-kyoto', 'the-patience-of-sourdough', 'listening-on-vinyl'] as $slug) {
        $pdo->prepare('UPDATE posts SET series_id = ?, series_order = ? WHERE slug = ?')->execute([$seriesId, $order++, $slug]);
    }
    echo "Seeded sample series with 3 stories.\n";
}

echo "CMS v3 migration complete!\n";
