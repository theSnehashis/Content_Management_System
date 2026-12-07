<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

require_admin();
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
    "SELECT p.title, p.slug, COUNT(DISTINCT v.id) AS views, COUNT(DISTINCT c.id) AS comments
     FROM posts p LEFT JOIN post_views v ON v.post_id = p.id
     LEFT JOIN comments c ON c.post_id = p.id AND c.status = 'approved'
     WHERE p.status = 'published' AND p.published_at <= NOW()
     GROUP BY p.id ORDER BY views DESC, comments DESC LIMIT 20"
)->fetchAll();

$pageTitle = 'Analytics';
$activePage = 'admin';
require __DIR__ . '/includes/header.php';
?>
<section class="dashboard admin-dashboard">
    <a class="back-link" href="admin.php">← Back to admin dashboard</a>
    <div class="dashboard-list-heading admin-page-heading"><div><p class="eyebrow"><span class="eyebrow-line"></span>Publishing and readership</p><h1>Analytics &amp; reports</h1></div></div>
    <section class="analytics-panel"><div class="analytics-heading"><h2>Monthly publishing</h2><a class="button button-outline" href="admin-analytics-export.php?report=monthly">Export CSV</a></div><?php if ($monthly === []): ?><p class="field-help">Published article statistics will appear here.</p><?php else: ?><div class="post-table-wrap"><table class="post-table"><thead><tr><th>Month</th><th>Articles published</th></tr></thead><tbody><?php foreach ($monthly as $row): ?><tr><td><?= h((string) $row['month']) ?></td><td><?= (int) $row['articles'] ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
    <section class="analytics-panel"><div class="analytics-heading"><h2>Author performance</h2><a class="button button-outline" href="admin-analytics-export.php?report=authors">Export CSV</a></div><div class="post-table-wrap"><table class="post-table"><thead><tr><th>Author</th><th>Articles</th><th>Published</th></tr></thead><tbody><?php foreach ($authors as $row): ?><tr><td><?= h((string) $row['name']) ?></td><td><?= (int) $row['articles'] ?></td><td><?= (int) $row['published'] ?></td></tr><?php endforeach; ?></tbody></table></div></section>
    <section class="analytics-panel"><div class="analytics-heading"><h2>Category performance</h2><a class="button button-outline" href="admin-analytics-export.php?report=categories">Export CSV</a></div><div class="post-table-wrap"><table class="post-table"><thead><tr><th>Category</th><th>Published articles</th></tr></thead><tbody><?php foreach ($categories as $row): ?><tr><td><?= h((string) $row['name']) ?></td><td><?= (int) $row['articles'] ?></td></tr><?php endforeach; ?></tbody></table></div></section>
    <section class="analytics-panel"><div class="analytics-heading"><h2>Most viewed and commented</h2><a class="button button-outline" href="admin-analytics-export.php?report=popular">Export CSV</a></div><div class="post-table-wrap"><table class="post-table"><thead><tr><th>Article</th><th>Views</th><th>Comments</th></tr></thead><tbody><?php foreach ($popular as $row): ?><tr><td><a href="<?= h(article_url((string) $row['slug'])) ?>"><?= h((string) $row['title']) ?></a></td><td><?= (int) $row['views'] ?></td><td><?= (int) $row['comments'] ?></td></tr><?php endforeach; ?></tbody></table></div></section>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
