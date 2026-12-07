<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$admin = require_admin();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $id = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT);
    $action = (string) ($_POST['action'] ?? '');
    if (!$id || $id < 1 || !in_array($action, ['unsubscribe', 'delete'], true)) {
        flash('error', 'That subscriber action is invalid.');
        redirect('admin-newsletter.php');
    }
    $connection = db();
    $connection->beginTransaction();
    if ($action === 'delete') {
        $change = $connection->prepare('DELETE FROM newsletter_subscribers WHERE id = :id');
    } else {
        $change = $connection->prepare(
            "UPDATE newsletter_subscribers SET status = 'unsubscribed', unsubscribe_token_hash = NULL,
                confirm_token_hash = NULL, token_expires_at = NULL, unsubscribed_at = NOW() WHERE id = :id"
        );
    }
    $change->execute(['id' => $id]);
    if ($change->rowCount() === 0) {
        $connection->rollBack();
        flash('error', 'That subscriber no longer exists or has already changed.');
        redirect('admin-newsletter.php');
    }
    log_activity($connection, (int) $admin['id'], 'newsletter_subscriber_' . $action, 'newsletter_subscriber', $id);
    $connection->commit();
    flash('success', $action === 'delete' ? 'Subscriber record deleted.' : 'Subscriber was unsubscribed.');
    redirect('admin-newsletter.php');
}
$subscribers = db()->query(
    'SELECT id, email, status, created_at, confirmed_at FROM newsletter_subscribers ORDER BY created_at DESC LIMIT 500'
)->fetchAll();

$pageTitle = 'Newsletter subscribers';
$activePage = 'admin';
require __DIR__ . '/includes/header.php';
?>
<section class="dashboard admin-dashboard">
    <a class="back-link" href="admin.php">← Back to admin dashboard</a>
    <div class="dashboard-list-heading admin-page-heading"><div><p class="eyebrow">Audience management</p><h1>Newsletter subscribers</h1></div><a class="button button-outline" href="admin-newsletter-export.php">Export CSV</a></div>
    <div class="post-table-wrap"><table class="post-table"><thead><tr><th>Email</th><th>Status</th><th>Subscribed</th><th>Confirmed</th><th>Manage</th></tr></thead><tbody><?php foreach ($subscribers as $subscriber): ?><tr><td><?= h((string) $subscriber['email']) ?></td><td><?= h(ucfirst((string) $subscriber['status'])) ?></td><td><?= h(format_date((string) $subscriber['created_at'])) ?></td><td><?= h(format_date((string) $subscriber['confirmed_at'])) ?></td><td class="table-actions"><?php if ($subscriber['status'] !== 'unsubscribed'): ?><form action="admin-newsletter.php" method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $subscriber['id'] ?>"><input type="hidden" name="action" value="unsubscribe"><button class="icon-action" type="submit">Unsubscribe</button></form><?php endif; ?><form action="admin-newsletter.php" method="post" onsubmit="return confirm('Delete this subscriber record?');"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $subscriber['id'] ?>"><input type="hidden" name="action" value="delete"><button class="icon-action delete-action" type="submit">Delete</button></form></td></tr><?php endforeach; ?></tbody></table></div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
