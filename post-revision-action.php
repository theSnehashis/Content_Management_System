<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$author = require_author();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('dashboard.php');
}
verify_csrf();

$postId = filter_input(INPUT_POST, 'post_id', FILTER_VALIDATE_INT);
$revisionId = filter_input(INPUT_POST, 'revision_id', FILTER_VALIDATE_INT);
if (!$postId || !$revisionId) {
    flash('error', 'That revision could not be restored.');
    redirect('dashboard.php');
}

$editorialAccess = author_can_manage_posts($author['id']);
$connection = db();
$connection->beginTransaction();
$postQuery = $connection->prepare('SELECT * FROM posts WHERE id = :id FOR UPDATE');
$postQuery->execute(['id' => $postId]);
$post = $postQuery->fetch();
if (!$post || (!$editorialAccess && (int) $post['author_id'] !== (int) $author['id'])) {
    $connection->rollBack();
    forbidden();
}
$revisionQuery = $connection->prepare('SELECT * FROM post_revisions WHERE id = :revision_id AND post_id = :post_id LIMIT 1');
$revisionQuery->execute(['revision_id' => $revisionId, 'post_id' => $postId]);
$revision = $revisionQuery->fetch();
if (!$revision) {
    $connection->rollBack();
    flash('error', 'That revision could not be found.');
    redirect('post-edit.php?id=' . $postId);
}

record_post_revision($connection, $post, (int) $author['id']);

$restoredStatus = (string) $revision['status'];
if ($restoredStatus === 'trash') {
    $restoredStatus = 'draft';
}
if (!$editorialAccess && in_array($restoredStatus, ['published', 'scheduled'], true)) {
    $restoredStatus = 'pending';
}
$restoredSlug = (string) $revision['slug'];
$slugCheck = $connection->prepare('SELECT id FROM posts WHERE slug = :slug AND id <> :post_id LIMIT 1');
$slugCheck->execute(['slug' => $restoredSlug, 'post_id' => $postId]);
if ($slugCheck->fetch()) {
    $baseSlug = slugify((string) $revision['title']);
    $restoredSlug = $baseSlug . '-restored';
    $suffix = 2;
    do {
        $slugCheck->execute(['slug' => $restoredSlug, 'post_id' => $postId]);
        if (!$slugCheck->fetch()) {
            break;
        }
        $restoredSlug = $baseSlug . '-restored-' . $suffix++;
    } while (true);
}
$update = $connection->prepare(
    'UPDATE posts SET title = :title, slug = :slug, excerpt = :excerpt, content = :content,
        content_format = :content_format, category = :category, status = :status, is_featured = :is_featured,
        featured_image = :featured_image,
        seo_title = :seo_title, meta_description = :meta_description,
        scheduled_at = :scheduled_at, published_at = :published_at, trashed_at = NULL WHERE id = :id'
);
$update->execute([
    'title' => $revision['title'], 'slug' => $restoredSlug, 'excerpt' => $revision['excerpt'],
    'content' => $revision['content'], 'content_format' => $revision['content_format'],
    'category' => $revision['category'], 'status' => $restoredStatus,
    'is_featured' => (int) $revision['is_featured'], 'featured_image' => $revision['featured_image'],
    'seo_title' => $revision['seo_title'], 'meta_description' => $revision['meta_description'],
    'scheduled_at' => $restoredStatus === 'scheduled' ? $revision['scheduled_at'] : null,
    'published_at' => $restoredStatus === 'published' ? $revision['published_at'] : null,
    'id' => $postId,
]);
$revisionCategories = $connection->prepare('SELECT category_id FROM post_revision_categories WHERE revision_id = :revision_id');
$revisionCategories->execute(['revision_id' => $revisionId]);
$categoryIds = array_map('intval', $revisionCategories->fetchAll(PDO::FETCH_COLUMN));
$revisionTags = $connection->prepare('SELECT tag_id FROM post_revision_tags WHERE revision_id = :revision_id');
$revisionTags->execute(['revision_id' => $revisionId]);
$tagIds = array_map('intval', $revisionTags->fetchAll(PDO::FETCH_COLUMN));
save_post_taxonomy($connection, $postId, $categoryIds, $tagIds);
log_activity(
    $connection,
    (int) $author['id'],
    'post_revision_restored',
    'post',
    $postId,
    ['revision_id' => (int) $revisionId]
);
$connection->commit();
flash('success', 'The selected revision has been restored.');
redirect('post-edit.php?id=' . $postId);
