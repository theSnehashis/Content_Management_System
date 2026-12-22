<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$admin = require_admin();
$stats = db()->query(
    "SELECT
        (SELECT COUNT(*) FROM authors) AS authors,
        (SELECT COUNT(*) FROM posts WHERE status <> 'trash') AS posts,
        (SELECT COUNT(*) FROM posts WHERE status = 'published') AS published,
        (SELECT COUNT(*) FROM posts WHERE status = 'draft') AS drafts,
        (SELECT COUNT(*) FROM posts WHERE status = 'pending') AS pending"
)->fetch();
$stats['comments'] = (int) db()->query('SELECT COUNT(*) FROM comments')->fetchColumn();
$stats['pending_comments'] = (int) db()->query("SELECT COUNT(*) FROM comments WHERE status = 'pending'")->fetchColumn();
$stats['views'] = (int) db()->query('SELECT COUNT(*) FROM post_views')->fetchColumn();
$recentPosts = db()->query(
    "SELECT p.id, p.title, p.slug, p.category, p.status, p.updated_at, a.name AS author_name
     FROM posts p JOIN authors a ON a.id = p.author_id
     WHERE p.status <> 'trash'
     ORDER BY CASE WHEN p.status = 'pending' THEN 0 ELSE 1 END, p.updated_at DESC, p.id DESC LIMIT 6"
)->fetchAll();
$recentActivities = db()->query(
    'SELECT l.action, l.entity_type, l.details, l.created_at, a.name AS actor_name
     FROM activity_logs l LEFT JOIN authors a ON a.id = l.actor_id
     ORDER BY l.created_at DESC LIMIT 8'
)->fetchAll();
$popularStories = db()->query(
    "SELECT p.id, p.title, p.slug, COUNT(DISTINCT v.id) AS views, COUNT(DISTINCT c.id) AS comments
     FROM posts p
     LEFT JOIN post_views v ON v.post_id = p.id AND v.viewed_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
     LEFT JOIN comments c ON c.post_id = p.id AND c.status = 'approved'
     WHERE p.status = 'published' AND p.published_at <= NOW()
     GROUP BY p.id
     ORDER BY views DESC, comments DESC, p.published_at DESC
     LIMIT 5"
)->fetchAll();

