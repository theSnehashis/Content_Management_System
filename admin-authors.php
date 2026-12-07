<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

require_admin();
$query = trim((string) ($_GET['q'] ?? ''));
$roleFilter = (string) ($_GET['role'] ?? '');
$statusFilter = (string) ($_GET['status'] ?? '');
$roles = ['super_admin', 'editor', 'author', 'reader'];
if (!in_array($roleFilter, $roles, true)) {
    $roleFilter = '';
}
if (!in_array($statusFilter, ['active', 'inactive'], true)) {
    $statusFilter = '';
}
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 15;
$parameters = [];
$conditions = [];
if ($query !== '') {
    $conditions[] = '(a.name LIKE :name_query OR a.email LIKE :email_query)';
    $searchValue = '%' . $query . '%';
    $parameters = ['name_query' => $searchValue, 'email_query' => $searchValue];
}
$conditions[] = $roleFilter === '' ? '1 = 1' : 'a.role = :role_filter';
if ($roleFilter !== '') {
    $parameters['role_filter'] = $roleFilter;
}
$conditions[] = $statusFilter === '' ? '1 = 1' : 'a.is_active = :active_filter';
if ($statusFilter !== '') {
    $parameters['active_filter'] = $statusFilter === 'active' ? 1 : 0;
}
$where = ' WHERE ' . implode(' AND ', $conditions);
$count = db()->prepare("SELECT COUNT(*) FROM authors a$where");
$count->execute($parameters);
$totalAuthors = (int) $count->fetchColumn();
$totalPages = max(1, (int) ceil($totalAuthors / $perPage));
$page = min($page, $totalPages);
$statement = db()->prepare(
    "SELECT a.id, a.name, a.email, a.role, a.is_active, a.created_at, COUNT(p.id) AS post_count
     FROM authors a LEFT JOIN posts p ON p.author_id = a.id$where
     GROUP BY a.id, a.name, a.email, a.role, a.is_active, a.created_at
     ORDER BY a.created_at DESC, a.id DESC LIMIT :limit OFFSET :offset"
);
foreach ($parameters as $key => $value) {
    $statement->bindValue(':' . $key, $value, PDO::PARAM_STR);
}
$statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
$statement->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
$statement->execute();
$authors = $statement->fetchAll();

$pageTitle = 'Manage authors';
$activePage = 'admin';
require __DIR__ . '/includes/header.php';
?>
<section class="dashboard admin-dashboard">
    <a class="back-link" href="admin.php">← Back to admin dashboard</a>
    <div class="dashboard-list-heading admin-page-heading">
        <div><p class="eyebrow"><span class="eyebrow-line"></span>People and permissions</p><h1>Manage users</h1><p class="dashboard-welcome">Create accounts, assign roles, suspend access, or remove accounts.</p></div>
        <span class="result-count"><?= number_format($totalAuthors) ?> <?= $totalAuthors === 1 ? 'user' : 'users' ?></span>
    </div>
    <p><a class="button button-dark" href="admin-user-edit.php">Create user <span aria-hidden="true">↗</span></a></p>
    <form class="admin-filter-bar author-filter-bar" action="admin-authors.php" method="get">
        <label class="search-field"><span class="sr-only">Search users</span><span class="search-icon" aria-hidden="true">⌕</span><input type="search" name="q" value="<?= h($query) ?>" placeholder="Search name or email…"></label>
        <label>Role<select name="role"><option value="">All roles</option><?php foreach ($roles as $option): ?><option value="<?= h($option) ?>" <?= $roleFilter === $option ? 'selected' : '' ?>><?= h(ucwords(str_replace('_', ' ', $option))) ?></option><?php endforeach; ?></select></label>
        <label>Account<select name="status"><option value="">All accounts</option><option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option><option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Inactive</option></select></label>
        <button class="button button-dark" type="submit">Filter users <span aria-hidden="true">↗</span></button>
    </form>
    <?php if ($authors === []): ?>
        <div class="empty-state dashboard-empty"><span class="empty-icon">♙</span><h3>No users found.</h3><p>Try a different name or email address.</p></div>
    <?php else: ?>
        <div class="post-table-wrap">
            <table class="post-table author-table">
                <thead><tr><th>User</th><th>Role</th><th>Account</th><th>Stories</th><th>Joined</th><th class="table-actions-heading">Actions</th></tr></thead>
                <tbody>
                <?php foreach ($authors as $listedAuthor): ?>
                    <tr>
                        <td class="author-account-cell"><strong><?= h((string) $listedAuthor['name']) ?></strong><span><?= h((string) $listedAuthor['email']) ?></span></td>
                        <td><span class="status-pill <?= $listedAuthor['role'] === 'super_admin' ? 'status-admin' : 'status-author' ?>"><?= h(ucwords(str_replace('_', ' ', (string) $listedAuthor['role']))) ?></span></td>
                        <td><span class="status-pill <?= (bool) $listedAuthor['is_active'] ? 'status-author' : 'status-draft' ?>"><?= (bool) $listedAuthor['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                        <td><?= (int) $listedAuthor['post_count'] ?></td>
                        <td class="table-date"><?= h(format_date((string) $listedAuthor['created_at'])) ?></td>
                        <td class="table-actions admin-row-actions">
                            <?php if ((int) $listedAuthor['id'] !== (int) current_author()['id']): ?>
                                <form action="admin-author-action.php" method="post">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $listedAuthor['id'] ?>">
                                    <a class="icon-action" href="admin-user-edit.php?id=<?= (int) $listedAuthor['id'] ?>">Edit</a>
                                    <input type="hidden" name="action" value="set_role">
                                    <select name="role" aria-label="Role for <?= h((string) $listedAuthor['name']) ?>">
                                        <?php foreach (['reader', 'author', 'editor', 'super_admin'] as $role): ?>
                                            <option value="<?= h($role) ?>" <?= $listedAuthor['role'] === $role ? 'selected' : '' ?>><?= h(ucwords(str_replace('_', ' ', $role))) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button class="icon-action" type="submit">Save role</button>
                                </form>
                                <form action="admin-author-action.php" method="post">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $listedAuthor['id'] ?>">
                                    <input type="hidden" name="action" value="set_active">
                                    <input type="hidden" name="is_active" value="<?= (bool) $listedAuthor['is_active'] ? '0' : '1' ?>">
                                    <button class="icon-action" type="submit"><?= (bool) $listedAuthor['is_active'] ? 'Deactivate' : 'Activate' ?></button>
                                </form>
                                <form action="admin-author-action.php" method="post" onsubmit="return confirm('Permanently delete this account and all of its stories? This cannot be undone.');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $listedAuthor['id'] ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <button class="icon-action delete-action" type="submit">Delete</button>
                                </form>
                            <?php else: ?>
                                <span class="self-account-label">You</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($totalPages > 1): ?>
            <nav class="pagination" aria-label="Author pages">
                <?php if ($page > 1): ?><a href="?<?= h(http_build_query(['q' => $query, 'role' => $roleFilter, 'status' => $statusFilter, 'page' => $page - 1])) ?>">← Previous</a><?php endif; ?>
                <span>Page <?= $page ?> of <?= $totalPages ?></span>
                <?php if ($page < $totalPages): ?><a href="?<?= h(http_build_query(['q' => $query, 'role' => $roleFilter, 'status' => $statusFilter, 'page' => $page + 1])) ?>">Next →</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
