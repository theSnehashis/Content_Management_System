<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$admin = require_admin();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? 'save');

    if ($action === 'delete') {
        $id = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT);
        if ($id && $id > 0) {
            $pdo->prepare('DELETE FROM pages WHERE id = ?')->execute([$id]);
            log_activity($pdo, (int) $admin['id'], 'page_deleted', 'page', (int) $id);
            cache_invalidate();
            flash('success', 'Static page deleted.');
        }
        redirect('admin-pages.php');
    }

    $id = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT) ?: 0;
    $title = trim((string) ($_POST['title'] ?? ''));
    $rawSlug = trim((string) ($_POST['slug'] ?? ''));
    $slug = slugify($rawSlug !== '' ? $rawSlug : $title);
    $content = sanitize_article_html((string) ($_POST['content'] ?? ''));
    $metaDesc = trim((string) ($_POST['meta_description'] ?? ''));
    $status = in_array($_POST['status'] ?? '', ['draft', 'published'], true) ? (string) $_POST['status'] : 'published';

    if ($title === '') {
        flash('error', 'Enter a page title.');
        redirect('admin-pages.php' . ($id ? '?edit=' . $id : ''));
    }

    if ($id > 0) {
        $prev = $pdo->prepare('SELECT slug FROM pages WHERE id = ?');
        $prev->execute([$id]);
        $oldSlug = (string) $prev->fetchColumn();
        $pdo->prepare('UPDATE pages SET title = ?, slug = ?, content = ?, meta_description = ?, status = ? WHERE id = ?')
            ->execute([$title, $slug, $content, $metaDesc, $status, $id]);
        if ($oldSlug !== '' && $oldSlug !== $slug) {
            record_redirect('/page/' . $oldSlug . '/', '/page/' . $slug . '/', 301);
        }
        log_activity($pdo, (int) $admin['id'], 'page_updated', 'page', $id, ['slug' => $slug]);
        flash('success', 'Page updated.');
    } else {
        $pdo->prepare('INSERT INTO pages (title, slug, content, meta_description, status, author_id) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$title, $slug, $content, $metaDesc, $status, $admin['id']]);
        $newId = (int) $pdo->lastInsertId();
        log_activity($pdo, (int) $admin['id'], 'page_created', 'page', $newId, ['slug' => $slug]);
        flash('success', 'Static page created.');
    }
    cache_invalidate();
    redirect('admin-pages.php');
}

$editing = null;
if (isset($_GET['edit'])) {
    $editId = (int) $_GET['edit'];
    $st = $pdo->prepare('SELECT * FROM pages WHERE id = ? LIMIT 1');
    $st->execute([$editId]);
    $editing = $st->fetch() ?: null;
}

$pages = $pdo->query('SELECT * FROM pages ORDER BY updated_at DESC, id DESC')->fetchAll();

$pageTitle = 'Static pages';
$activePage = 'admin';
require __DIR__ . '/includes/header.php';
?>
<section class="dashboard admin-dashboard">
    <a class="back-link" href="admin.php">← Back to admin dashboard</a>
    <div class="dashboard-list-heading admin-page-heading">
        <div>
            <p class="eyebrow"><span class="eyebrow-line"></span>Content types</p>
            <h1>Static pages</h1>
            <p class="dashboard-welcome">Manage About, Editorial Guidelines, Privacy Policy, and any custom pages without editing code.</p>
        </div>
    </div>

    <div class="taxonomy-grid">
        <div class="taxonomy-panel">
            <h2><?= $editing ? 'Edit page' : 'Create new page' ?></h2>
            <form method="post" action="admin-pages.php" class="form-stack">
                <?= csrf_field() ?>
                <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int) $editing['id'] ?>"><?php endif; ?>
                <label>Page title<input name="title" maxlength="180" value="<?= h((string) ($editing['title'] ?? '')) ?>" required></label>
                <label>URL slug <small>e.g. about, contact, terms</small><input name="slug" maxlength="180" value="<?= h((string) ($editing['slug'] ?? '')) ?>" placeholder="auto-generated-from-title"></label>
                <label>Status<select name="status"><option value="published" <?= ($editing['status'] ?? 'published') === 'published' ? 'selected' : '' ?>>Published</option><option value="draft" <?= ($editing['status'] ?? '') === 'draft' ? 'selected' : '' ?>>Draft</option></select></label>
                <label>Meta description<textarea name="meta_description" rows="2" maxlength="320"><?= h((string) ($editing['meta_description'] ?? '')) ?></textarea></label>
                <label>Page content (HTML allowed)<textarea name="content" rows="10" required><?= h((string) ($editing['content'] ?? '')) ?></textarea></label>
                <div class="form-actions-inline">
                    <button class="button button-dark" type="submit"><?= $editing ? 'Save changes' : 'Create page' ?> ↗</button>
                    <?php if ($editing): ?><a class="button button-outline" href="admin-pages.php">Cancel</a><?php endif; ?>
                </div>
            </form>
        </div>

        <div class="taxonomy-panel">
            <h2>Existing pages (<?= count($pages) ?>)</h2>
            <?php if ($pages === []): ?><p class="field-help">No static pages yet.</p><?php else: ?>
                <div class="post-table-wrap">
                    <table class="post-table">
                        <thead><tr><th>Title</th><th>Status</th><th>Actions</th></tr></thead>
                        <tbody>
                        <?php foreach ($pages as $p): ?>
                            <tr>
                                <td><strong><?= h((string) $p['title']) ?></strong><br><small>/page/<?= h((string) $p['slug']) ?>/</small></td>
                                <td><span class="status-pill status-<?= h((string) $p['status']) ?>"><?= h(ucfirst((string) $p['status'])) ?></span></td>
                                <td class="table-actions">
                                    <?php if ($p['status'] === 'published'): ?><a class="icon-action" href="<?= h(page_url((string) $p['slug'])) ?>" target="_blank" rel="noopener">View</a><?php endif; ?>
                                    <a class="icon-action" href="admin-pages.php?edit=<?= (int) $p['id'] ?>">Edit</a>
                                    <form method="post" action="admin-pages.php" onsubmit="return confirm('Delete this page?');">
                                        <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                        <button class="icon-action delete-action" type="submit">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
