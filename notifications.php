<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$author = require_auth();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'read_all') {
        $update = db()->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = :user_id');
        $update->execute(['user_id' => $author['id']]);
    } elseif (in_array($action, ['read', 'unread'], true)) {
        $id = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT);
        if (!$id || $id < 1) {
            flash('error', 'Choose a notification first.');
            redirect('notifications.php');
        }
        $update = db()->prepare('UPDATE notifications SET is_read = :is_read WHERE id = :id AND user_id = :user_id');
        $update->execute(['is_read' => $action === 'read' ? 1 : 0, 'id' => $id, 'user_id' => $author['id']]);
    } else {
        flash('error', 'That notification action is not supported.');
        redirect('notifications.php');
    }
    flash('success', 'Notification status updated.');
    redirect('notifications.php');
}
$filter = (string) ($_GET['filter'] ?? 'all');
if (!in_array($filter, ['all', 'unread'], true)) {
    $filter = 'all';
}
$whereSql = $filter === 'unread' ? ' AND is_read = 0' : '';
$statement = db()->prepare(
    'SELECT id, type, message, link, is_read, created_at FROM notifications
     WHERE user_id = :user_id' . $whereSql . ' ORDER BY created_at DESC LIMIT 100'
);
$statement->execute(['user_id' => $author['id']]);
$notifications = $statement->fetchAll();

$pageTitle = 'Notifications';
$activePage = 'notifications';
require __DIR__ . '/includes/header.php';
?>
<section class="dashboard">
    <div class="dashboard-list-heading"><div><p class="eyebrow"><span class="eyebrow-line"></span>Your updates</p><h1>Notifications</h1></div><form action="notifications.php" method="post"><?= csrf_field() ?><input type="hidden" name="action" value="read_all"><button class="button button-outline" type="submit">Mark all read</button></form></div>
    <nav class="quick-topics" style="margin-bottom:20px;" aria-label="Filter notifications">
        <a class="topic-pill<?= $filter === 'all' ? ' is-active' : '' ?>" href="notifications.php?filter=all">All</a>
        <a class="topic-pill<?= $filter === 'unread' ? ' is-active' : '' ?>" href="notifications.php?filter=unread">Unread</a>
    </nav>
    <?php if ($notifications === []): ?><div class="empty-state dashboard-empty"><h3>You’re all caught up.</h3><p>Important review and comment updates will appear here.</p></div><?php else: ?>
        <div class="notification-list"><?php foreach ($notifications as $notification): ?><article class="notification-item<?= $notification['is_read'] ? '' : ' is-unread' ?>"><div><strong><?= h((string) $notification['message']) ?></strong><time><?= h(format_date((string) $notification['created_at'])) ?></time></div><a class="icon-action" href="<?= h((string) $notification['link']) ?>">Open</a><form action="notifications.php" method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $notification['id'] ?>"><input type="hidden" name="action" value="<?= $notification['is_read'] ? 'unread' : 'read' ?>"><button class="icon-action" type="submit">Mark <?= $notification['is_read'] ? 'unread' : 'read' ?></button></form></article><?php endforeach; ?></div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
