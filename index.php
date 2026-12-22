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
    $conditions[] = '(MATCH(p.title, p.excerpt, p.content) AGAINST (:ft_query IN NATURAL LANGUAGE MODE) OR p.title LIKE :title_query OR p.excerpt LIKE :excerpt_query OR a.name LIKE :author_query)';
    $searchValue = '%' . $query . '%';
    $parameters['ft_query'] = $query;
    $parameters['title_query'] = $searchValue;
    $parameters['excerpt_query'] = $searchValue;
    $parameters['author_query'] = $searchValue;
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

$count = db()->prepare("SELECT COUNT(*) FROM posts p JOIN authors a ON a.id = p.author_id WHERE $where");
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
$leadPost = $posts[0] ?? null;
$archivePosts = array_slice($posts, 1);

$categories = db()->query(
    "SELECT c.name, c.slug, COUNT(DISTINCT p.id) AS story_count
     FROM categories c
     JOIN post_categories pc ON pc.category_id = c.id
     JOIN posts p ON p.id = pc.post_id
     WHERE p.status = 'published' AND p.published_at <= NOW()
     GROUP BY c.id, c.name, c.slug
     ORDER BY c.name"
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

$siteName = site_setting('site_name', 'Fieldnotes');
$siteDescription = site_setting('site_description', 'An independent journal for curious minds.');
$hasActiveFilters = $query !== '' || $category !== '' || $tag !== '' || $from !== '' || $to !== '';
$filterUrl = static function (array $overrides = []) use ($query, $category, $tag, $from, $to): string {
    $params = array_merge([
        'q' => $query,
        'category' => $category,
        'tag' => $tag,
        'from' => $from,
        'to' => $to,
    ], $overrides);
    $params = array_filter($params, static fn ($value): bool => $value !== '');
    return 'index.php' . ($params !== [] ? '?' . http_build_query($params) : '') . '#latest';
};

$pageTitle = $query !== '' ? 'Search: ' . $query : 'Stories';
$ogType = 'website';
$canonicalUrl = absolute_url();
$preloadHeroImage = site_setting('hero_image_path');
$structuredData = [
    '@context' => 'https://schema.org',
    '@type' => 'WebSite',
    'name' => $siteName,
    'description' => $siteDescription,
    'url' => $canonicalUrl,
    'potentialAction' => [
        '@type' => 'SearchAction',
        'target' => absolute_url('index.php?q={search_term_string}'),
        'query-input' => 'required name=search_term_string',
    ],
];
$activePage = 'home';
require __DIR__ . '/includes/header.php';
?>
<section class="hero editorial-masthead">
    <div class="masthead-topline">
        <p class="eyebrow masthead-label"><span class="eyebrow-line"></span> Independent journal</p>
        <span class="masthead-date">VOL. 01 <span aria-hidden="true">/</span> <?= h(date('F Y')) ?></span>
    </div>
    <div class="masthead-layout">
        <div class="hero-copy">
            <h1><?= h(site_setting('site_name', 'Fieldnotes')) ?><span class="masthead-period">.</span></h1>
            <div class="hero-foot">
                <p class="hero-description"><?= h(site_setting('site_description', 'An independent journal for curious minds.')) ?></p>
                <a class="masthead-cta" href="#latest">Explore the journal <span aria-hidden="true">↘</span></a>
            </div>
        </div>
        <aside class="masthead-manifesto<?= site_setting('hero_image_path') !== '' ? ' has-hero-image' : '' ?>" aria-label="A journal for curious people">
            <?php if (site_setting('hero_image_path') !== ''): ?><img class="manifesto-image" src="<?= h(site_setting('hero_image_path')) ?>" alt="" fetchpriority="high"><?php endif; ?>
            <span class="manifesto-label">A JOURNAL FOR THE CURIOUS</span>
            <p class="manifesto-type">Look<br><em>closer.</em></p>
            <div class="manifesto-footer"><span>Ideas, people &amp; places</span><span aria-hidden="true">FN—01</span></div>
        </aside>
    </div>
    <div class="masthead-bottom"><span>Thoughtful writing, made to be read slowly.</span><span><?= number_format($totalPosts) ?> <?= $totalPosts === 1 ? 'story' : 'stories' ?> <?= $hasActiveFilters ? 'found' : 'in the journal' ?></span></div>
</section>

<?php if ($categories !== []): ?>
    <nav class="quick-topics" aria-label="Browse by topic">
        <span class="quick-topics-label">Topics</span>
        <a class="topic-pill<?= $category === '' && $tag === '' ? ' is-active' : '' ?>" href="index.php#latest">All stories</a>
        <?php foreach ($categories as $topic): ?>
            <a class="topic-pill<?= $category === $topic['slug'] ? ' is-active' : '' ?>" href="<?= h($filterUrl(['category' => (string) $topic['slug']])) ?>"><?= h((string) $topic['name']) ?> <span class="topic-count"><?= (int) $topic['story_count'] ?></span></a>
        <?php endforeach; ?>
    </nav>
<?php endif; ?>

<?php if (count($popularPosts) > 1): ?>
    <section class="popular-section">
        <div class="section-heading"><div><p class="eyebrow">The reading list</p><h2>Most read</h2></div></div>
        <div class="popular-story-grid"><?php foreach ($popularPosts as $popular): ?><a href="<?= h(article_url((string) $popular['slug'])) ?>" class="popular-story"><span><?= number_format((int) $popular['views']) ?> reads</span><strong><?= h((string) $popular['title']) ?></strong><small><?= h((string) $popular['excerpt']) ?></small></a><?php endforeach; ?></div>
    </section>
<?php endif; ?>
<?php if ($featuredPosts !== [] && $page === 1 && !$hasActiveFilters): ?>
    <section class="popular-section featured-section">
        <div class="section-heading"><div><p class="eyebrow">From the editors</p><h2>Worth your time</h2></div></div>
        <div class="featured-editorial-grid">
            <?php foreach ($featuredPosts as $fIdx => $featured): ?>
                <a href="<?= h(article_url((string) $featured['slug'])) ?>" class="featured-editorial-card">
                    <?php if (!empty($featured['featured_image'])): ?>
                        <div class="featured-card-media"><img src="<?= h((string) $featured['featured_image']) ?>" alt="" loading="lazy"></div>
                    <?php endif; ?>
                    <div class="featured-card-copy">
                        <span class="featured-card-index">0<?= $fIdx + 1 ?> · Editor's pick</span>
                        <strong><?= h((string) $featured['title']) ?></strong>
                        <small><?= h((string) $featured['excerpt']) ?></small>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<section class="stories-section" id="latest">
    <div class="section-heading">
        <div><p class="eyebrow"><?= $query !== '' ? 'Your search' : 'Fresh from the journal' ?></p><h2><?= $query !== '' ? 'Search results' : 'Latest stories' ?></h2></div>
        <span class="result-count"><?= number_format($totalPosts) ?> <?= $totalPosts === 1 ? 'story' : 'stories' ?></span>
    </div>
    <form class="filter-bar discovery-filter" action="index.php#latest" method="get">
        <label class="search-field"><span class="sr-only">Search stories</span><span class="search-icon" aria-hidden="true">⌕</span><input type="search" id="journal-search-input" name="q" value="<?= h($query) ?>" placeholder="Search ideas, topics, authors…"><kbd class="search-kbd" aria-hidden="true">/</kbd></label>
        <label class="category-select"><span class="sr-only">Filter by category</span><select name="category"><option value="">All categories</option><?php foreach ($categories as $option): ?><option value="<?= h((string) $option['slug']) ?>" <?= $category === $option['slug'] ? 'selected' : '' ?>><?= h((string) $option['name']) ?></option><?php endforeach; ?></select></label>
        <label class="category-select"><span class="sr-only">Filter by tag</span><select name="tag"><option value="">All tags</option><?php foreach ($tags as $option): ?><option value="<?= h((string) $option['slug']) ?>" <?= $tag === $option['slug'] ? 'selected' : '' ?>><?= h((string) $option['name']) ?></option><?php endforeach; ?></select></label>
        <label class="date-filter">From<input type="date" name="from" value="<?= h($from) ?>"></label>
        <label class="date-filter">To<input type="date" name="to" value="<?= h($to) ?>"></label>
        <button class="button button-dark filter-button" type="submit">Search <span aria-hidden="true">↗</span></button>
    </form>
    <?php if ($hasActiveFilters): ?>
        <div class="active-filters" aria-label="Active filters">
            <?php if ($query !== ''): ?><a class="filter-chip" href="<?= h($filterUrl(['q' => ''])) ?>">Search: “<?= h($query) ?>” <span aria-hidden="true">×</span></a><?php endif; ?>
            <?php if ($category !== ''): ?><a class="filter-chip" href="<?= h($filterUrl(['category' => ''])) ?>">Category: <?= h($category) ?> <span aria-hidden="true">×</span></a><?php endif; ?>
            <?php if ($tag !== ''): ?><a class="filter-chip" href="<?= h($filterUrl(['tag' => ''])) ?>">Tag: #<?= h($tag) ?> <span aria-hidden="true">×</span></a><?php endif; ?>
            <?php if ($from !== ''): ?><a class="filter-chip" href="<?= h($filterUrl(['from' => ''])) ?>">From: <?= h($from) ?> <span aria-hidden="true">×</span></a><?php endif; ?>
            <?php if ($to !== ''): ?><a class="filter-chip" href="<?= h($filterUrl(['to' => ''])) ?>">To: <?= h($to) ?> <span aria-hidden="true">×</span></a><?php endif; ?>
            <a class="filter-chip-clear" href="index.php#latest">Clear all</a>
        </div>
    <?php endif; ?>

    <?php if ($posts === []): ?>
        <div class="empty-state public-empty"><span class="empty-icon" aria-hidden="true">—</span><h3><?= $hasActiveFilters ? 'Nothing turned up.' : 'The journal is just getting started.' ?></h3><p><?= $hasActiveFilters ? 'Try a different search, or clear the filters to see every story.' : 'There are no published stories yet. Come back soon, or sign in to start writing.' ?></p><?php if ($hasActiveFilters): ?><a class="text-link" href="index.php#latest">Clear filters <span aria-hidden="true">↗</span></a><?php endif; ?></div>
    <?php else: ?>
        <?php $leadReadMinutes = reading_time_minutes((string) $leadPost['content']); ?>
        <article class="lead-story">
            <a class="lead-story-art<?= !empty($leadPost['featured_image']) ? ' has-image' : '' ?>" href="<?= h(article_url((string) $leadPost['slug'])) ?>" aria-label="Read <?= h((string) $leadPost['title']) ?>">
                <?php if (!empty($leadPost['featured_image'])): ?>
                    <img src="<?= h((string) $leadPost['featured_image']) ?>" alt="" loading="lazy">
                <?php else: ?>
                    <span class="lead-art-top"><?= h(strtoupper(site_setting('site_name', 'Fieldnotes'))) ?> <span>— NO. <?= str_pad((string) ($offset + 1), 2, '0', STR_PAD_LEFT) ?></span></span>
                    <span class="lead-art-mark" aria-hidden="true">“</span>
                    <span class="lead-art-bottom">A STORY TO STAY WITH YOU <span>↗</span></span>
                <?php endif; ?>
            </a>
            <div class="lead-story-copy">
                <div class="story-meta"><span class="story-index">THE LATEST</span><span><?= h((string) $leadPost['category_names']) ?></span><time><?= h(format_date((string) $leadPost['published_at'])) ?></time></div>
                <h3><a href="<?= h(article_url((string) $leadPost['slug'])) ?>"><?= h((string) $leadPost['title']) ?></a></h3>
                <p class="lead-story-excerpt"><?= h((string) $leadPost['excerpt']) ?></p>
                <div class="lead-story-footer">
                    <div class="story-byline"><span class="author-avatar"><?= h(strtoupper(substr((string) $leadPost['author_name'], 0, 1))) ?></span><span><?= h((string) $leadPost['author_name']) ?></span><span class="reading-time"><?= $leadReadMinutes ?> min read</span></div>
                    <a class="lead-read-link" href="<?= h(article_url((string) $leadPost['slug'])) ?>">Read the story <span aria-hidden="true">↗</span></a>
                </div>
            </div>
        </article>
        <?php if ($archivePosts !== []): ?>
            <div class="archive-heading"><span>MORE FROM THE JOURNAL</span><span>CONTINUE READING ↓</span></div>
            <div class="archive-grid magazine-grid">
                <?php foreach ($archivePosts as $index => $post): ?>
                    <?php $readMinutes = reading_time_minutes((string) $post['content']); ?>
                    <article class="archive-story magazine-card">
                        <a class="card-thumb<?= !empty($post['featured_image']) ? '' : ' card-thumb-fallback' ?>" href="<?= h(article_url((string) $post['slug'])) ?>" aria-label="Read <?= h((string) $post['title']) ?>">
                            <?php if (!empty($post['featured_image'])): ?>
                                <img src="<?= h((string) $post['featured_image']) ?>" alt="" loading="lazy">
                            <?php else: ?>
                                <span>No. <?= str_pad((string) ($offset + $index + 2), 2, '0', STR_PAD_LEFT) ?></span>
                            <?php endif; ?>
                            <em class="card-thumb-badge"><?= h((string) $post['category_names']) ?></em>
                        </a>
                        <div class="card-body">
                            <div class="story-meta"><span class="story-index">No. <?= str_pad((string) ($offset + $index + 2), 2, '0', STR_PAD_LEFT) ?></span><time><?= h(format_date((string) $post['published_at'])) ?></time></div>
                            <h3><a href="<?= h(article_url((string) $post['slug'])) ?>"><?= h((string) $post['title']) ?></a></h3>
                            <p><?= h((string) $post['excerpt']) ?></p>
                            <?php if ($post['tag_names']): ?><p class="story-tag-list"><?php foreach (explode(', ', (string) $post['tag_names']) as $tagName): ?><span><?= h($tagName) ?></span><?php endforeach; ?></p><?php endif; ?>
                            <div class="archive-story-footer"><span><?= h((string) $post['author_name']) ?> <span aria-hidden="true">·</span> <?= $readMinutes ?> min read</span><a href="<?= h(article_url((string) $post['slug'])) ?>" aria-label="Read <?= h((string) $post['title']) ?>">↗</a></div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php if ($page === 1 && !$hasActiveFilters): ?>
            <section class="editorial-interlude" aria-label="Journal philosophy">
                <p class="eyebrow">A slower internet</p>
                <blockquote>“The things worth noticing rarely shout. Good writing gives them room to speak.”</blockquote>
                <div class="editorial-interlude-actions">
                    <a class="button button-dark" href="register.php">Write for <?= h(site_setting('site_name', 'Fieldnotes')) ?> <span aria-hidden="true">↗</span></a>
                    <a class="text-link" href="feed.xml">Subscribe via RSS <span aria-hidden="true">↗</span></a>
                </div>
            </section>
        <?php endif; ?>
        <?php if ($totalPages > 1): ?><nav class="pagination" aria-label="Story pages"><?php if ($page > 1): ?><a href="?q=<?= urlencode($query) ?>&amp;category=<?= urlencode($category) ?>&amp;tag=<?= urlencode($tag) ?>&amp;from=<?= urlencode($from) ?>&amp;to=<?= urlencode($to) ?>&amp;page=<?= $page - 1 ?>#latest">← Previous</a><?php endif; ?><span>Page <?= $page ?> of <?= $totalPages ?></span><?php if ($page < $totalPages): ?><a href="?q=<?= urlencode($query) ?>&amp;category=<?= urlencode($category) ?>&amp;tag=<?= urlencode($tag) ?>&amp;from=<?= urlencode($from) ?>&amp;to=<?= urlencode($to) ?>&amp;page=<?= $page + 1 ?>#latest">Next →</a><?php endif; ?></nav><?php endif; ?>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
