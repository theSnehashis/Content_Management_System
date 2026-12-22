<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$admin = require_admin();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $id = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT);
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'create_campaign') {
        $subject = trim((string) ($_POST['subject'] ?? ''));
        $body = trim((string) ($_POST['body'] ?? ''));
        if ($subject === '' || $body === '') {
            flash('error', 'Enter both a campaign subject and message.');
            redirect('admin-newsletter.php');
        }
        $activeCount = (int) db()->query("SELECT COUNT(*) FROM newsletter_subscribers WHERE status = 'active'")->fetchColumn();
        db()->prepare("INSERT INTO newsletter_campaigns (subject, body, status, recipient_count, created_by) VALUES (?, ?, 'queued', ?, ?)")
            ->execute([$subject, $body, $activeCount, $admin['id']]);
        log_activity(db(), (int) $admin['id'], 'newsletter_campaign_queued', 'newsletter_campaign', (int) db()->lastInsertId(), ['recipients' => $activeCount]);
        flash('success', "Campaign queued for {$activeCount} confirmed subscriber(s).");
        redirect('admin-newsletter.php');
    }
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
$search = trim((string) ($_GET['q'] ?? ''));
if (strlen($search) > 190) {
    $search = substr($search, 0, 190);
}
$statusFilter = (string) ($_GET['status'] ?? '');
if (!in_array($statusFilter, ['pending', 'active', 'unsubscribed'], true)) {
    $statusFilter = '';
}
$conditions = [];
$parameters = [];
if ($search !== '') {
    $conditions[] = 'email LIKE :email';
    $parameters['email'] = '%' . $search . '%';
}
if ($statusFilter !== '') {
    $conditions[] = 'status = :status';
    $parameters['status'] = $statusFilter;
}
$where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);
$countQuery = db()->prepare('SELECT COUNT(*) FROM newsletter_subscribers' . $where);
$countQuery->execute($parameters);
$totalSubscribers = (int) $countQuery->fetchColumn();
$pageSize = 30;
$pageCount = max(1, (int) ceil($totalSubscribers / $pageSize));
$page = min(max(1, (int) ($_GET['page'] ?? 1)), $pageCount);
$list = db()->prepare(
    'SELECT id, email, status, created_at, confirmed_at FROM newsletter_subscribers' . $where .
    ' ORDER BY created_at DESC, id DESC LIMIT :limit OFFSET :offset'
);
foreach ($parameters as $key => $value) {
    $list->bindValue(':' . $key, $value, PDO::PARAM_STR);
}
$list->bindValue(':limit', $pageSize, PDO::PARAM_INT);
$list->bindValue(':offset', ($page - 1) * $pageSize, PDO::PARAM_INT);
$list->execute();
$subscribers = $list->fetchAll();

$pageTitle = 'Newsletter subscribers';
$activePage = 'admin';
require __DIR__ . '/includes/header.php';
?>
<section class="dashboard admin-dashboard">
    <a class="back-link" href="admin.php">← Back to admin dashboard</a>
    <div class="dashboard-list-heading admin-page-heading"><div><p class="eyebrow">Audience management</p><h1>Newsletter subscribers</h1><p class="dashboard-welcome"><?= number_format($totalSubscribers) ?> matching subscriber records</p></div><a class="button button-outline" href="admin-newsletter-export.php">Export active CSV</a></div>
    <form class="admin-filter-bar" action="admin-newsletter.php" method="get"><label class="search-field"><span class="sr-only">Search subscriber email</span><input type="search" name="q" value="<?= h($search) ?>" maxlength="190" placeholder="Search email address"></label><label>Status<select name="status"><option value="">All statuses</option><?php foreach (['pending', 'active', 'unsubscribed'] as $option): ?><option value="<?= h($option) ?>" <?= $statusFilter === $option ? 'selected' : '' ?>><?= h(ucfirst($option)) ?></option><?php endforeach; ?></select></label><button class="button button-dark" type="submit">Filter</button></form>
    <?php $campaigns = db()->query('SELECT * FROM newsletter_campaigns ORDER BY created_at DESC LIMIT 10')->fetchAll(); ?>
    <div class="taxonomy-panel" style="margin-bottom:24px;">
        <h2>Queue digest campaign</h2>
        <form method="post" action="admin-newsletter.php" class="form-stack">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create_campaign">
            <label>Subject line<input name="subject" maxlength="200" placeholder="Fieldnotes Issue #4 — Quiet rituals" required></label>
            <label>Message body<textarea name="body" rows="4" placeholder="Write a warm note and include links to your latest essays…" required></textarea></label>
            <button class="button button-dark" type="submit">Queue campaign for active subscribers ↗</button>
        </form>
        <?php if ($campaigns !== []): ?>
            <div style="margin-top:16px;"><p class="eyebrow">Recent campaigns</p><?php foreach ($campaigns as $camp): ?><div class="revision-row"><span><strong><?= h((string) $camp['subject']) ?></strong> · <?= (int) $camp['recipient_count'] ?> recipients</span><span class="status-pill status-<?= h((string) $camp['status']) ?>"><?= h(ucfirst((string) $camp['status'])) ?></span></div><?php endforeach; ?></div>
        <?php endif; ?>
    </div>
    <?php if ($subscribers === []): ?><div class="empty-state dashboard-empty"><h3>No matching subscribers.</h3></div><?php else: ?><div class="post-table-wrap"><table class="post-table"><thead><tr><th>Email</th><th>Status</th><th>Subscribed</th><th>Confirmed</th><th>Manage</th></tr></thead><tbody><?php foreach ($subscribers as $subscriber): ?><tr><td><?= h((string) $subscriber['email']) ?></td><td><?= h(ucfirst((string) $subscriber['status'])) ?></td><td><?= h(format_date((string) $subscriber['created_at'])) ?></td><td><?= h(format_date((string) $subscriber['confirmed_at'])) ?></td><td class="table-actions"><?php if ($subscriber['status'] !== 'unsubscribed'): ?><form action="admin-newsletter.php" method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $subscriber['id'] ?>"><input type="hidden" name="action" value="unsubscribe"><button class="icon-action" type="submit">Unsubscribe</button></form><?php endif; ?><form action="admin-newsletter.php" method="post" onsubmit="return confirm('Delete this subscriber record?');"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $subscriber['id'] ?>"><input type="hidden" name="action" value="delete"><button class="icon-action delete-action" type="submit">Delete</button></form></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
    <?php if ($pageCount > 1): ?><nav class="pagination" aria-label="Subscriber pages"><?php if ($page > 1): ?><a href="?<?= h(http_build_query(['q' => $search, 'status' => $statusFilter, 'page' => $page - 1])) ?>">← Previous</a><?php endif; ?><span>Page <?= $page ?> of <?= $pageCount ?></span><?php if ($page < $pageCount): ?><a href="?<?= h(http_build_query(['q' => $search, 'status' => $statusFilter, 'page' => $page + 1])) ?>">Next →</a><?php endif; ?></nav><?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
