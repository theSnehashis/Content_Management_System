<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$slug = trim((string) ($_GET['slug'] ?? ''));
$stmt = db()->prepare(
    'SELECT id, name, slug, bio, website, avatar_path, social_twitter, social_instagram, role, created_at
     FROM authors WHERE slug = :slug AND is_active = 1 LIMIT 1'
);
$stmt->execute(['slug' => $slug]);
$profile = $stmt->fetch();

if (!$profile) {
    http_response_code(404);
    require __DIR__ . '/404.php';
    exit;
}

$storiesStmt = db()->prepare(
    "SELECT p.id, p.title, p.slug, p.excerpt, p.content, p.featured_image, p.published_at,
        COALESCE((SELECT GROUP_CONCAT(c.name ORDER BY c.name SEPARATOR ', ')
            FROM post_categories pc JOIN categories c ON c.id = pc.category_id WHERE pc.post_id = p.id), p.category) AS category_names
     FROM posts p
     WHERE p.author_id = :aid AND p.status = 'published' AND p.published_at <= NOW()
     ORDER BY p.published_at DESC, p.id DESC"
);
$storiesStmt->execute(['aid' => $profile['id']]);
$stories = $storiesStmt->fetchAll();

$pageTitle = (string) $profile['name'];
$pageMetaDescription = (string) ($profile['bio'] !== '' ? $profile['bio'] : 'Stories by ' . $profile['name'] . ' on ' . site_setting('site_name', 'Fieldnotes'));
$canonicalUrl = author_profile_url((string) $profile['slug']);
$activePage = 'home';
require __DIR__ . '/includes/header.php';
?>
<section class="author-profile-page">
    <a class="back-link" href="index.php">← Back to the journal</a>
    <header class="author-hero-card">
        <?= avatar_html((string) $profile['name'], (string) ($profile['avatar_path'] ?? ''), true) ?>
        <div class="author-hero-copy">
            <p class="eyebrow"><span class="eyebrow-line"></span>Contributor · <?= h(ucfirst(str_replace('_', ' ', (string) $profile['role']))) ?></p>
            <h1><?= h((string) $profile['name']) ?></h1>
            <p class="author-hero-bio"><?= $profile['bio'] !== '' ? h((string) $profile['bio']) : 'Writing for ' . h(site_setting('site_name', 'Fieldnotes')) . '.' ?></p>
            <div class="author-hero-links">
                <span><?= count($stories) ?> published <?= count($stories) === 1 ? 'story' : 'stories' ?></span>
                <?php if (!empty($profile['website']) && preg_match('/^https?:\/\//i', (string) $profile['website'])): ?>
                    <a href="<?= h((string) $profile['website']) ?>" target="_blank" rel="noopener noreferrer">Website ↗</a>
                <?php endif; ?>
                <?php if (!empty($profile['social_twitter'])): ?>
                    <a href="https://x.com/<?= rawurlencode(ltrim((string) $profile['social_twitter'], '@')) ?>" target="_blank" rel="noopener noreferrer">X / Twitter ↗</a>
                <?php endif; ?>
                <?php if (!empty($profile['social_instagram'])): ?>
                    <a href="https://instagram.com/<?= rawurlencode(ltrim((string) $profile['social_instagram'], '@')) ?>" target="_blank" rel="noopener noreferrer">Instagram ↗</a>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <div class="section-heading" style="margin-top:44px;">
        <div><p class="eyebrow">Archive</p><h2>Stories by <?= h((string) $profile['name']) ?></h2></div>
    </div>
    <?php if ($stories === []): ?>
        <div class="empty-state dashboard-empty"><p>No published stories yet.</p></div>
    <?php else: ?>
        <div class="archive-grid magazine-grid">
            <?php foreach ($stories as $post): ?>
                <?php $readMinutes = reading_time_minutes((string) $post['content']); ?>
                <article class="archive-story magazine-card">
                    <?php if (!empty($post['featured_image'])): ?>
                        <a class="card-thumb" href="<?= h(article_url((string) $post['slug'])) ?>"><img src="<?= h((string) $post['featured_image']) ?>" alt="" loading="lazy"><em class="card-thumb-badge"><?= h((string) $post['category_names']) ?></em></a>
                    <?php endif; ?>
                    <div class="card-body">
                        <div class="story-meta"><span class="story-index"><?= h((string) $post['category_names']) ?></span><time><?= h(format_date((string) $post['published_at'])) ?></time></div>
                        <h3><a href="<?= h(article_url((string) $post['slug'])) ?>"><?= h((string) $post['title']) ?></a></h3>
                        <p><?= h((string) $post['excerpt']) ?></p>
                        <div class="archive-story-footer"><span><?= $readMinutes ?> min read</span><a href="<?= h(article_url((string) $post['slug'])) ?>">↗</a></div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
