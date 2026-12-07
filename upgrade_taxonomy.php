<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/includes/bootstrap.php';

$statements = [
    "CREATE TABLE IF NOT EXISTS categories (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        parent_id INT UNSIGNED DEFAULT NULL,
        name VARCHAR(100) NOT NULL,
        slug VARCHAR(140) NOT NULL,
        description VARCHAR(320) NOT NULL DEFAULT '',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id), UNIQUE KEY uq_categories_name (name), UNIQUE KEY uq_categories_slug (slug),
        KEY idx_categories_parent (parent_id),
        CONSTRAINT fk_categories_parent FOREIGN KEY (parent_id) REFERENCES categories (id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    "CREATE TABLE IF NOT EXISTS tags (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT, name VARCHAR(80) NOT NULL, slug VARCHAR(120) NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (id),
        UNIQUE KEY uq_tags_name (name), UNIQUE KEY uq_tags_slug (slug)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    "CREATE TABLE IF NOT EXISTS post_categories (
        post_id INT UNSIGNED NOT NULL, category_id INT UNSIGNED NOT NULL, PRIMARY KEY (post_id, category_id),
        KEY idx_post_categories_category (category_id, post_id),
        CONSTRAINT fk_post_categories_post FOREIGN KEY (post_id) REFERENCES posts (id) ON DELETE CASCADE,
        CONSTRAINT fk_post_categories_category FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    "CREATE TABLE IF NOT EXISTS post_tags (
        post_id INT UNSIGNED NOT NULL, tag_id INT UNSIGNED NOT NULL, PRIMARY KEY (post_id, tag_id),
        KEY idx_post_tags_tag (tag_id, post_id),
        CONSTRAINT fk_post_tags_post FOREIGN KEY (post_id) REFERENCES posts (id) ON DELETE CASCADE,
        CONSTRAINT fk_post_tags_tag FOREIGN KEY (tag_id) REFERENCES tags (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    "CREATE TABLE IF NOT EXISTS post_revision_categories (
        revision_id BIGINT UNSIGNED NOT NULL, category_id INT UNSIGNED NOT NULL,
        PRIMARY KEY (revision_id, category_id),
        CONSTRAINT fk_revision_categories_revision FOREIGN KEY (revision_id) REFERENCES post_revisions (id) ON DELETE CASCADE,
        CONSTRAINT fk_revision_categories_category FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    "CREATE TABLE IF NOT EXISTS post_revision_tags (
        revision_id BIGINT UNSIGNED NOT NULL, tag_id INT UNSIGNED NOT NULL,
        PRIMARY KEY (revision_id, tag_id),
        CONSTRAINT fk_revision_tags_revision FOREIGN KEY (revision_id) REFERENCES post_revisions (id) ON DELETE CASCADE,
        CONSTRAINT fk_revision_tags_tag FOREIGN KEY (tag_id) REFERENCES tags (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
];
foreach ($statements as $statement) {
    db()->exec($statement);
}

$connection = db();
$connection->beginTransaction();
$connection->exec("INSERT IGNORE INTO categories (name, slug) VALUES ('Journal', 'journal')");
$legacyCategories = $connection->query("SELECT DISTINCT category FROM posts WHERE TRIM(category) <> ''")->fetchAll(PDO::FETCH_COLUMN);
$insertCategory = $connection->prepare('INSERT IGNORE INTO categories (name, slug) VALUES (:name, :slug)');
foreach ($legacyCategories as $name) {
    $name = trim((string) $name);
    if ($name === '') {
        continue;
    }
    $baseSlug = slugify($name);
    $slug = $baseSlug;
    $suffix = 2;
    while (true) {
        $check = $connection->prepare('SELECT id FROM categories WHERE slug = :slug AND name <> :name LIMIT 1');
        $check->execute(['slug' => $slug, 'name' => $name]);
        if (!$check->fetchColumn()) {
            break;
        }
        $slug = $baseSlug . '-' . $suffix++;
    }
    $insertCategory->execute(['name' => $name, 'slug' => $slug]);
}

$connection->exec(
    'INSERT IGNORE INTO post_categories (post_id, category_id)
     SELECT p.id, c.id FROM posts p JOIN categories c ON c.name = p.category'
);
$connection->exec(
    'INSERT IGNORE INTO post_revision_categories (revision_id, category_id)
     SELECT r.id, c.id FROM post_revisions r JOIN categories c ON c.name = r.category'
);
$connection->commit();
fwrite(STDOUT, "Taxonomy schema is ready and legacy categories were linked.\n");
