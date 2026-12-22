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
$popularStories = db()->query(
    "SELECT p.title, p.slug, COUNT(DISTINCT v.id) AS views, COUNT(DISTINCT c.id) AS comments
     FROM posts p
     LEFT JOIN post_views v ON v.post_id = p.id AND v.viewed_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
     LEFT JOIN comments c ON c.post_id = p.id AND c.status = 'approved'
     WHERE p.status = 'published' AND p.published_at <= NOW()
     GROUP BY p.id ORDER BY views DESC, comments DESC, p.published_at DESC LIMIT 5"
)->fetchAll();
$editorialActivity = db()->query(
    "SELECT l.action, l.entity_type, l.details, l.created_at, a.name AS actor_name
     FROM activity_logs l LEFT JOIN authors a ON a.id = l.actor_id
     WHERE l.entity_type IN ('post', 'comment')
     ORDER BY l.created_at DESC LIMIT 8"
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
    <div class="dashboard-list-heading"><div><p class="eyebrow">Reader engagement</p><h2>Popular stories</h2></div></div>
    <?php if ($popularStories !== []): ?><div class="post-table-wrap"><table class="post-table"><thead><tr><th>Story</th><th>30-day views</th><th>Approved comments</th></tr></thead><tbody><?php foreach ($popularStories as $popularStory): ?><tr><td><a href="<?= h(article_url((string) $popularStory['slug'])) ?>"><?= h((string) $popularStory['title']) ?></a></td><td><?= number_format((int) $popularStory['views']) ?></td><td><?= number_format((int) $popularStory['comments']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty-state dashboard-empty"><p>Published stories and readership will appear here.</p></div><?php endif; ?>
    <div class="dashboard-list-heading"><div><p class="eyebrow">Editorial history</p><h2>Recent activity</h2></div></div>
    <?php if ($editorialActivity !== []): ?><div class="post-table-wrap"><table class="post-table"><thead><tr><th>When</th><th>Actor</th><th>Action</th><th>Details</th></tr></thead><tbody><?php foreach ($editorialActivity as $activity): ?><tr><td class="table-date"><?= h(format_date((string) $activity['created_at'])) ?></td><td><?= h((string) ($activity['actor_name'] ?? 'Deleted user')) ?></td><td><?= h(ucfirst(str_replace('_', ' ', (string) $activity['action']))) ?></td><td><?= h(ucfirst((string) $activity['entity_type'])) ?> · <?= h(format_activity_details((string) $activity['details'])) ?></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty-state dashboard-empty"><p>Editorial activity will appear here.</p></div><?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
