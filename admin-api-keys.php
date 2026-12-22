<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$admin = require_admin();
$pdo = db();
$newPlainKey = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? 'create');
    if ($action === 'revoke') {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare('UPDATE api_keys SET is_active = 0 WHERE id = ?')->execute([$id]);
        log_activity($pdo, (int) $admin['id'], 'api_key_revoked', 'api_key', $id);
        flash('success', 'API key revoked.');
        redirect('admin-api-keys.php');
    } elseif ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare('DELETE FROM api_keys WHERE id = ?')->execute([$id]);
        flash('success', 'API key deleted.');
        redirect('admin-api-keys.php');
    } else {
        $name = trim((string) ($_POST['name'] ?? ''));
        if ($name === '') {
            flash('error', 'Enter a descriptive name for the API key.');
            redirect('admin-api-keys.php');
        }
        $plain = 'fn_' . bin2hex(random_bytes(24));
        $prefix = substr($plain, 0, 11);
        $hash = hash('sha256', $plain);
        $pdo->prepare('INSERT INTO api_keys (name, key_prefix, key_hash, created_by) VALUES (?, ?, ?, ?)')
            ->execute([$name, $prefix, $hash, $admin['id']]);
        log_activity($pdo, (int) $admin['id'], 'api_key_created', 'api_key', (int) $pdo->lastInsertId(), ['name' => $name]);
        $newPlainKey = $plain;
    }
}

$keys = $pdo->query('SELECT * FROM api_keys ORDER BY created_at DESC')->fetchAll();

$pageTitle = 'REST API keys';
$activePage = 'admin';
require __DIR__ . '/includes/header.php';
?>
<section class="dashboard admin-dashboard">
    <a class="back-link" href="admin.php">← Back to admin dashboard</a>
    <div class="dashboard-list-heading admin-page-heading">
        <div>
            <p class="eyebrow"><span class="eyebrow-line"></span>Headless CMS</p>
            <h1>REST API keys</h1>
            <p class="dashboard-welcome">Consume Fieldnotes headlessly via <code>/api/v1/posts</code>, <code>/api/v1/categories</code>, <code>/api/v1/tags</code>, and <code>/api/v1/authors</code> using <code>Authorization: Bearer &lt;key&gt;</code>.</p>
        </div>
    </div>

    <?php if ($newPlainKey !== null): ?>
        <div class="flash flash-success" role="alert" style="margin-bottom:20px;">
            <div><strong>Copy your new API key now — it won't be shown again:</strong><br><code style="user-select:all;font-size:13px;"><?= h($newPlainKey) ?></code></div>
        </div>
    <?php endif; ?>

    <div class="taxonomy-panel" style="margin-bottom:24px;">
        <h2>Generate API key</h2>
        <form method="post" action="admin-api-keys.php" class="admin-filter-bar" style="margin-bottom:0;">
            <?= csrf_field() ?>
            <label>Key name<input name="name" maxlength="100" placeholder="e.g. Mobile App Production" required></label>
            <button class="button button-dark" type="submit">Generate key ↗</button>
        </form>
    </div>

    <div class="post-table-wrap">
        <table class="post-table">
            <thead><tr><th>Name</th><th>Prefix</th><th>Status</th><th>Last used</th><th>Actions</th></tr></thead>
            <tbody>
            <?php if ($keys === []): ?><tr><td colspan="5" style="text-align:center;color:var(--muted);">No API keys generated yet.</td></tr><?php endif; ?>
            <?php foreach ($keys as $k): ?>
                <tr>
                    <td><strong><?= h((string) $k['name']) ?></strong></td>
                    <td><code><?= h((string) $k['key_prefix']) ?>…</code></td>
                    <td><span class="status-pill status-<?= $k['is_active'] ? 'active' : 'trash' ?>"><?= $k['is_active'] ? 'Active' : 'Revoked' ?></span></td>
                    <td class="table-date"><?= $k['last_used_at'] ? h(format_date((string) $k['last_used_at'])) : 'Never' ?></td>
                    <td class="table-actions">
                        <?php if ($k['is_active']): ?>
                            <form method="post" action="admin-api-keys.php"><?= csrf_field() ?><input type="hidden" name="action" value="revoke"><input type="hidden" name="id" value="<?= (int) $k['id'] ?>"><button class="icon-action" type="submit">Revoke</button></form>
                        <?php endif; ?>
                        <form method="post" action="admin-api-keys.php" onsubmit="return confirm('Delete this key permanently?');"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $k['id'] ?>"><button class="icon-action delete-action" type="submit">Delete</button></form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
