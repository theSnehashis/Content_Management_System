<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$admin = require_admin();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? 'save');
    if ($action === 'save') {
        $orders = $_POST['order'] ?? [];
        $enabled = $_POST['enabled'] ?? [];
        if (is_array($orders)) {
            $upd = $pdo->prepare('UPDATE homepage_blocks SET sort_order = ?, is_enabled = ? WHERE id = ?');
            foreach ($orders as $id => $pos) {
                $idInt = (int) $id;
                $isEn = isset($enabled[$id]) ? 1 : 0;
                $upd->execute([(int) $pos, $isEn, $idInt]);
            }
            cache_invalidate();
            log_activity($pdo, (int) $admin['id'], 'homepage_layout_updated', 'layout', null);
            flash('success', 'Homepage layout updated.');
        }
    }
    redirect('admin-layout.php');
}

$blocks = $pdo->query('SELECT * FROM homepage_blocks ORDER BY sort_order ASC, id ASC')->fetchAll();

$pageTitle = 'Homepage layout builder';
$activePage = 'admin';
require __DIR__ . '/includes/header.php';
?>
<section class="dashboard admin-dashboard">
    <a class="back-link" href="admin.php">← Back to admin dashboard</a>
    <div class="dashboard-list-heading admin-page-heading">
        <div>
            <p class="eyebrow"><span class="eyebrow-line"></span>Visual builder</p>
            <h1>Homepage layout builder</h1>
            <p class="dashboard-welcome">Drag and drop sections or toggle visibility to customize your public journal front page.</p>
        </div>
        <a class="button button-outline" href="index.php" target="_blank" rel="noopener">Preview homepage ↗</a>
    </div>

    <form method="post" action="admin-layout.php" class="taxonomy-panel" id="layout-form">
        <?= csrf_field() ?>
        <div class="layout-blocks-list" id="layout-blocks-list">
            <?php foreach ($blocks as $b): ?>
                <div class="layout-block-row" draggable="true" data-id="<?= (int) $b['id'] ?>">
                    <span class="layout-drag-handle" aria-hidden="true">⋮⋮</span>
                    <div class="layout-block-info">
                        <strong><?= h((string) $b['label']) ?></strong>
                        <small><code><?= h((string) $b['block_key']) ?></code></small>
                    </div>
                    <input type="hidden" class="block-order-input" name="order[<?= (int) $b['id'] ?>]" value="<?= (int) $b['sort_order'] ?>">
                    <label class="checkbox-label">
                        <input type="checkbox" name="enabled[<?= (int) $b['id'] ?>]" value="1" <?= !empty($b['is_enabled']) ? 'checked' : '' ?>> Visible
                    </label>
                </div>
            <?php endforeach; ?>
        </div>
        <div style="margin-top:20px;">
            <button class="button button-dark" type="submit">Save homepage layout ↗</button>
        </div>
    </form>
</section>
<script>
const list = document.getElementById('layout-blocks-list');
let dragging = null;
const reindex = () => {
    list.querySelectorAll('.layout-block-row').forEach((row, idx) => {
        const input = row.querySelector('.block-order-input');
        if (input) input.value = String(idx + 1);
    });
};
if (list) {
    list.addEventListener('dragstart', (e) => {
        dragging = e.target.closest('.layout-block-row');
        if (dragging) dragging.classList.add('is-dragging');
    });
    list.addEventListener('dragend', () => {
        if (dragging) dragging.classList.remove('is-dragging');
        dragging = null;
        reindex();
    });
    list.addEventListener('dragover', (e) => {
        e.preventDefault();
        const target = e.target.closest('.layout-block-row');
        if (!target || !dragging || target === dragging) return;
        const rect = target.getBoundingClientRect();
        const after = (e.clientY - rect.top) > rect.height / 2;
        list.insertBefore(dragging, after ? target.nextSibling : target);
    });
}
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
