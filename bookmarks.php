<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$author = require_auth();
$statement = db()->prepare(
    "SELECT p.id, p.title, p.slug, p.excerpt, p.content, p.featured_image, p.published_at,
        a.name AS author_name,
        COALESCE((SELECT GROUP_CONCAT(c.name ORDER BY c.name SEPARATOR ', ')
            FROM post_categories pc JOIN categories c ON c.id = pc.category_id WHERE pc.post_id = p.id), p.category) AS category_names,
        b.created_at AS saved_at
     FROM bookmarks b
     JOIN posts p ON p.id = b.post_id
     JOIN authors a ON a.id = p.author_id
     WHERE b.user_id = :user_id AND p.status = 'published' AND p.published_at <= NOW()
     ORDER BY b.created_at DESC"
);
$statement->execute(['user_id' => $author['id']]);
$savedPosts = $statement->fetchAll();

$pageTitle = 'Reading list';
$activePage = 'bookmarks';
require __DIR__ . '/includes/header.php';
?>
<section class="dashboard">
    <div class="dashboard-heading">
        <div>
            <p class="eyebrow"><span class="eyebrow-line"></span>Your library</p>
            <h1>Saved for<br><em>later reading.</em></h1>
            <p class="dashboard-welcome"><?= count($savedPosts) ?> <?= count($savedPosts) === 1 ? 'story' : 'stories' ?> tucked away in your private reading list.</p>
        </div>
        <a class="button button-dark" href="index.php#latest">Discover more stories <span aria-hidden="true">↗</span></a>
    </div>

    <?php if ($savedPosts === []): ?>
        <div class="empty-state dashboard-empty">
            <span class="empty-icon">◇</span>
            <h3>Your reading list is quiet.</h3>
            <p>Tap <strong>Save</strong> on any story to keep it here for when you have a slow moment.</p>
            <a class="button button-dark" href="index.php#latest">Browse stories <span aria-hidden="true">↗</span></a>
        </div>
    <?php else: ?>
        <div class="archive-grid magazine-grid" style="margin-top: 28px;">
            <?php foreach ($savedPosts as $post): ?>
                <?php $readMinutes = reading_time_minutes((string) $post['content']); ?>
                <article class="archive-story magazine-card">
                    <?php if (!empty($post['featured_image'])): ?>
                        <a class="card-thumb" href="<?= h(article_url((string) $post['slug'])) ?>" aria-label="Read <?= h((string) $post['title']) ?>">
                            <img src="<?= h((string) $post['featured_image']) ?>" alt="" loading="lazy">
                        </a>
                    <?php endif; ?>
                    <div class="card-body">
                        <div class="story-meta">
                            <span class="story-index"><?= h((string) $post['category_names']) ?></span>
                            <time>Saved <?= h(format_date((string) $post['saved_at'])) ?></time>
                        </div>
                        <h3><a href="<?= h(article_url((string) $post['slug'])) ?>"><?= h((string) $post['title']) ?></a></h3>
                        <p><?= h((string) $post['excerpt']) ?></p>
                        <div class="archive-story-footer">
                            <span><?= h((string) $post['author_name']) ?> <span aria-hidden="true">·</span> <?= $readMinutes ?> min read</span>
                            <a href="<?= h(article_url((string) $post['slug'])) ?>" aria-label="Read <?= h((string) $post['title']) ?>">↗</a>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
