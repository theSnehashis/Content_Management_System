<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

require_editor();
$status = (string) ($_GET['status'] ?? 'pending');
if (!in_array($status, ['pending', 'approved', 'rejected', 'spam', 'all'], true)) {
    $status = 'pending';
}
$parameters = [];
$where = '';
if ($status !== 'all') {
    $where = ' WHERE c.status = :status';
    $parameters['status'] = $status;
}
$page = max(1, (int) ($_GET['page'] ?? 1));
$countQuery = db()->prepare('SELECT COUNT(*) FROM comments c' . $where);
$countQuery->execute($parameters);
$totalComments = (int) $countQuery->fetchColumn();
$pageSize = 30;
$pageCount = max(1, (int) ceil($totalComments / $pageSize));
$page = min($page, $pageCount);
$statement = db()->prepare(
    "SELECT c.id, c.post_id, c.parent_id, c.name, c.email, c.body, c.status, c.created_at,
        p.title AS post_title, p.slug, a.name AS author_name
     FROM comments c JOIN posts p ON p.id = c.post_id
     LEFT JOIN authors a ON a.id = p.author_id$where
     ORDER BY CASE WHEN c.status = 'pending' THEN 0 ELSE 1 END, c.created_at DESC
     LIMIT :limit OFFSET :offset"
);
foreach ($parameters as $key => $value) {
    $statement->bindValue(':' . $key, $value, PDO::PARAM_STR);
}
$statement->bindValue(':limit', $pageSize, PDO::PARAM_INT);
$statement->bindValue(':offset', ($page - 1) * $pageSize, PDO::PARAM_INT);
$statement->execute();
$comments = $statement->fetchAll();

$pageTitle = 'Comment moderation';
$activePage = 'admin';
require __DIR__ . '/includes/header.php';
?>
<section class="dashboard admin-dashboard">
    <a class="back-link" href="admin.php">← Back to admin dashboard</a>
    <div class="dashboard-list-heading admin-page-heading"><div><p class="eyebrow"><span class="eyebrow-line"></span>Community moderation</p><h1>Comments</h1><p class="dashboard-welcome">Comments remain hidden until an editor approves them.</p></div></div>
    <form class="admin-filter-bar" action="admin-comments.php" method="get"><label><span class="sr-only">Filter comments by status</span><select name="status"><option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>>Pending review</option><option value="approved" <?= $status === 'approved' ? 'selected' : '' ?>>Approved</option><option value="rejected" <?= $status === 'rejected' ? 'selected' : '' ?>>Rejected</option><option value="spam" <?= $status === 'spam' ? 'selected' : '' ?>>Spam</option><option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All</option></select></label><button class="button button-dark" type="submit">Filter <?= number_format($totalComments) ?></button></form>
    <?php if ($comments === []): ?><div class="empty-state dashboard-empty"><h3>No comments in this queue.</h3></div><?php else: ?>
        <form id="bulk-comments-form" action="admin-bulk-action.php" method="post" class="bulk-toolbar">
            <?= csrf_field() ?>
            <input type="hidden" name="entity" value="comments">
            <label class="checkbox-label"><input type="checkbox" id="select-all-comments"> Select all</label>
            <select name="bulk_action" required>
                <option value="">Bulk action…</option>
                <option value="approved">Approve selected</option>
                <option value="rejected">Reject selected</option>
                <option value="spam">Mark as spam</option>
                <option value="delete">Delete selected</option>
            </select>
            <button class="button button-outline" type="submit">Apply</button>
        </form>
        <div class="comment-moderation-list"><?php foreach ($comments as $comment): ?>
            <article class="moderation-comment"><div class="comment-meta"><input type="checkbox" class="bulk-comment-cb" name="ids[]" value="<?= (int) $comment['id'] ?>" form="bulk-comments-form" aria-label="Select comment"><strong><?= h((string) $comment['name']) ?></strong><span><?= h((string) $comment['email']) ?></span><span><?= h(format_date((string) $comment['created_at'])) ?></span><span class="status-pill status-<?= h((string) $comment['status']) ?>"><?= h(ucfirst((string) $comment['status'])) ?></span></div><p class="comment-context">On <a href="<?= h(article_url((string) $comment['slug'])) ?>"><?= h((string) $comment['post_title']) ?></a><?= $comment['parent_id'] ? ' · Reply' : '' ?></p><p><?= nl2br(h((string) $comment['body'])) ?></p><div class="comment-actions">
                <?php foreach (['approved' => 'Approve', 'rejected' => 'Reject', 'spam' => 'Mark spam'] as $nextStatus => $label): ?><form action="admin-comment-action.php" method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $comment['id'] ?>"><input type="hidden" name="action" value="set_status"><input type="hidden" name="status" value="<?= h($nextStatus) ?>"><button class="icon-action" type="submit"><?= h($label) ?></button></form><?php endforeach; ?>
                <form action="admin-comment-action.php" method="post" onsubmit="return confirm('Delete this comment and detach its replies?');"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $comment['id'] ?>"><input type="hidden" name="action" value="delete"><button class="icon-action delete-action" type="submit">Delete</button></form>
            </div></article>
        <?php endforeach; ?></div>
        <script>
        const selectAllComments = document.getElementById('select-all-comments');
        if (selectAllComments) {
            selectAllComments.addEventListener('change', () => {
                document.querySelectorAll('.bulk-comment-cb').forEach((cb) => { cb.checked = selectAllComments.checked; });
            });
        }
        </script>
    <?php endif; ?>
    <?php if ($pageCount > 1): ?><nav class="pagination" aria-label="Comment pages"><?php if ($page > 1): ?><a href="?<?= h(http_build_query(['status' => $status, 'page' => $page - 1])) ?>">← Previous</a><?php endif; ?><span>Page <?= $page ?> of <?= $pageCount ?></span><?php if ($page < $pageCount): ?><a href="?<?= h(http_build_query(['status' => $status, 'page' => $page + 1])) ?>">Next →</a><?php endif; ?></nav><?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
