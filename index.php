<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$query = trim((string) ($_GET['q'] ?? ''));
$category = trim((string) ($_GET['category'] ?? ''));
$tag = trim((string) ($_GET['tag'] ?? ''));
$from = trim((string) ($_GET['from'] ?? ''));
$to = trim((string) ($_GET['to'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 6;

foreach (['from' => $from, 'to' => $to] as $filterName => $dateValue) {
    if ($dateValue !== '') {
        $validDate = DateTime::createFromFormat('!Y-m-d', $dateValue);
        $dateErrors = DateTime::getLastErrors();
        if (!$validDate || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
            || $validDate->format('Y-m-d') !== $dateValue) {
            http_response_code(400);
            exit('Invalid publication date filter.');
        }
    }
}

$conditions = ["p.status = 'published'", 'p.published_at <= NOW()'];
$parameters = [];
if ($query !== '') {
    $conditions[] = '(p.title LIKE :title_query OR p.excerpt LIKE :excerpt_query OR p.content LIKE :content_query)';
    $searchValue = '%' . $query . '%';
    $parameters['title_query'] = $searchValue;
    $parameters['excerpt_query'] = $searchValue;
    $parameters['content_query'] = $searchValue;
}
if ($category !== '') {
    $conditions[] = 'EXISTS (SELECT 1 FROM post_categories pc_filter JOIN categories c_filter ON c_filter.id = pc_filter.category_id WHERE pc_filter.post_id = p.id AND c_filter.slug = :category_slug)';
    $parameters['category_slug'] = $category;
}
if ($tag !== '') {
    $conditions[] = 'EXISTS (SELECT 1 FROM post_tags pt_filter JOIN tags t_filter ON t_filter.id = pt_filter.tag_id WHERE pt_filter.post_id = p.id AND t_filter.slug = :tag_slug)';
    $parameters['tag_slug'] = $tag;
}
if ($from !== '') {
    $conditions[] = 'p.published_at >= :date_from';
    $parameters['date_from'] = $from . ' 00:00:00';
}
if ($to !== '') {
    $conditions[] = 'p.published_at <= :date_to';
    $parameters['date_to'] = $to . ' 23:59:59';
}
$where = implode(' AND ', $conditions);

$count = db()->prepare("SELECT COUNT(*) FROM posts p WHERE $where");
$count->execute($parameters);
$totalPosts = (int) $count->fetchColumn();
$totalPages = max(1, (int) ceil($totalPosts / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$statement = db()->prepare(
    "SELECT p.id, p.title, p.slug, p.excerpt, p.content, p.category, p.featured_image, p.published_at,
        a.name AS author_name,
        COALESCE(GROUP_CONCAT(DISTINCT c.name ORDER BY c.name SEPARATOR ', '), p.category) AS category_names,
        GROUP_CONCAT(DISTINCT t.name ORDER BY t.name SEPARATOR ', ') AS tag_names
     FROM posts p
     JOIN authors a ON a.id = p.author_id
     LEFT JOIN post_categories pc ON pc.post_id = p.id
     LEFT JOIN categories c ON c.id = pc.category_id
     LEFT JOIN post_tags pt ON pt.post_id = p.id
     LEFT JOIN tags t ON t.id = pt.tag_id
     WHERE $where
     GROUP BY p.id, a.name
     ORDER BY p.published_at DESC, p.id DESC
     LIMIT :limit OFFSET :offset"
);
foreach ($parameters as $key => $value) {
    $statement->bindValue(':' . $key, $value, PDO::PARAM_STR);
}
$statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
$statement->bindValue(':offset', $offset, PDO::PARAM_INT);
$statement->execute();
$posts = $statement->fetchAll();

$categories = db()->query(
    "SELECT DISTINCT c.name, c.slug FROM categories c
     JOIN post_categories pc ON pc.category_id = c.id
     JOIN posts p ON p.id = pc.post_id
     WHERE p.status = 'published' AND p.published_at <= NOW() ORDER BY c.name"
)->fetchAll();
$tags = db()->query(
    "SELECT DISTINCT t.name, t.slug FROM tags t
     JOIN post_tags pt ON pt.tag_id = t.id
     JOIN posts p ON p.id = pt.post_id
     WHERE p.status = 'published' AND p.published_at <= NOW() ORDER BY t.name"
)->fetchAll();
$popularPosts = db()->query(
    "SELECT p.id, p.title, p.slug, p.excerpt, COUNT(v.id) AS views
     FROM posts p JOIN post_views v ON v.post_id = p.id AND v.viewed_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
     WHERE p.status = 'published' AND p.published_at <= NOW()
     GROUP BY p.id ORDER BY views DESC, p.published_at DESC LIMIT 3"
)->fetchAll();
$featuredPosts = db()->query(
    "SELECT id, title, slug, excerpt, featured_image FROM posts
     WHERE is_featured = 1 AND status = 'published' AND published_at <= NOW()
     ORDER BY published_at DESC, id DESC LIMIT 3"
)->fetchAll();

$pageTitle = 'Stories';
$activePage = 'home';
require __DIR__ . '/includes/header.php';
?>
<section class="hero">
    <div class="hero-copy">
        <p class="eyebrow"><span class="eyebrow-line"></span> A journal for the curious</p>
        <h1>Ideas worth<br><em>spending time with.</em></h1>
        <p class="hero-description"><?= h(site_setting('site_description', 'An independent journal for curious minds.')) ?></p>
        <a class="text-link" href="#latest">Explore the journal <span aria-hidden="true">↓</span></a>
    </div>
    <div class="hero-art" aria-hidden="true"><div class="art-sun"></div><div class="art-shape art-shape-back"></div><div class="art-shape art-shape-front"></div><span class="art-note">VOL. 01&nbsp; · &nbsp;EST. 2025</span><span class="art-vertical">OBSERVE &nbsp;·&nbsp; REFLECT &nbsp;·&nbsp; SHARE</span></div>
</section>

<?php if ($popularPosts !== []): ?>
    <section class="popular-section">
        <div class="section-heading"><div><p class="eyebrow">Reader favorites</p><h2>Popular this month</h2></div></div>
        <div class="popular-story-grid"><?php foreach ($popularPosts as $popular): ?><a href="<?= h(article_url((string) $popular['slug'])) ?>" class="popular-story"><span><?= number_format((int) $popular['views']) ?> reads</span><strong><?= h((string) $popular['title']) ?></strong><small><?= h((string) $popular['excerpt']) ?></small></a><?php endforeach; ?></div>
    </section>
<?php endif; ?>
<?php if ($featuredPosts !== []): ?>
    <section class="popular-section featured-section">
        <div class="section-heading"><div><p class="eyebrow">Selected by our editors</p><h2>Featured stories</h2></div></div>
        <div class="popular-story-grid"><?php foreach ($featuredPosts as $featured): ?><a href="<?= h(article_url((string) $featured['slug'])) ?>" class="popular-story"><?php if (!empty($featured['featured_image'])): ?><img src="<?= h((string) $featured['featured_image']) ?>" alt="" loading="lazy"><?php endif; ?><span>Editor's pick</span><strong><?= h((string) $featured['title']) ?></strong><small><?= h((string) $featured['excerpt']) ?></small></a><?php endforeach; ?></div>
    </section>
<?php endif; ?>

<section class="stories-section" id="latest">
    <div class="section-heading">
        <div><p class="eyebrow">The latest thinking</p><h2><?= $query !== '' ? 'Search results' : 'Stories from the journal' ?></h2></div>
        <span class="result-count"><?= number_format($totalPosts) ?> <?= $totalPosts === 1 ? 'story' : 'stories' ?></span>
    </div>
    <form class="filter-bar discovery-filter" action="index.php#latest" method="get">
        <label class="search-field"><span class="sr-only">Search stories</span><span class="search-icon" aria-hidden="true">⌕</span><input type="search" name="q" value="<?= h($query) ?>" placeholder="Search ideas, topics, authors…"></label>
        <label class="category-select"><span class="sr-only">Filter by category</span><select name="category"><option value="">All categories</option><?php foreach ($categories as $option): ?><option value="<?= h((string) $option['slug']) ?>" <?= $category === $option['slug'] ? 'selected' : '' ?>><?= h((string) $option['name']) ?></option><?php endforeach; ?></select></label>
        <label class="category-select"><span class="sr-only">Filter by tag</span><select name="tag"><option value="">All tags</option><?php foreach ($tags as $option): ?><option value="<?= h((string) $option['slug']) ?>" <?= $tag === $option['slug'] ? 'selected' : '' ?>><?= h((string) $option['name']) ?></option><?php endforeach; ?></select></label>
        <label class="date-filter">From<input type="date" name="from" value="<?= h($from) ?>"></label>
        <label class="date-filter">To<input type="date" name="to" value="<?= h($to) ?>"></label>
        <button class="button button-dark filter-button" type="submit">Search <span aria-hidden="true">↗</span></button>
    </form>

    <?php if ($posts === []): ?>
        <div class="empty-state public-empty"><span class="empty-icon">✳</span><h3><?= $query !== '' || $category !== '' || $tag !== '' || $from !== '' || $to !== '' ? 'No stories found' : 'The first page is still unwritten.' ?></h3><p><?= $query !== '' || $category !== '' || $tag !== '' || $from !== '' || $to !== '' ? 'Try another search or clear the filters.' : 'Our authors are gathering their thoughts. Check back soon, or sign in to write the first story.' ?></p><?php if ($query !== '' || $category !== '' || $tag !== '' || $from !== '' || $to !== ''): ?><a class="text-link" href="index.php#latest">Clear filters <span aria-hidden="true">↗</span></a><?php endif; ?></div>
    <?php else: ?>
        <div class="story-grid">
            <?php foreach ($posts as $index => $post): ?>
                <?php $wordCount = str_word_count(strip_tags((string) $post['content'])); ?>
                <article class="story-card">
                    <a class="story-art story-art-<?= ($index % 4) + 1 ?><?= !empty($post['featured_image']) ? ' has-featured-image' : '' ?>" href="<?= h(article_url((string) $post['slug'])) ?>" aria-label="Read <?= h((string) $post['title']) ?>">
                        <?php if (!empty($post['featured_image'])): ?><img src="<?= h((string) $post['featured_image']) ?>" alt="" loading="lazy"><?php endif; ?>
                        <span class="story-art-number"><?= str_pad((string) ($offset + $index + 1), 2, '0', STR_PAD_LEFT) ?></span><span class="story-art-symbol" aria-hidden="true"><?= ['◌', '✳', '⌁', '◍'][$index % 4] ?></span><span class="story-art-category"><?= h((string) $post['category_names']) ?></span>
                    </a>
                    <div class="story-card-body"><div class="story-meta"><span><?= h((string) $post['category_names']) ?></span><span class="meta-dot">·</span><time><?= h(format_date((string) $post['published_at'])) ?></time></div><h3><a href="<?= h(article_url((string) $post['slug'])) ?>"><?= h((string) $post['title']) ?></a></h3><p><?= h((string) $post['excerpt']) ?></p>
                        <?php if ($post['tag_names']): ?><p class="story-tag-list"><?php foreach (explode(', ', (string) $post['tag_names']) as $tagName): ?><span><?= h($tagName) ?></span><?php endforeach; ?></p><?php endif; ?>
                        <div class="story-byline"><span class="author-avatar"><?= h(strtoupper(substr((string) $post['author_name'], 0, 1))) ?></span><span><?= h((string) $post['author_name']) ?></span><span class="reading-time"><?= max(1, (int) ceil($wordCount / 220)) ?> min read</span></div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
        <?php if ($totalPages > 1): ?><nav class="pagination" aria-label="Story pages"><?php if ($page > 1): ?><a href="?q=<?= urlencode($query) ?>&amp;category=<?= urlencode($category) ?>&amp;tag=<?= urlencode($tag) ?>&amp;from=<?= urlencode($from) ?>&amp;to=<?= urlencode($to) ?>&amp;page=<?= $page - 1 ?>#latest">← Previous</a><?php endif; ?><span>Page <?= $page ?> of <?= $totalPages ?></span><?php if ($page < $totalPages): ?><a href="?q=<?= urlencode($query) ?>&amp;category=<?= urlencode($category) ?>&amp;tag=<?= urlencode($tag) ?>&amp;from=<?= urlencode($from) ?>&amp;to=<?= urlencode($to) ?>&amp;page=<?= $page + 1 ?>#latest">Next →</a><?php endif; ?></nav><?php endif; ?>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
