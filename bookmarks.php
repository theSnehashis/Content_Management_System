<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$author = require_auth();
$pdo = db();

$statement = $pdo->prepare(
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

// Continue reading shelf (recent browser read sessions)
$viewerKey = reading_time_viewer_key();
$historyStmt = $pdo->prepare(
    "SELECT p.id, p.title, p.slug, p.excerpt, p.featured_image, p.category,
        SUM(r.seconds_read) AS total_seconds, MAX(r.updated_at) AS last_read_at
     FROM post_read_sessions r
     JOIN posts p ON p.id = r.post_id
     WHERE r.viewer_key = :vk AND p.status = 'published' AND p.published_at <= NOW()
     GROUP BY p.id
     ORDER BY last_read_at DESC LIMIT 6"
);
$historyStmt->execute(['vk' => $viewerKey]);
$readingHistory = $historyStmt->fetchAll();

// User's comment history by email
$commentsStmt = $pdo->prepare(
    "SELECT c.id, c.body, c.status, c.created_at, p.title AS post_title, p.slug
     FROM comments c JOIN posts p ON p.id = c.post_id
     WHERE c.email = :email
     ORDER BY c.created_at DESC LIMIT 20"
);
$commentsStmt->execute(['email' => $author['email']]);
$myComments = $commentsStmt->fetchAll();

$pageTitle = 'Reading list';
$activePage = 'bookmarks';
require __DIR__ . '/includes/header.php';
?>
<section class="dashboard">
    <div class="dashboard-heading">
        <div>
            <p class="eyebrow"><span class="eyebrow-line"></span>Your library</p>
            <h1>Saved for<br><em>later reading.</em></h1>
            <p class="dashboard-welcome"><?= count($savedPosts) ?> saved · <?= count($readingHistory) ?> recently read · <?= count($myComments) ?> comments</p>
        </div>
        <a class="button button-dark" href="index.php#latest">Discover more stories <span aria-hidden="true">↗</span></a>
    </div>

    <?php if ($readingHistory !== []): ?>
        <div class="section-heading" style="margin-top:20px;"><div><p class="eyebrow">Pick back up</p><h2>Continue reading</h2></div></div>
        <div class="popular-story-grid" style="margin-bottom:38px;">
            <?php foreach ($readingHistory as $rh): ?>
                <a class="popular-story" href="<?= h(article_url((string) $rh['slug'])) ?>">
                    <span><?= h(format_read_duration((int) $rh['total_seconds'])) ?> read</span>
                    <strong><?= h((string) $rh['title']) ?></strong>
                    <small><?= h((string) $rh['excerpt']) ?></small>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="section-heading"><div><p class="eyebrow">Bookmarks</p><h2>Your reading list</h2></div></div>
    <?php if ($savedPosts === []): ?>
        <div class="empty-state dashboard-empty">
            <span class="empty-icon">◇</span>
            <h3>Your reading list is quiet.</h3>
            <p>Tap <strong>Save</strong> on any story to keep it here for when you have a slow moment.</p>
            <a class="button button-dark" href="index.php#latest">Browse stories <span aria-hidden="true">↗</span></a>
        </div>
    <?php else: ?>
        <div class="archive-grid magazine-grid" style="margin-top: 22px;">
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

    <div class="section-heading" style="margin-top:46px;"><div><p class="eyebrow">Conversations</p><h2>Your comment history</h2></div></div>
    <?php if ($myComments === []): ?>
        <p class="field-help">Comments you leave using <?= h((string) $author['email']) ?> will appear here.</p>
    <?php else: ?>
        <div class="post-table-wrap">
            <table class="post-table">
                <thead><tr><th>Story</th><th>Comment</th><th>Status</th><th>Date</th></tr></thead>
                <tbody>
                <?php foreach ($myComments as $c): ?>
                    <tr>
                        <td><a href="<?= h(article_url((string) $c['slug'])) ?>"><?= h((string) $c['post_title']) ?></a></td>
                        <td><?= h(excerpt((string) $c['body'], 90)) ?></td>
                        <td><span class="status-pill status-<?= h((string) $c['status']) ?>"><?= h(ucfirst((string) $c['status'])) ?></span></td>
                        <td class="table-date"><?= h(format_date((string) $c['created_at'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
