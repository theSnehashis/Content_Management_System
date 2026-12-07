<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$author = require_auth();
if ($author['role'] === 'super_admin') {
    redirect('admin.php');
}
if ($author['role'] === 'editor') {
    redirect('editor.php');
}
if ($author['role'] === 'reader') {
    $pageTitle = 'Reader workspace';
    $activePage = 'dashboard';
    require __DIR__ . '/includes/header.php';
    ?>
    <section class="dashboard">
        <div class="dashboard-heading">
            <div>
                <p class="eyebrow"><span class="eyebrow-line"></span>Your Fieldnotes account</p>
                <h1>Welcome,<br><em><?= h($author['name']) ?>.</em></h1>
                <p class="dashboard-welcome">Read the latest stories and manage your reader profile.</p>
            </div>
            <a class="button button-dark" href="profile.php">Edit profile <span aria-hidden="true">↗</span></a>
        </div>
        <div class="admin-shortcuts reader-shortcuts">
            <a class="admin-shortcut" href="index.php"><span class="shortcut-icon">⌂</span><span><strong>Browse the journal</strong><small>Explore published stories and topics.</small></span><span class="shortcut-arrow">↗</span></a>
            <a class="admin-shortcut" href="profile.php"><span class="shortcut-icon">♙</span><span><strong>Your profile</strong><small>Update your account information and password.</small></span><span class="shortcut-arrow">↗</span></a>
        </div>
    </section>
    <?php
    require __DIR__ . '/includes/footer.php';
    exit;
}

$countsStatement = db()->prepare(
    "SELECT COUNT(*) AS total,
        SUM(status = 'published') AS published,
        SUM(status = 'draft') AS drafts,
        SUM(status = 'pending') AS pending
     FROM posts WHERE author_id = :author_id AND status <> 'trash'"
);
$countsStatement->execute(['author_id' => $author['id']]);
$counts = $countsStatement->fetch();

$postsStatement = db()->prepare(
    'SELECT id, title, slug, category, status, updated_at, published_at
     FROM posts WHERE author_id = :author_id AND status <> \'trash\'
     ORDER BY updated_at DESC, id DESC'
);
$postsStatement->execute(['author_id' => $author['id']]);
$posts = $postsStatement->fetchAll();

$pageTitle = 'Your studio';
$activePage = 'dashboard';
require __DIR__ . '/includes/header.php';
?>
<section class="dashboard">
    <div class="dashboard-heading">
        <div>
            <p class="eyebrow"><span class="eyebrow-line"></span>Your author studio</p>
            <h1>Good ideas start<br><em>with a blank page.</em></h1>
            <p class="dashboard-welcome">Welcome back, <?= h($author['name']) ?>. Here's how your journal is taking shape.</p>
        </div>
        <div class="dashboard-heading-actions">
            <?php if ($author['role'] === 'super_admin'): ?><a class="button button-outline" href="admin.php">Admin dashboard <span aria-hidden="true">↗</span></a><?php elseif ($author['role'] === 'editor'): ?><a class="button button-outline" href="editor.php">Editorial dashboard <span aria-hidden="true">↗</span></a><?php endif; ?>
            <a class="button button-dark" href="post-edit.php">Write a new story <span aria-hidden="true">↗</span></a>
        </div>
    </div>
    <div class="stats-grid">
        <div class="stat-card"><span class="stat-label">All stories</span><strong><?= (int) ($counts['total'] ?? 0) ?></strong><span>Everything you've written</span></div>
        <div class="stat-card"><span class="stat-label">Published</span><strong><?= (int) ($counts['published'] ?? 0) ?></strong><span>Live for the world to read</span></div>
        <div class="stat-card"><span class="stat-label">Drafts</span><strong><?= (int) ($counts['drafts'] ?? 0) ?></strong><span>Private and not submitted</span></div>
        <div class="stat-card"><span class="stat-label">Under review</span><strong><?= (int) ($counts['pending'] ?? 0) ?></strong><span>Waiting for admin approval</span></div>
    </div>

    <div class="dashboard-list-heading">
        <div><p class="eyebrow">Your writing desk</p><h2>All stories</h2></div>
        <div><a class="text-link" href="dashboard-trash.php">Trash</a> &nbsp; <a class="text-link" href="index.php">View public journal <span aria-hidden="true">↗</span></a></div>
    </div>
    <?php if ($posts === []): ?>
        <div class="empty-state dashboard-empty">
            <span class="empty-icon">✳</span>
            <h3>A fresh page is a lovely place to begin.</h3>
            <p>Your stories will live here. Create a draft, add a few details, and submit it for admin review when you're ready.</p>
            <a class="button button-dark" href="post-edit.php">Write your first story <span aria-hidden="true">↗</span></a>
        </div>
    <?php else: ?>
        <div class="post-table-wrap">
            <table class="post-table">
                <thead><tr><th>Story</th><th>Status</th><th>Last updated</th><th class="table-actions-heading">Actions</th></tr></thead>
                <tbody>
                <?php foreach ($posts as $post): ?>
                    <tr>
                        <td class="post-title-cell">
                            <span class="table-category"><?= h((string) $post['category']) ?></span>
                            <strong><?= h((string) $post['title']) ?></strong>
                            <?php if ($post['status'] === 'published'): ?><a class="table-view-link" href="article.php?slug=<?= urlencode((string) $post['slug']) ?>" target="_blank" rel="noopener">View story ↗</a><?php endif; ?>
                        </td>
                        <td><span class="status-pill status-<?= h((string) $post['status']) ?>"><?= h($post['status'] === 'pending' ? 'In review' : ucfirst((string) $post['status'])) ?></span></td>
                        <td class="table-date"><?= h(format_date((string) $post['updated_at'])) ?></td>
                        <td class="table-actions">
                            <a class="icon-action" href="post-edit.php?id=<?= (int) $post['id'] ?>" aria-label="Edit <?= h((string) $post['title']) ?>">Edit</a>
                            <form action="post-delete.php" method="post" onsubmit="return confirm('Move this story to Trash? You can restore it later.');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= (int) $post['id'] ?>">
                                <input type="hidden" name="action" value="trash">
                                <button class="icon-action delete-action" type="submit" aria-label="Move <?= h((string) $post['title']) ?> to Trash">Trash</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
