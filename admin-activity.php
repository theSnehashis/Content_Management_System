<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

require_admin();
$page = max(1, (int) ($_GET['page'] ?? 1));
$pageSize = 50;
$count = (int) db()->query('SELECT COUNT(*) FROM activity_logs')->fetchColumn();
$pageCount = max(1, (int) ceil($count / $pageSize));
$page = min($page, $pageCount);
$statement = db()->prepare(
    'SELECT l.action, l.entity_type, l.entity_id, l.details, l.created_at, a.name AS actor_name
     FROM activity_logs l LEFT JOIN authors a ON a.id = l.actor_id
     ORDER BY l.created_at DESC LIMIT :limit OFFSET :offset'
);
$statement->bindValue(':limit', $pageSize, PDO::PARAM_INT);
$statement->bindValue(':offset', ($page - 1) * $pageSize, PDO::PARAM_INT);
$statement->execute();
$activities = $statement->fetchAll();

$pageTitle = 'Activity log';
$activePage = 'admin';
require __DIR__ . '/includes/header.php';
?>
<section class="dashboard admin-dashboard">
    <a class="back-link" href="admin.php">← Back to admin dashboard</a>
    <div class="dashboard-list-heading"><div><p class="eyebrow">Administrative audit trail</p><h1>Activity log</h1></div></div>
    <?php if ($activities === []): ?><div class="empty-state dashboard-empty"><h3>No activity recorded yet.</h3></div><?php else: ?>
        <div class="post-table-wrap"><table class="post-table"><thead><tr><th>When</th><th>Actor</th><th>Action</th><th>Record</th><th>Details</th></tr></thead><tbody>
        <?php foreach ($activities as $activity): ?><tr><td class="table-date"><?= h(format_date((string) $activity['created_at'])) ?></td><td><?= h((string) ($activity['actor_name'] ?? 'Deleted user')) ?></td><td><?= h(str_replace('_', ' ', (string) $activity['action'])) ?></td><td><?= h((string) $activity['entity_type']) ?><?= $activity['entity_id'] ? ' #' . (int) $activity['entity_id'] : '' ?></td><td><?= h((string) $activity['details']) ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
    <?php if ($pageCount > 1): ?><nav class="pagination" aria-label="Activity log pages"><?php if ($page > 1): ?><a href="?page=<?= $page - 1 ?>">← Previous</a><?php endif; ?><span>Page <?= $page ?> of <?= $pageCount ?> · <?= number_format($count) ?> events</span><?php if ($page < $pageCount): ?><a href="?page=<?= $page + 1 ?>">Next →</a><?php endif; ?></nav><?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
