<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$admin = require_admin();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? 'create');
    if ($action === 'create') {
        $location = in_array($_POST['location'] ?? '', ['header', 'footer'], true) ? (string) $_POST['location'] : 'header';
        $label = trim((string) ($_POST['label'] ?? ''));
        $url = trim((string) ($_POST['url'] ?? ''));
        $order = (int) ($_POST['sort_order'] ?? 10);
        $newTab = isset($_POST['open_new_tab']) ? 1 : 0;
        if ($label !== '' && $url !== '') {
            $pdo->prepare('INSERT INTO menu_items (location, label, url, sort_order, is_visible, open_new_tab) VALUES (?, ?, ?, ?, 1, ?)')
                ->execute([$location, $label, $url, $order, $newTab]);
            log_activity($pdo, (int) $admin['id'], 'menu_item_created', 'menu_item', (int) $pdo->lastInsertId());
            flash('success', 'Menu link added.');
        } else {
            flash('error', 'Provide both a label and URL.');
        }
    } elseif ($action === 'toggle') {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare('UPDATE menu_items SET is_visible = NOT is_visible WHERE id = ?')->execute([$id]);
        flash('success', 'Visibility updated.');
    } elseif ($action === 'move') {
        $id = (int) ($_POST['id'] ?? 0);
        $dir = (string) ($_POST['dir'] ?? 'up');
        $delta = $dir === 'up' ? -1 : 1;
        $pdo->prepare('UPDATE menu_items SET sort_order = sort_order + ? WHERE id = ?')->execute([$delta, $id]);
        flash('success', 'Order updated.');
    } elseif ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        $pdo->prepare('DELETE FROM menu_items WHERE id = ?')->execute([$id]);
        flash('success', 'Menu link removed.');
    }
    redirect('admin-menus.php');
}

$headerItems = $pdo->query("SELECT * FROM menu_items WHERE location = 'header' ORDER BY sort_order ASC, id ASC")->fetchAll();
$footerItems = $pdo->query("SELECT * FROM menu_items WHERE location = 'footer' ORDER BY sort_order ASC, id ASC")->fetchAll();

$pageTitle = 'Navigation menus';
$activePage = 'admin';
require __DIR__ . '/includes/header.php';
?>
<section class="dashboard admin-dashboard">
    <a class="back-link" href="admin.php">← Back to admin dashboard</a>
    <div class="dashboard-list-heading admin-page-heading">
        <div>
            <p class="eyebrow"><span class="eyebrow-line"></span>Site structure</p>
            <h1>Navigation menu builder</h1>
            <p class="dashboard-welcome">Add, reorder, show, or hide links in your header and footer dynamically.</p>
        </div>
    </div>

    <div class="taxonomy-panel" style="margin-bottom: 24px;">
        <h2>Add menu link</h2>
        <form method="post" action="admin-menus.php" class="admin-filter-bar" style="margin-bottom:0;">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <label>Location<select name="location"><option value="header">Header</option><option value="footer">Footer</option></select></label>
            <label>Label<input name="label" maxlength="80" placeholder="e.g. About" required></label>
            <label>URL<input name="url" maxlength="255" placeholder="page/about/ or https://…" required></label>
            <label>Order<input name="sort_order" type="number" value="10" style="width:80px;"></label>
            <label class="checkbox-label"><input type="checkbox" name="open_new_tab" value="1"> New tab</label>
            <button class="button button-dark" type="submit">Add link ↗</button>
        </form>
    </div>

    <div class="taxonomy-grid">
        <?php foreach (['Header menu' => $headerItems, 'Footer menu' => $footerItems] as $heading => $items): ?>
            <div class="taxonomy-panel">
                <h2><?= h($heading) ?></h2>
                <div class="post-table-wrap">
                    <table class="post-table">
                        <thead><tr><th>Label</th><th>URL</th><th>Order</th><th>Actions</th></tr></thead>
                        <tbody>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td><strong><?= h((string) $item['label']) ?></strong><?= $item['is_visible'] ? '' : ' <small>(Hidden)</small>' ?></td>
                                <td><small><?= h((string) $item['url']) ?></small></td>
                                <td><?= (int) $item['sort_order'] ?></td>
                                <td class="table-actions">
                                    <form method="post" action="admin-menus.php"><?= csrf_field() ?><input type="hidden" name="action" value="move"><input type="hidden" name="id" value="<?= (int) $item['id'] ?>"><input type="hidden" name="dir" value="up"><button class="icon-action" type="submit" title="Move up">↑</button></form>
                                    <form method="post" action="admin-menus.php"><?= csrf_field() ?><input type="hidden" name="action" value="move"><input type="hidden" name="id" value="<?= (int) $item['id'] ?>"><input type="hidden" name="dir" value="down"><button class="icon-action" type="submit" title="Move down">↓</button></form>
                                    <form method="post" action="admin-menus.php"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $item['id'] ?>"><button class="icon-action" type="submit"><?= $item['is_visible'] ? 'Hide' : 'Show' ?></button></form>
                                    <form method="post" action="admin-menus.php" onsubmit="return confirm('Remove this menu link?');"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $item['id'] ?>"><button class="icon-action delete-action" type="submit">Delete</button></form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