$pageTitle = 'Admin dashboard';
$activePage = 'admin';
require __DIR__ . '/includes/header.php';
?>
<section class="dashboard admin-dashboard admin-overview">
    <div class="dashboard-heading">
        <div>
            <p class="eyebrow"><span class="eyebrow-line"></span>Fieldnotes administration</p>
            <h1>Keep the journal<br><em>running thoughtfully.</em></h1>
            <p class="dashboard-welcome">Welcome, <?= h($admin['name']) ?>. Manage stories and author access from here.</p>
        </div>
        <span class="admin-badge">Administrator</span>
    </div>
    <div class="stats-grid">
        <div class="stat-card"><span class="stat-label">Users</span><strong><?= (int) $stats['authors'] ?></strong><span>Accounts with journal access</span></div>
        <div class="stat-card"><span class="stat-label">All stories</span><strong><?= (int) $stats['posts'] ?></strong><span>Drafts, review, and published</span></div>
        <div class="stat-card"><span class="stat-label">Awaiting review</span><strong><?= (int) $stats['pending'] ?></strong><span><?= (int) $stats['drafts'] ?> private drafts</span></div>
        <div class="stat-card"><span class="stat-label">Published</span><strong><?= (int) $stats['published'] ?></strong><span>Visible to the public</span></div>
        <div class="stat-card"><span class="stat-label">Comments</span><strong><?= (int) $stats['comments'] ?></strong><span><?= (int) $stats['pending_comments'] ?> awaiting moderation</span></div>
        <div class="stat-card"><span class="stat-label">Article views</span><strong><?= number_format((int) $stats['views']) ?></strong><span>De-duplicated per session every 30 minutes</span></div>
    </div>
    <div class="admin-shortcuts">
        <a class="admin-shortcut" href="admin-posts.php"><span class="shortcut-icon">▤</span><span><strong>Manage stories</strong><small>Edit, publish, unpublish, or remove any post.</small></span><span class="shortcut-arrow">↗</span></a>
        <a class="admin-shortcut" href="admin-authors.php"><span class="shortcut-icon">♙</span><span><strong>Manage users</strong><small>Review accounts and administer permissions.</small></span><span class="shortcut-arrow">↗</span></a>
        <a class="admin-shortcut" href="admin-taxonomy.php"><span class="shortcut-icon">⌗</span><span><strong>Categories &amp; tags</strong><small>Organize content and public discovery.</small></span><span class="shortcut-arrow">↗</span></a>
        <a class="admin-shortcut" href="admin-comments.php"><span class="shortcut-icon">✎</span><span><strong>Moderate comments</strong><small>Approve, reject, or remove visitor comments.</small></span><span class="shortcut-arrow">↗</span></a>
        <a class="admin-shortcut" href="admin-analytics.php"><span class="shortcut-icon">▥</span><span><strong>Analytics &amp; reports</strong><small>Review readership and publishing trends.</small></span><span class="shortcut-arrow">↗</span></a>
        <a class="admin-shortcut" href="admin-newsletter.php"><span class="shortcut-icon">✉</span><span><strong>Newsletter subscribers</strong><small>Manage confirmed subscriptions and exports.</small></span><span class="shortcut-arrow">↗</span></a>
        <a class="admin-shortcut" href="admin-media.php"><span class="shortcut-icon">▧</span><span><strong>Media library</strong><small>Search, upload, and manage shared images.</small></span><span class="shortcut-arrow">↗</span></a>
        <a class="admin-shortcut" href="admin-settings.php"><span class="shortcut-icon">⚙</span><span><strong>Website settings</strong><small>Update branding and contact details.</small></span><span class="shortcut-arrow">↗</span></a>
        <a class="admin-shortcut" href="admin-activity.php"><span class="shortcut-icon">◷</span><span><strong>Activity log</strong><small>Review important administrative changes.</small></span><span class="shortcut-arrow">↗</span></a>
        <a class="admin-shortcut" href="admin-pages.php"><span class="shortcut-icon">▭</span><span><strong>Static pages</strong><small>Manage About, Guidelines, Privacy, and custom pages.</small></span><span class="shortcut-arrow">↗</span></a>
        <a class="admin-shortcut" href="admin-menus.php"><span class="shortcut-icon">☰</span><span><strong>Navigation menus</strong><small>Reorder and customize header &amp; footer links.</small></span><span class="shortcut-arrow">↗</span></a>
        <a class="admin-shortcut" href="admin-layout.php"><span class="shortcut-icon">⊞</span><span><strong>Homepage layout</strong><small>Drag-and-drop &amp; toggle homepage sections.</small></span><span class="shortcut-arrow">↗</span></a>
        <a class="admin-shortcut" href="admin-series.php"><span class="shortcut-icon">◫</span><span><strong>Series &amp; collections</strong><small>Group multi-part essays in reading order.</small></span><span class="shortcut-arrow">↗</span></a>
        <a class="admin-shortcut" href="admin-redirects.php"><span class="shortcut-icon">↪</span><span><strong>Redirect manager</strong><small>Manage 301/302 URL redirects and hit counts.</small></span><span class="shortcut-arrow">↗</span></a>
        <a class="admin-shortcut" href="admin-api-keys.php"><span class="shortcut-icon">⌘</span><span><strong>REST API keys</strong><small>Enable headless JSON access for apps &amp; frontends.</small></span><span class="shortcut-arrow">↗</span></a>
        <a class="admin-shortcut" href="admin-webhooks.php"><span class="shortcut-icon">⚡</span><span><strong>Webhooks</strong><small>Automate publishing alerts to external tools.</small></span><span class="shortcut-arrow">↗</span></a>
        <a class="admin-shortcut" href="admin-health.php"><span class="shortcut-icon">♥</span><span><strong>System health</strong><small>Extensions, DB size, cache &amp; backup status.</small></span><span class="shortcut-arrow">↗</span></a>
        <a class="admin-shortcut" href="index.php"><span class="shortcut-icon">⌂</span><span><strong>View public journal</strong><small>See the published experience readers see.</small></span><span class="shortcut-arrow">↗</span></a>
    </div>
    <div class="dashboard-list-heading">
        <div><p class="eyebrow">Across the journal</p><h2>Recently updated</h2></div>
        <a class="text-link" href="admin-posts.php">All stories <span aria-hidden="true">↗</span></a>
    </div>
    <?php if ($recentPosts === []): ?>
        <div class="empty-state dashboard-empty">
            <span class="empty-icon">✳</span>
            <h3>The journal is ready for its first story.</h3>
            <p>Authors' drafts and published work will appear here for you to review.</p>
            <a class="button button-dark" href="admin-authors.php">Manage author accounts <span aria-hidden="true">↗</span></a>
        </div>
    <?php else: ?>
        <div class="post-table-wrap">
            <table class="post-table">
                <thead><tr><th>Story</th><th>Author</th><th>Status</th><th>Updated</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($recentPosts as $post): ?>
                    <tr>
                        <td class="post-title-cell"><span class="table-category"><?= h((string) $post['category']) ?></span><strong><?= h((string) $post['title']) ?></strong></td>
                        <td><?= h((string) $post['author_name']) ?></td>
                        <td><span class="status-pill status-<?= h((string) $post['status']) ?>"><?= h($post['status'] === 'pending' ? 'In review' : ucfirst((string) $post['status'])) ?></span></td>
                        <td class="table-date"><?= h(format_date((string) $post['updated_at'])) ?></td>
                        <td><a class="icon-action" href="post-edit.php?id=<?= (int) $post['id'] ?>">Manage ↗</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <div class="dashboard-list-heading"><div><p class="eyebrow">Audit trail</p><h2>Recent activity</h2></div><a class="text-link" href="admin-activity.php">Full activity log ↗</a></div>
    <?php if ($recentActivities !== []): ?><div class="post-table-wrap"><table class="post-table"><thead><tr><th>When</th><th>Actor</th><th>Action</th><th>Details</th></tr></thead><tbody><?php foreach ($recentActivities as $activity): ?><tr><td class="table-date"><?= h(format_date((string) $activity['created_at'])) ?></td><td><?= h((string) ($activity['actor_name'] ?? 'Deleted user')) ?></td><td><?= h(ucfirst(str_replace('_', ' ', (string) $activity['action']))) ?></td><td><?= h(ucfirst((string) $activity['entity_type'])) ?> · <?= h(format_activity_details((string) $activity['details'])) ?></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty-state dashboard-empty"><p>Important account and editorial actions will appear here.</p></div><?php endif; ?>
    <div class="dashboard-list-heading"><div><p class="eyebrow">Reader engagement</p><h2>Popular stories</h2></div><a class="text-link" href="admin-analytics.php">View analytics ↗</a></div>
    <?php if ($popularStories !== []): ?><div class="post-table-wrap"><table class="post-table"><thead><tr><th>Story</th><th>30-day views</th><th>Approved comments</th></tr></thead><tbody><?php foreach ($popularStories as $popularStory): ?><tr><td><a href="<?= h(article_url((string) $popularStory['slug'])) ?>"><?= h((string) $popularStory['title']) ?></a></td><td><?= number_format((int) $popularStory['views']) ?></td><td><?= number_format((int) $popularStory['comments']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="empty-state dashboard-empty"><p>Published stories and readership will appear here.</p></div><?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
