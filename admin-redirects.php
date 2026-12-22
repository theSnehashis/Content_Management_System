<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$admin = require_admin();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? 'create');
    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare('DELETE FROM redirects WHERE id = ?')->execute([$id]);
        flash('success', 'Redirect deleted.');
    } else {
        $src = trim((string) ($_POST['source_path'] ?? ''));
        $dst = trim((string) ($_POST['target_path'] ?? ''));
        $code = in_array((int) ($_POST['status_code'] ?? 301), [301, 302], true) ? (int) $_POST['status_code'] : 301;
        if ($src === '' || $dst === '') {
            flash('error', 'Enter both source and target paths.');
        } else {
            record_redirect($src, $dst, $code);
            log_activity($pdo, (int) $admin['id'], 'redirect_saved', 'redirect', null, ['source' => $src, 'target' => $dst]);
            flash('success', 'Redirect saved.');
        }
    }
    redirect('admin-redirects.php');
}

$redirects = $pdo->query('SELECT * FROM redirects ORDER BY hit_count DESC, created_at DESC')->fetchAll();

$pageTitle = 'Redirect manager';
$activePage = 'admin';
require __DIR__ . '/includes/header.php';
?>
<section class="dashboard admin-dashboard">
    <a class="back-link" href="admin.php">← Back to admin dashboard</a>
    <div class="dashboard-list-heading admin-page-heading">
        <div>
            <p class="eyebrow"><span class="eyebrow-line"></span>SEO &amp; link safety</p>
            <h1>Redirect manager</h1>
            <p class="dashboard-welcome">Manage 301/302 redirects. Changing a published story or page slug automatically creates a 301 redirect here.</p>
        </div>
    </div>

    <div class="taxonomy-panel" style="margin-bottom:24px;">
        <h2>Add redirect</h2>
        <form method="post" action="admin-redirects.php" class="admin-filter-bar" style="margin-bottom:0;">
            <?= csrf_field() ?>
            <label>From path<input name="source_path" placeholder="/story/old-slug/" required></label>
            <label>To path or URL<input name="target_path" placeholder="/story/new-slug/" required></label>
            <label>Code<select name="status_code"><option value="301">301 Permanent</option><option value="302">302 Temporary</option></select></label>
            <button class="button button-dark" type="submit">Save redirect ↗</button>
        </form>
    </div>

    <div class="post-table-wrap">
        <table class="post-table">
            <thead><tr><th>Source</th><th>Target</th><th>Code</th><th>Hits</th><th></th></tr></thead>
            <tbody>
            <?php if ($redirects === []): ?><tr><td colspan="5" style="text-align:center;color:var(--muted);">No redirects configured yet.</td></tr><?php endif; ?>
            <?php foreach ($redirects as $r): ?>
                <tr>
                    <td><code><?= h((string) $r['source_path']) ?></code></td>
                    <td><code><?= h((string) $r['target_path']) ?></code></td>
                    <td><span class="status-pill"><?= (int) $r['status_code'] ?></span></td>
                    <td><?= number_format((int) $r['hit_count']) ?></td>
                    <td>
                        <form method="post" action="admin-redirects.php"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="icon-action delete-action" type="submit">Delete</button></form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
