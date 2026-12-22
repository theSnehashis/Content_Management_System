<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

require_admin();

$summary = [
    'views' => (int) db()->query('SELECT COUNT(*) FROM post_views')->fetchColumn(),
    'likes' => (int) db()->query('SELECT COUNT(*) FROM post_likes')->fetchColumn(),
    'bookmarks' => (int) db()->query('SELECT COUNT(*) FROM bookmarks')->fetchColumn(),
    'subscribers' => (int) db()->query("SELECT COUNT(*) FROM newsletter_subscribers WHERE status = 'active'")->fetchColumn(),
    'published' => (int) db()->query("SELECT COUNT(*) FROM posts WHERE status = 'published'")->fetchColumn(),
    'comments' => (int) db()->query("SELECT COUNT(*) FROM comments WHERE status = 'approved'")->fetchColumn(),
];

$monthly = db()->query(
    "SELECT DATE_FORMAT(published_at, '%Y-%m') AS month, COUNT(*) AS articles
     FROM posts WHERE status = 'published' AND published_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
     GROUP BY DATE_FORMAT(published_at, '%Y-%m') ORDER BY month DESC"
)->fetchAll();
$authors = db()->query(
    "SELECT a.name, COUNT(p.id) AS articles, SUM(p.status = 'published') AS published
     FROM authors a LEFT JOIN posts p ON p.author_id = a.id AND p.status <> 'trash'
     GROUP BY a.id, a.name ORDER BY articles DESC, a.name LIMIT 100"
)->fetchAll();
$categories = db()->query(
    "SELECT c.name, COUNT(DISTINCT p.id) AS articles
     FROM categories c LEFT JOIN post_categories pc ON pc.category_id = c.id
     LEFT JOIN posts p ON p.id = pc.post_id AND p.status = 'published' AND p.published_at <= NOW()
     GROUP BY c.id, c.name ORDER BY articles DESC, c.name"
)->fetchAll();
$popular = db()->query(
    "SELECT p.title, p.slug,
        COUNT(DISTINCT v.id) AS views,
        COUNT(DISTINCT c.id) AS comments,
        COUNT(DISTINCT l.id) AS likes,
        COUNT(DISTINCT b.id) AS saves
     FROM posts p
     LEFT JOIN post_views v ON v.post_id = p.id
     LEFT JOIN comments c ON c.post_id = p.id AND c.status = 'approved'
     LEFT JOIN post_likes l ON l.post_id = p.id
     LEFT JOIN bookmarks b ON b.post_id = p.id
     WHERE p.status = 'published' AND p.published_at <= NOW()
     GROUP BY p.id ORDER BY views DESC, likes DESC, comments DESC LIMIT 20"
)->fetchAll();

$maxViews = max(1, ...array_map(static fn (array $r): int => (int) $r['views'], $popular ?: [['views' => 1]]));
$maxCategoryArticles = max(1, ...array_map(static fn (array $r): int => (int) $r['articles'], $categories ?: [['articles' => 1]]));

