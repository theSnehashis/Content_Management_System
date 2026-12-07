<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

require_admin();
$categories = db()->query(
    'SELECT c.id, c.parent_id, c.name, c.slug, c.description, p.name AS parent_name,
        (SELECT COUNT(*) FROM post_categories pc WHERE pc.category_id = c.id) AS story_count
     FROM categories c LEFT JOIN categories p ON p.id = c.parent_id
     ORDER BY COALESCE(p.name, c.name), c.parent_id IS NOT NULL, c.name'
)->fetchAll();
$tags = db()->query(
    'SELECT t.id, t.name, t.slug, (SELECT COUNT(*) FROM post_tags pt WHERE pt.tag_id = t.id) AS story_count
     FROM tags t ORDER BY t.name'
)->fetchAll();

$pageTitle = 'Categories and tags';
$activePage = 'admin';
require __DIR__ . '/includes/header.php';
?>
<section class="dashboard admin-dashboard">
    <a class="back-link" href="admin.php">← Back to admin dashboard</a>
    <div class="dashboard-list-heading admin-page-heading"><div><p class="eyebrow"><span class="eyebrow-line"></span>Organize the journal</p><h1>Categories &amp; tags</h1><p class="dashboard-welcome">Create the taxonomy authors use to organize and readers use to discover stories.</p></div></div>
    <div class="taxonomy-grid">
        <section class="taxonomy-panel">
            <h2>Categories</h2>
            <form action="admin-taxonomy-action.php" method="post" class="form-stack">
                <?= csrf_field() ?><input type="hidden" name="action" value="save_category">
                <label>Name<input name="name" maxlength="60" required></label>
                <label>Slug <small>Leave blank to generate from the category name.</small><input name="slug" maxlength="140"></label>
                <label>Parent category<select name="parent_id"><option value="">No parent</option><?php foreach ($categories as $category): ?><option value="<?= (int) $category['id'] ?>"><?= h((!empty($category['parent_name']) ? $category['parent_name'] . ' / ' : '') . $category['name']) ?></option><?php endforeach; ?></select></label>
                <label>Description<textarea name="description" maxlength="320" rows="2"></textarea></label>
                <button class="button button-dark" type="submit">Add category</button>
            </form>
            <div class="taxonomy-list">
                <?php foreach ($categories as $category): ?>
                    <article class="taxonomy-item">
                        <form action="admin-taxonomy-action.php" method="post" class="taxonomy-edit-form">
                            <?= csrf_field() ?><input type="hidden" name="action" value="save_category"><input type="hidden" name="id" value="<?= (int) $category['id'] ?>">
                            <label>Name<input name="name" value="<?= h((string) $category['name']) ?>" maxlength="60" required></label>
                            <label>Slug<input name="slug" value="<?= h((string) $category['slug']) ?>" maxlength="140"></label>
                            <label>Parent<select name="parent_id"><option value="">No parent</option><?php foreach ($categories as $parent): if ((int) $parent['id'] !== (int) $category['id']): ?><option value="<?= (int) $parent['id'] ?>" <?= (int) ($category['parent_id'] ?? 0) === (int) $parent['id'] ? 'selected' : '' ?>><?= h((string) $parent['name']) ?></option><?php endif; endforeach; ?></select></label>
                            <label>Description<textarea name="description" maxlength="320" rows="2"><?= h((string) $category['description']) ?></textarea></label>
                            <button class="icon-action" type="submit">Save changes</button>
                        </form>
                        <form action="admin-taxonomy-action.php" method="post" onsubmit="return confirm('Delete this category? Stories themselves will not be deleted.');"><?= csrf_field() ?><input type="hidden" name="action" value="delete_category"><input type="hidden" name="id" value="<?= (int) $category['id'] ?>"><button class="icon-action delete-action" type="submit">Delete</button></form>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
        <section class="taxonomy-panel">
            <h2>Tags</h2>
            <form action="admin-taxonomy-action.php" method="post" class="form-stack">
                <?= csrf_field() ?><input type="hidden" name="action" value="save_tag">
                <label>Name<input name="name" maxlength="80" required></label>
                <label>Slug <small>Leave blank to generate from the tag name.</small><input name="slug" maxlength="120"></label>
                <button class="button button-dark" type="submit">Add tag</button>
            </form>
            <div class="taxonomy-list">
                <?php foreach ($tags as $tag): ?>
                    <article class="taxonomy-item">
                        <form action="admin-taxonomy-action.php" method="post" class="taxonomy-edit-form"><?= csrf_field() ?><input type="hidden" name="action" value="save_tag"><input type="hidden" name="id" value="<?= (int) $tag['id'] ?>"><label>Name<input name="name" value="<?= h((string) $tag['name']) ?>" maxlength="80" required></label><label>Slug<input name="slug" value="<?= h((string) $tag['slug']) ?>" maxlength="120"></label><button class="icon-action" type="submit">Save changes</button></form>
                        <small><?= (int) $tag['story_count'] ?> stories</small>
                        <form action="admin-taxonomy-action.php" method="post" onsubmit="return confirm('Delete this tag from all stories?');"><?= csrf_field() ?><input type="hidden" name="action" value="delete_tag"><input type="hidden" name="id" value="<?= (int) $tag['id'] ?>"><button class="icon-action delete-action" type="submit">Delete</button></form>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
