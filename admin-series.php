<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$editor = require_editor();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? 'create');
    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare('UPDATE posts SET series_id = NULL WHERE series_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM series WHERE id = ?')->execute([$id]);
        flash('success', 'Series removed.');
    } else {
        $title = trim((string) ($_POST['title'] ?? ''));
        $slug = slugify((string) ($_POST['slug'] ?: $title));
        $desc = trim((string) ($_POST['description'] ?? ''));
        if ($title === '') {
            flash('error', 'Enter a series title.');
        } else {
            $pdo->prepare('INSERT INTO series (title, slug, description) VALUES (?, ?, ?)')->execute([$title, $slug, $desc]);
            log_activity($pdo, (int) $editor['id'], 'series_created', 'series', (int) $pdo->lastInsertId(), ['title' => $title]);
            flash('success', 'Series created. Assign stories to it from the story editor.');
        }
    }
    redirect('admin-series.php');
}

$seriesList = $pdo->query(
    "SELECT s.*, COUNT(p.id) AS post_count
     FROM series s LEFT JOIN posts p ON p.series_id = s.id AND p.status <> 'trash'
     GROUP BY s.id ORDER BY s.created_at DESC"
)->fetchAll();

$pageTitle = 'Series & collections';
$activePage = 'admin';
require __DIR__ . '/includes/header.php';
?>
<section class="dashboard admin-dashboard">
    <a class="back-link" href="admin.php">← Back to admin dashboard</a>
    <div class="dashboard-list-heading admin-page-heading">
        <div>
            <p class="eyebrow"><span class="eyebrow-line"></span>Collections</p>
            <h1>Series &amp; collections</h1>
            <p class="dashboard-welcome">Group multi-part essays into ordered series with automatic “Part 1 of N” banners on article pages.</p>
        </div>
    </div>

    <div class="taxonomy-grid">
        <div class="taxonomy-panel">
            <h2>Create a series</h2>
            <form method="post" action="admin-series.php" class="form-stack">
                <?= csrf_field() ?>
                <label>Series title<input name="title" maxlength="160" placeholder="e.g. Notes on Slow Living" required></label>
                <label>Slug <small>Optional</small><input name="slug" maxlength="180" placeholder="auto-generated"></label>
                <label>Description<textarea name="description" rows="3" maxlength="500" placeholder="What ties these essays together?"></textarea></label>
                <button class="button button-dark" type="submit">Create series ↗</button>
            </form>
        </div>

        <div class="taxonomy-panel">
            <h2>Active series (<?= count($seriesList) ?>)</h2>
            <?php if ($seriesList === []): ?><p class="field-help">No series created yet.</p><?php else: ?>
                <div class="post-table-wrap">
                    <table class="post-table">
                        <thead><tr><th>Series</th><th>Stories</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($seriesList as $s): ?>
                            <tr>
                                <td><strong><?= h((string) $s['title']) ?></strong><br><small><?= h((string) $s['description']) ?></small></td>
                                <td><?= (int) $s['post_count'] ?></td>
                                <td>
                                    <form method="post" action="admin-series.php" onsubmit="return confirm('Delete this series? Stories will remain published.');">
                                        <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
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
