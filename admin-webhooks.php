<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$admin = require_admin();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? 'create');
    if ($action === 'toggle') {
        $pdo->prepare('UPDATE webhooks SET is_active = NOT is_active WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
        flash('success', 'Webhook toggled.');
    } elseif ($action === 'delete') {
        $pdo->prepare('DELETE FROM webhooks WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
        flash('success', 'Webhook removed.');
    } else {
        $name = trim((string) ($_POST['name'] ?? ''));
        $event = trim((string) ($_POST['event_name'] ?? 'post.published'));
        $url = trim((string) ($_POST['target_url'] ?? ''));
        $secret = trim((string) ($_POST['secret'] ?? ''));
        if ($name === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            flash('error', 'Enter a valid name and HTTPS/HTTP webhook URL.');
        } else {
            $pdo->prepare('INSERT INTO webhooks (name, event_name, target_url, secret) VALUES (?, ?, ?, ?)')->execute([$name, $event, $url, $secret]);
            flash('success', 'Webhook created.');
        }
    }
    redirect('admin-webhooks.php');
}

$hooks = $pdo->query('SELECT * FROM webhooks ORDER BY created_at DESC')->fetchAll();

$pageTitle = 'Webhooks';
$activePage = 'admin';
require __DIR__ . '/includes/header.php';
?>
<section class="dashboard admin-dashboard">
    <a class="back-link" href="admin.php">← Back to admin dashboard</a>
    <div class="dashboard-list-heading admin-page-heading">
        <div>
            <p class="eyebrow"><span class="eyebrow-line"></span>Integrations</p>
            <h1>Outbound webhooks</h1>
            <p class="dashboard-welcome">Trigger Slack, Zapier, Discord, or email automation whenever a story is published.</p>
        </div>
    </div>

    <div class="taxonomy-panel" style="margin-bottom:24px;">
        <h2>Add webhook</h2>
        <form method="post" action="admin-webhooks.php" class="admin-filter-bar" style="margin-bottom:0;">
            <?= csrf_field() ?>
            <label>Name<input name="name" maxlength="100" placeholder="e.g. Zapier Newsletter" required></label>
            <label>Event<select name="event_name"><option value="post.published">post.published</option><option value="comment.approved">comment.approved</option></select></label>
            <label>Target URL<input name="target_url" type="url" placeholder="https://hooks.example.com/..." required></label>
            <label>Signing secret<input name="secret" maxlength="128" placeholder="Optional HMAC secret"></label>
            <button class="button button-dark" type="submit">Add webhook ↗</button>
        </form>
    </div>

    <div class="post-table-wrap">
        <table class="post-table">
            <thead><tr><th>Name</th><th>Event</th><th>URL</th><th>Last status</th><th>Actions</th></tr></thead>
            <tbody>
            <?php if ($hooks === []): ?><tr><td colspan="5" style="text-align:center;color:var(--muted);">No webhooks configured yet.</td></tr><?php endif; ?>
            <?php foreach ($hooks as $h): ?>
                <tr>
                    <td><strong><?= h((string) $h['name']) ?></strong><?= $h['is_active'] ? '' : ' <small>(Paused)</small>' ?></td>
                    <td><code><?= h((string) $h['event_name']) ?></code></td>
                    <td><small><?= h((string) $h['target_url']) ?></small></td>
                    <td><?= $h['last_status'] ? (int) $h['last_status'] : '—' ?></td>
                    <td class="table-actions">
                        <form method="post" action="admin-webhooks.php"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $h['id'] ?>"><button class="icon-action" type="submit"><?= $h['is_active'] ? 'Pause' : 'Resume' ?></button></form>
                        <form method="post" action="admin-webhooks.php" onsubmit="return confirm('Delete webhook?');"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $h['id'] ?>"><button class="icon-action delete-action" type="submit">Delete</button></form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
