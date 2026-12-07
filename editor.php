<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$editor = require_editor();
$stats = db()->query(
    "SELECT
        COUNT(*) AS total,
        SUM(status = 'published') AS published,
        SUM(status = 'draft') AS drafts,
        SUM(status = 'pending') AS pending
     FROM posts WHERE status <> 'trash'"
)->fetch();
$stats['comments'] = (int) db()->query(
    "SELECT COUNT(*) FROM comments c JOIN posts p ON p.id = c.post_id WHERE p.status <> 'trash'"
)->fetchColumn();
$stats['views'] = (int) db()->query(
    "SELECT COUNT(*) FROM post_views v JOIN posts p ON p.id = v.post_id WHERE p.status <> 'trash'"
)->fetchColumn();
$queue = db()->query(
    "SELECT p.id, p.title, p.category, p.updated_at, a.name AS author_name
     FROM posts p JOIN authors a ON a.id = p.author_id
     WHERE p.status = 'pending'
     ORDER BY p.updated_at ASC, p.id ASC LIMIT 8"
)->fetchAll();

$pageTitle = 'Editorial dashboard';
$activePage = 'admin';
require __DIR__ . '/includes/header.php';
?>
<section class="dashboard admin-dashboard">
    <div class="dashboard-heading">
        <div>
            <p class="eyebrow"><span class="eyebrow-line"></span>Editorial desk</p>
            <h1>Review the next<br><em>good story.</em></h1>
            <p class="dashboard-welcome">Welcome, <?= h((string) $editor['name']) ?>. Review submissions before they reach readers.</p>
        </div>
        <a class="button button-dark" href="admin-posts.php?status=pending">Open review queue <span aria-hidden="true">↗</span></a>
    </div>
    <div class="stats-grid">
        <div class="stat-card"><span class="stat-label">All stories</span><strong><?= (int) $stats['total'] ?></strong><span>Across every author</span></div>
        <div class="stat-card"><span class="stat-label">Awaiting review</span><strong><?= (int) $stats['pending'] ?></strong><span>Needs an editorial decision</span></div>
        <div class="stat-card"><span class="stat-label">Published</span><strong><?= (int) $stats['published'] ?></strong><span>Visible to readers</span></div>
        <div class="stat-card"><span class="stat-label">Drafts</span><strong><?= (int) $stats['drafts'] ?></strong><span>Private to their authors</span></div>
        <div class="stat-card"><span class="stat-label">Comments</span><strong><?= (int) $stats['comments'] ?></strong><span>Across editorial content</span></div>
        <div class="stat-card"><span class="stat-label">Views</span><strong><?= number_format((int) $stats['views']) ?></strong><span>Article readership</span></div>
    </div>
    <div class="dashboard-list-heading">
        <div><p class="eyebrow">Editorial review</p><h2>Waiting for a decision</h2></div>
        <a class="text-link" href="admin-posts.php?status=pending">View review queue <span aria-hidden="true">↗</span></a>
    </div>
    <?php if ($queue === []): ?>
        <div class="empty-state dashboard-empty"><span class="empty-icon">✳</span><h3>The review queue is clear.</h3><p>New author submissions will appear here.</p></div>
    <?php else: ?>
        <div class="post-table-wrap">
            <table class="post-table">
                <thead><tr><th>Story</th><th>Author</th><th>Submitted</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($queue as $post): ?>
                    <tr>
                        <td class="post-title-cell"><span class="table-category"><?= h((string) $post['category']) ?></span><strong><?= h((string) $post['title']) ?></strong></td>
                        <td><?= h((string) $post['author_name']) ?></td>
                        <td class="table-date"><?= h(format_date((string) $post['updated_at'])) ?></td>
                        <td><a class="icon-action" href="post-edit.php?id=<?= (int) $post['id'] ?>">Review ↗</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