$pageTitle = 'Analytics';
$activePage = 'admin';
require __DIR__ . '/includes/header.php';
?>
<section class="dashboard admin-dashboard">
    <a class="back-link" href="admin.php">← Back to admin dashboard</a>
    <div class="dashboard-list-heading admin-page-heading">
        <div><p class="eyebrow"><span class="eyebrow-line"></span>Publishing and readership</p><h1>Analytics &amp; reports</h1></div>
    </div>

    <div class="stats-grid analytics-kpis">
        <div class="stat-card"><span class="stat-label">Total views</span><strong><?= number_format($summary['views']) ?></strong><span>De-duplicated article reads</span></div>
        <div class="stat-card"><span class="stat-label">Published</span><strong><?= number_format($summary['published']) ?></strong><span>Live stories in journal</span></div>
        <div class="stat-card"><span class="stat-label">Appreciations</span><strong><?= number_format($summary['likes']) ?></strong><span>Reader heart reactions</span></div>
        <div class="stat-card"><span class="stat-label">Bookmarks</span><strong><?= number_format($summary['bookmarks']) ?></strong><span>Saved to reading lists</span></div>
        <div class="stat-card"><span class="stat-label">Comments</span><strong><?= number_format($summary['comments']) ?></strong><span>Approved discussions</span></div>
        <div class="stat-card"><span class="stat-label">Subscribers</span><strong><?= number_format($summary['subscribers']) ?></strong><span>Confirmed newsletter readers</span></div>
    </div>

    <div class="analytics-chart-grid">
        <section class="analytics-panel">
            <div class="analytics-heading"><h2>Top stories by readership</h2><a class="button button-outline" href="admin-analytics-export.php?report=popular">Export CSV</a></div>
            <?php if ($popular === []): ?>
                <p class="field-help">Published story readership will appear here.</p>
            <?php else: ?>
                <div class="bar-chart">
                    <?php foreach (array_slice($popular, 0, 8) as $row):
                        $pct = max(4, (int) round(((int) $row['views'] / $maxViews) * 100));
                    ?>
                        <div class="bar-chart-row">
                            <div class="bar-chart-label">
                                <a href="<?= h(article_url((string) $row['slug'])) ?>"><?= h((string) $row['title']) ?></a>
                                <span><?= number_format((int) $row['views']) ?> views · <?= (int) $row['likes'] ?> ♥ · <?= (int) $row['saves'] ?> saved</span>
                            </div>
                            <div class="bar-chart-track"><span class="bar-chart-fill" style="width: <?= $pct ?>%"></span></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="analytics-panel">
            <div class="analytics-heading"><h2>Stories by category</h2><a class="button button-outline" href="admin-analytics-export.php?report=categories">Export CSV</a></div>
            <?php if ($categories === []): ?>
                <p class="field-help">Create categories to track topic distribution.</p>
            <?php else: ?>
                <div class="bar-chart">
                    <?php foreach ($categories as $row):
                        $pct = (int) $row['articles'] > 0 ? max(8, (int) round(((int) $row['articles'] / $maxCategoryArticles) * 100)) : 2;
                    ?>
                        <div class="bar-chart-row">
                            <div class="bar-chart-label">
                                <span><?= h((string) $row['name']) ?></span>
                                <span><?= (int) $row['articles'] ?> <?= (int) $row['articles'] === 1 ? 'story' : 'stories' ?></span>
                            </div>
                            <div class="bar-chart-track"><span class="bar-chart-fill bar-fill-accent" style="width: <?= $pct ?>%"></span></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <section class="analytics-panel"><div class="analytics-heading"><h2>Monthly publishing</h2><a class="button button-outline" href="admin-analytics-export.php?report=monthly">Export CSV</a></div><?php if ($monthly === []): ?><p class="field-help">Published article statistics will appear here.</p><?php else: ?><div class="post-table-wrap"><table class="post-table"><thead><tr><th>Month</th><th>Articles published</th></tr></thead><tbody><?php foreach ($monthly as $row): ?><tr><td><?= h((string) $row['month']) ?></td><td><?= (int) $row['articles'] ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
    <section class="analytics-panel"><div class="analytics-heading"><h2>Author performance</h2><a class="button button-outline" href="admin-analytics-export.php?report=authors">Export CSV</a></div><div class="post-table-wrap"><table class="post-table"><thead><tr><th>Author</th><th>Articles</th><th>Published</th></tr></thead><tbody><?php foreach ($authors as $row): ?><tr><td><?= h((string) $row['name']) ?></td><td><?= (int) $row['articles'] ?></td><td><?= (int) $row['published'] ?></td></tr><?php endforeach; ?></tbody></table></div></section>
    <section class="analytics-panel"><div class="analytics-heading"><h2>Engagement breakdown</h2><a class="button button-outline" href="admin-analytics-export.php?report=popular">Export CSV</a></div><div class="post-table-wrap"><table class="post-table"><thead><tr><th>Article</th><th>Views</th><th>Likes</th><th>Bookmarks</th><th>Comments</th></tr></thead><tbody><?php foreach ($popular as $row): ?><tr><td><a href="<?= h(article_url((string) $row['slug'])) ?>"><?= h((string) $row['title']) ?></a></td><td><?= (int) $row['views'] ?></td><td><?= (int) $row['likes'] ?></td><td><?= (int) $row['saves'] ?></td><td><?= (int) $row['comments'] ?></td></tr><?php endforeach; ?></tbody></table></div></section>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
