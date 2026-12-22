<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

require_editor();
$query = trim((string) ($_GET['q'] ?? ''));
$status = (string) ($_GET['status'] ?? 'all');
if (!in_array($status, ['all', 'draft', 'pending', 'published', 'scheduled', 'trash'], true)) {
    $status = 'all';
}
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 12;
$conditions = [];
$parameters = [];
if ($status !== 'all') {
    $conditions[] = 'p.status = :status';
    $parameters['status'] = $status;
} else {
    $conditions[] = "p.status <> 'trash'";
}
if ($query !== '') {
    $conditions[] = '(p.title LIKE :title_query OR p.category LIKE :category_query OR a.name LIKE :author_query)';
    $searchValue = '%' . $query . '%';
    $parameters['title_query'] = $searchValue;
    $parameters['category_query'] = $searchValue;
    $parameters['author_query'] = $searchValue;
}
$where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);

$count = db()->prepare("SELECT COUNT(*) FROM posts p JOIN authors a ON a.id = p.author_id$where");
$count->execute($parameters);
$totalPosts = (int) $count->fetchColumn();
$totalPages = max(1, (int) ceil($totalPosts / $perPage));
$page = min($page, $totalPages);
$statement = db()->prepare(
    "SELECT p.id, p.title, p.slug, p.category, p.status, p.is_featured, p.updated_at, a.name AS author_name
     FROM posts p JOIN authors a ON a.id = p.author_id$where
     ORDER BY CASE WHEN p.status = 'pending' THEN 0 WHEN p.status = 'scheduled' THEN 1 ELSE 2 END, p.updated_at DESC, p.id DESC LIMIT :limit OFFSET :offset"
);
foreach ($parameters as $key => $value) {
    $statement->bindValue(':' . $key, $value, PDO::PARAM_STR);
}
$statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
$statement->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
$statement->execute();
$posts = $statement->fetchAll();

