<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$admin = require_admin();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'clear_cache') {
        cache_invalidate();
        log_activity($pdo, (int) $admin['id'], 'cache_cleared', 'system', null);
        flash('success', 'All page and feed caches cleared.');
    }
    redirect('admin-health.php');
}

$dbSizeBytes = (int) $pdo->query(
    'SELECT COALESCE(SUM(data_length + index_length), 0) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE()'
)->fetchColumn();
$tableCount = (int) $pdo->query(
    'SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE()'
)->fetchColumn();
$cacheFiles = glob(cms_cache_dir() . '/*.cache') ?: [];
$uploadsWritable = is_writable(__DIR__ . '/uploads');
$backupDir = 'C:\\xampp\\cms_blog_backups';
$backups = is_dir($backupDir) ? (glob($backupDir . '/*.sql') ?: []) : [];

$checks = [
    ['PHP Version', PHP_VERSION, version_compare(PHP_VERSION, '8.1', '>=')],
    ['PDO MySQL', extension_loaded('pdo_mysql') ? 'Enabled' : 'Missing', extension_loaded('pdo_mysql')],
    ['OpenSSL (2FA / Keys)', extension_loaded('openssl') ? 'Enabled' : 'Missing', extension_loaded('openssl')],
    ['DOM (HTML Sanitizer)', extension_loaded('dom') ? 'Enabled' : 'Missing', extension_loaded('dom')],
    ['Fileinfo (Upload Check)', extension_loaded('fileinfo') ? 'Enabled' : 'Missing', extension_loaded('fileinfo')],
    ['GD / WebP Optimizer', extension_loaded('gd') ? 'Enabled' : 'Optional (Fallback active)', extension_loaded('gd')],
    ['Uploads Directory', $uploadsWritable ? 'Writable' : 'Read-only', $uploadsWritable],
    ['Cache Directory', is_writable(cms_cache_dir()) ? 'Writable' : 'Read-only', is_writable(cms_cache_dir())],
];

$pageTitle = 'System health';
$activePage = 'admin';
require __DIR__ . '/includes/header.php';
?>
<section class="dashboard admin-dashboard">
    <a class="back-link" href="admin.php">← Back to admin dashboard</a>
    <div class="dashboard-list-heading admin-page-heading">
        <div>
            <p class="eyebrow"><span class="eyebrow-line"></span>Operations</p>
            <h1>System health &amp; backups</h1>
            <p class="dashboard-welcome">Monitor extensions, storage, database size, caches, and backups.</p>
        </div>
        <form method="post" action="admin-health.php"><?= csrf_field() ?><input type="hidden" name="action" value="clear_cache"><button class="button button-outline" type="submit">Clear cache (<?= count($cacheFiles) ?>)</button></form>
    </div>

    <div class="stats-grid" style="margin-bottom:24px;">
        <div class="stat-card"><span class="stat-label">Database size</span><strong><?= number_format($dbSizeBytes / 1024, 1) ?> KB</strong><span><?= $tableCount ?> tables</span></div>
        <div class="stat-card"><span class="stat-label">Cache entries</span><strong><?= count($cacheFiles) ?></strong><span>Feed, sitemap &amp; fragments</span></div>
        <div class="stat-card"><span class="stat-label">Backups found</span><strong><?= count($backups) ?></strong><span>CLI dumps in backup folder</span></div>
        <div class="stat-card"><span class="stat-label">Media files</span><strong><?= (int) $pdo->query('SELECT COUNT(*) FROM media_files')->fetchColumn() ?></strong><span>Indexed uploads</span></div>
    </div>

    <div class="post-table-wrap">
        <table class="post-table">
            <thead><tr><th>Check</th><th>Status</th><th>State</th></tr></thead>
            <tbody>
            <?php foreach ($checks as [$name, $val, $ok]): ?>
                <tr>
                    <td><strong><?= h($name) ?></strong></td>
                    <td><?= h($val) ?></td>
                    <td><span class="status-pill status-<?= $ok ? 'active' : 'pending' ?>"><?= $ok ? 'Healthy' : 'Notice' ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
