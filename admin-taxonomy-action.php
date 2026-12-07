<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

require_admin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('admin-taxonomy.php');
}
verify_csrf();

$action = (string) ($_POST['action'] ?? '');
$connection = db();
if ($action === 'save_category') {
    $id = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT);
    $name = trim((string) ($_POST['name'] ?? ''));
    $description = trim((string) ($_POST['description'] ?? ''));
    $slug = slugify(trim((string) ($_POST['slug'] ?? '')) ?: $name);
    $parentId = filter_var($_POST['parent_id'] ?? '', FILTER_VALIDATE_INT);
    $parentId = $parentId === false || $parentId < 1 ? null : $parentId;
    if ($name === '' || strlen($name) > 60 || strlen($description) > 320 || strlen($slug) > 140) {
        flash('error', 'Category name, slug, or description is empty or too long.');
        redirect('admin-taxonomy.php');
    }
    $nameQuery = $connection->prepare(
        'SELECT id FROM categories WHERE name = :name' . ($id !== false && $id > 0 ? ' AND id <> :id' : '') . ' LIMIT 1'
    );
    $nameParams = ['name' => $name];
    $connection->beginTransaction();
    if ($id !== false && $id > 0) {
        $nameParams['id'] = $id;
    }
    $nameQuery->execute($nameParams);
    if ($nameQuery->fetchColumn()) {
        flash('error', 'A category with that name already exists.');
        redirect('admin-taxonomy.php');
    }
    if ($parentId !== null) {
        $parentQuery = $connection->prepare('SELECT parent_id FROM categories WHERE id = :id LIMIT 1');
        $cursor = $parentId;
        while ($cursor !== null) {
            if ($id !== false && $cursor === $id) {
                flash('error', 'A category cannot be its own parent or a descendant of itself.');
                redirect('admin-taxonomy.php');
            }
            $parentQuery->execute(['id' => $cursor]);
            $parent = $parentQuery->fetch();
            if (!$parent) {
                flash('error', 'Choose an existing parent category.');
                redirect('admin-taxonomy.php');
            }
            $cursor = $parent['parent_id'] !== null ? (int) $parent['parent_id'] : null;
        }
    }
    $slugBase = $slug;
    $suffix = 2;
    do {
        $slugQuery = $connection->prepare(
            'SELECT id FROM categories WHERE slug = :slug' . ($id !== false && $id > 0 ? ' AND id <> :id' : '') . ' LIMIT 1'
        );
        $slugParams = ['slug' => $slug];
        if ($id !== false && $id > 0) {
            $slugParams['id'] = $id;
        }
        $slugQuery->execute($slugParams);
        if (!$slugQuery->fetchColumn()) {
            break;
        }
        $slug = $slugBase . '-' . $suffix++;
    } while (true);

    if ($id !== false && $id > 0) {
        $save = $connection->prepare(
            'UPDATE categories SET name = :name, slug = :slug, description = :description, parent_id = :parent_id WHERE id = :id'
        );
        $save->execute(['name' => $name, 'slug' => $slug, 'description' => $description, 'parent_id' => $parentId, 'id' => $id]);
        $categoryId = (int) $id;
    } else {
        $save = $connection->prepare(
            'INSERT INTO categories (name, slug, description, parent_id) VALUES (:name, :slug, :description, :parent_id)'
        );
        $save->execute(['name' => $name, 'slug' => $slug, 'description' => $description, 'parent_id' => $parentId]);
        $categoryId = (int) $connection->lastInsertId();
    }
    log_activity($connection, (int) current_author()['id'], 'category_saved', 'category', $categoryId, ['name' => $name]);
    $connection->commit();
    flash('success', 'Category saved.');
} elseif ($action === 'delete_category') {
    $id = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT);
    if (!$id || $id < 1) {
        flash('error', 'Choose a category to delete.');
        redirect('admin-taxonomy.php');
    }
    $find = $connection->prepare('SELECT name FROM categories WHERE id = :id LIMIT 1');
    $find->execute(['id' => $id]);
    $categoryName = $find->fetchColumn();
    if ($categoryName === false) {
        flash('error', 'That category no longer exists.');
        redirect('admin-taxonomy.php');
    }
    $fallback = $connection->prepare('SELECT name FROM categories WHERE id <> :id ORDER BY id LIMIT 1');
    $fallback->execute(['id' => $id]);
    $fallbackName = $fallback->fetchColumn();
    if ($fallbackName === false) {
        flash('error', 'Keep at least one category available for stories.');
        redirect('admin-taxonomy.php');
    }
    $connection->beginTransaction();
    $updatePosts = $connection->prepare('UPDATE posts SET category = :fallback WHERE category = :category');
    $updatePosts->execute(['fallback' => $fallbackName, 'category' => $categoryName]);
    $updateRevisions = $connection->prepare('UPDATE post_revisions SET category = :fallback WHERE category = :category');
    $updateRevisions->execute(['fallback' => $fallbackName, 'category' => $categoryName]);
    $delete = $connection->prepare('DELETE FROM categories WHERE id = :id');
    $delete->execute(['id' => $id]);
    log_activity($connection, (int) current_author()['id'], 'category_deleted', 'category', (int) $id, ['name' => $categoryName]);
    $connection->commit();
    flash('success', 'Category deleted. Its linked stories remain in the journal.');
} elseif ($action === 'save_tag') {
    $id = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT);
    $name = trim((string) ($_POST['name'] ?? ''));
    $slug = slugify(trim((string) ($_POST['slug'] ?? '')) ?: $name);
    if ($name === '' || strlen($name) > 80 || strlen($slug) > 120) {
        flash('error', 'Tag name or slug is empty or too long.');
        redirect('admin-taxonomy.php');
    }
    $nameQuery = $connection->prepare(
        'SELECT id FROM tags WHERE name = :name' . ($id !== false && $id > 0 ? ' AND id <> :id' : '') . ' LIMIT 1'
    );
    $nameParams = ['name' => $name];
    $connection->beginTransaction();
    if ($id !== false && $id > 0) {
        $nameParams['id'] = $id;
    }
    $nameQuery->execute($nameParams);
    if ($nameQuery->fetchColumn()) {
        flash('error', 'A tag with that name already exists.');
        redirect('admin-taxonomy.php');
    }
    $slugBase = $slug;
    $suffix = 2;
    do {
        $slugQuery = $connection->prepare(
            'SELECT id FROM tags WHERE slug = :slug' . ($id !== false && $id > 0 ? ' AND id <> :id' : '') . ' LIMIT 1'
        );
        $slugParams = ['slug' => $slug];
        if ($id !== false && $id > 0) {
            $slugParams['id'] = $id;
        }
        $slugQuery->execute($slugParams);
        if (!$slugQuery->fetchColumn()) {
            break;
        }
        $slug = $slugBase . '-' . $suffix++;
    } while (true);
    if ($id !== false && $id > 0) {
        $save = $connection->prepare('UPDATE tags SET name = :name, slug = :slug WHERE id = :id');
        $save->execute(['name' => $name, 'slug' => $slug, 'id' => $id]);
        $tagId = (int) $id;
    } else {
        $save = $connection->prepare('INSERT INTO tags (name, slug) VALUES (:name, :slug)');
        $save->execute(['name' => $name, 'slug' => $slug]);
        $tagId = (int) $connection->lastInsertId();
    }
    log_activity($connection, (int) current_author()['id'], 'tag_saved', 'tag', $tagId, ['name' => $name]);
    $connection->commit();
    flash('success', 'Tag saved.');
} elseif ($action === 'delete_tag') {
    $id = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT);
    if (!$id || $id < 1) {
        flash('error', 'Choose a tag to delete.');
        redirect('admin-taxonomy.php');
    }
    $connection->beginTransaction();
    $delete = $connection->prepare('DELETE FROM tags WHERE id = :id');
    $delete->execute(['id' => $id]);
    if ($delete->rowCount() !== 1) {
        $connection->rollBack();
        flash('error', 'That tag no longer exists.');
        redirect('admin-taxonomy.php');
    }
    log_activity($connection, (int) current_author()['id'], 'tag_deleted', 'tag', (int) $id);
    $connection->commit();
    flash('success', 'Tag deleted.');
} else {
    flash('error', 'That taxonomy action is not supported.');
}
redirect('admin-taxonomy.php');