$pageTitle = 'Manage stories';
$activePage = 'admin';
require __DIR__ . '/includes/header.php';
?>
<section class="dashboard admin-dashboard">
    <a class="back-link" href="admin.php">← Back to admin dashboard</a>
    <div class="dashboard-list-heading admin-page-heading">
        <div><p class="eyebrow"><span class="eyebrow-line"></span>Editorial oversight</p><h1>Manage stories</h1><p class="dashboard-welcome">Review every draft and published story across the journal.</p></div>
        <span class="result-count"><?= number_format($totalPosts) ?> <?= $totalPosts === 1 ? 'story' : 'stories' ?></span>
    </div>
    <form class="admin-filter-bar" action="admin-posts.php" method="get">
        <label class="search-field"><span class="sr-only">Search stories or authors</span><span class="search-icon" aria-hidden="true">⌕</span><input type="search" name="q" value="<?= h($query) ?>" placeholder="Search title, topic, or author…"></label>
        <label><span class="sr-only">Filter stories by status</span><select name="status"><option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All active stories</option><option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>>Awaiting review</option><option value="published" <?= $status === 'published' ? 'selected' : '' ?>>Published</option><option value="scheduled" <?= $status === 'scheduled' ? 'selected' : '' ?>>Scheduled</option><option value="draft" <?= $status === 'draft' ? 'selected' : '' ?>>Drafts</option><option value="trash" <?= $status === 'trash' ? 'selected' : '' ?>>Trash</option></select></label>
        <button class="button button-dark" type="submit">Filter <span aria-hidden="true">↗</span></button>
    </form>
    <?php if ($posts === []): ?>
        <div class="empty-state dashboard-empty"><span class="empty-icon">✳</span><h3>No matching stories.</h3><p>Try changing the status filter or search phrase.</p></div>
    <?php else: ?>
        <form id="bulk-posts-form" action="admin-bulk-action.php" method="post" class="bulk-toolbar">
            <?= csrf_field() ?>
            <input type="hidden" name="entity" value="posts">
            <label class="checkbox-label"><input type="checkbox" id="select-all-posts"> Select all</label>
            <select name="bulk_action" required>
                <option value="">Bulk action…</option>
                <option value="publish">Publish selected</option>
                <option value="draft">Move to draft</option>
                <option value="feature">Feature on homepage</option>
                <option value="trash">Move to trash</option>
                <option value="restore">Restore from trash</option>
            </select>
            <button class="button button-outline" type="submit">Apply</button>
        </form>
        <div class="post-table-wrap">
            <table class="post-table admin-post-table">
                <thead><tr><th style="width:36px;"></th><th>Story</th><th>Author</th><th>Status</th><th>Last updated</th><th class="table-actions-heading">Manage</th></tr></thead>
                <tbody>
                <?php foreach ($posts as $post): ?>
                    <tr>
                        <td><input type="checkbox" class="bulk-post-cb" name="ids[]" value="<?= (int) $post['id'] ?>" form="bulk-posts-form" aria-label="Select <?= h((string) $post['title']) ?>"></td>
                        <td class="post-title-cell"><span class="table-category"><?= h((string) $post['category']) ?></span><strong><?= h((string) $post['title']) ?></strong><?php if ($post['status'] === 'published'): ?><a class="table-view-link" href="<?= h(article_url((string) $post['slug'])) ?>" target="_blank" rel="noopener">View public story ↗</a><?php endif; ?></td>
                        <td><?= h((string) $post['author_name']) ?></td>
                        <td><span class="status-pill status-<?= h((string) $post['status']) ?>"><?= h($post['status'] === 'pending' ? 'Awaiting review' : ucfirst((string) $post['status'])) ?></span></td>
                        <td class="table-date"><?= h(format_date((string) $post['updated_at'])) ?></td>
                        <td class="table-actions admin-row-actions">
                            <a class="icon-action" href="post-edit.php?id=<?= (int) $post['id'] ?>">Edit</a>
                            <?php if ($post['status'] === 'trash'): ?>
                            <form action="admin-post-action.php" method="post">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= (int) $post['id'] ?>">
                                <input type="hidden" name="action" value="restore">
                                <button class="icon-action" type="submit">Restore</button>
                            </form>
                            <form action="admin-post-action.php" method="post" onsubmit="return confirm('Permanently delete this story and its revisions? This cannot be undone.');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= (int) $post['id'] ?>">
                                <input type="hidden" name="action" value="purge">
                                <button class="icon-action delete-action" type="submit">Delete forever</button>
                            </form>
                            <?php else: ?>
                            <?php if ($post['status'] === 'published'): ?>
                            <form action="admin-post-action.php" method="post">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= (int) $post['id'] ?>">
                                <input type="hidden" name="action" value="set_featured">
                                <button class="icon-action" type="submit"><?= (int) $post['is_featured'] === 1 ? 'Unfeature' : 'Feature' ?></button>
                            </form>
                            <?php endif; ?>
                            <form action="admin-post-action.php" method="post">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= (int) $post['id'] ?>">
                                <input type="hidden" name="action" value="set_status">
                                <input type="hidden" name="status" value="<?= $post['status'] === 'published' ? 'draft' : 'published' ?>">
                                <button class="icon-action" type="submit"><?= $post['status'] === 'published' ? 'Unpublish' : ($post['status'] === 'scheduled' ? 'Publish now' : 'Publish') ?></button>
                            </form>
                            <form action="admin-post-action.php" method="post" onsubmit="return confirm('Move this story to Trash? You can restore it later.');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= (int) $post['id'] ?>">
                                <input type="hidden" name="action" value="trash">
                                <button class="icon-action delete-action" type="submit">Trash</button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($totalPages > 1): ?>
            <nav class="pagination" aria-label="Story pages">
                <?php if ($page > 1): ?><a href="?q=<?= urlencode($query) ?>&amp;status=<?= urlencode($status) ?>&amp;page=<?= $page - 1 ?>">← Previous</a><?php endif; ?>
                <span>Page <?= $page ?> of <?= $totalPages ?></span>
                <?php if ($page < $totalPages): ?><a href="?q=<?= urlencode($query) ?>&amp;status=<?= urlencode($status) ?>&amp;page=<?= $page + 1 ?>">Next →</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
<script>
const selectAllPosts = document.getElementById('select-all-posts');
if (selectAllPosts) {
    selectAllPosts.addEventListener('change', () => {
        document.querySelectorAll('.bulk-post-cb').forEach((cb) => { cb.checked = selectAllPosts.checked; });
    });
}
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
