<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$author = require_author();
$editorialAccess = author_can_manage_posts($author['id']);
if ($editorialAccess) {
    redirect('admin-posts.php?status=trash');
}
$statement = db()->prepare(
    "SELECT id, title, category, updated_at FROM posts
     WHERE author_id = :author_id AND status = 'trash'
     ORDER BY trashed_at DESC, id DESC"
);
$statement->execute(['author_id' => $author['id']]);
$posts = $statement->fetchAll();

$pageTitle = 'Story trash';
$activePage = 'dashboard';
require __DIR__ . '/includes/header.php';
?>
<section class="dashboard">
    <a class="back-link" href="dashboard.php">← Back to your studio</a>
    <div class="dashboard-list-heading"><div><p class="eyebrow"><span class="eyebrow-line"></span>Restore if you change your mind</p><h1>Trash</h1></div></div>
    <?php if ($posts === []): ?>
        <div class="empty-state dashboard-empty"><h3>Your Trash is empty.</h3><p>Stories you move to Trash can be restored from here.</p></div>
    <?php else: ?>
        <div class="post-table-wrap"><table class="post-table"><thead><tr><th>Story</th><th>Last updated</th><th>Actions</th></tr></thead><tbody>
        <?php foreach ($posts as $post): ?><tr><td class="post-title-cell"><span class="table-category"><?= h((string) $post['category']) ?></span><strong><?= h((string) $post['title']) ?></strong></td><td class="table-date"><?= h(format_date((string) $post['updated_at'])) ?></td><td><form action="post-delete.php" method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $post['id'] ?>"><input type="hidden" name="action" value="restore"><button class="icon-action" type="submit">Restore as draft</button></form></td></tr><?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
