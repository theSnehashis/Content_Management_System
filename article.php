<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$slug = trim((string) ($_GET['slug'] ?? ''));
$statement = db()->prepare(
    "SELECT p.*, a.name AS author_name, a.slug AS author_slug, a.bio AS author_bio, a.website AS author_website, a.avatar_path AS author_avatar,
        COALESCE((SELECT GROUP_CONCAT(c.name ORDER BY c.name SEPARATOR ', ')
            FROM post_categories pc JOIN categories c ON c.id = pc.category_id WHERE pc.post_id = p.id), p.category) AS category_names,
        (SELECT GROUP_CONCAT(t.name ORDER BY t.name SEPARATOR ', ')
            FROM post_tags pt JOIN tags t ON t.id = pt.tag_id WHERE pt.post_id = p.id) AS tag_names
     FROM posts p
     JOIN authors a ON a.id = p.author_id
     WHERE p.slug = :slug AND p.status = 'published' AND p.published_at <= NOW()
     LIMIT 1"
);
$statement->execute(['slug' => $slug]);
$post = $statement->fetch();
if (!$post && $slug !== '') {
    $redir = lookup_redirect('/story/' . $slug . '/');
    if ($redir) {
        header('Location: ' . $redir['target_path'], true, (int) $redir['status_code']);
        exit;
    }
}
$seriesInfo = null;
$seriesPosts = [];
$articleCategories = [];
$articleTags = [];
$relatedPosts = [];
$articleComments = [];
$prevPost = null;
$nextPost = null;
$tocItems = [];
$renderedContent = '';
$totalReadSeconds = 0;
$likeCount = 0;
$viewerLiked = false;
$viewerBookmarked = false;
$signedInReader = current_author();
if ($post) {
    $readingViewerKey = reading_time_viewer_key();
    $readTimeQuery = db()->prepare(
        'SELECT COALESCE(SUM(seconds_read), 0) FROM post_read_sessions
         WHERE viewer_key = :viewer_key AND post_id = :post_id'
    );
    $readTimeQuery->execute(['viewer_key' => $readingViewerKey, 'post_id' => $post['id']]);
    $totalReadSeconds = (int) $readTimeQuery->fetchColumn();

    $viewerKey = hash('sha256', session_id());
    $recentView = db()->prepare(
        'SELECT id FROM post_views WHERE post_id = :post_id AND viewer_key = :viewer_key
         AND viewed_at >= DATE_SUB(NOW(), INTERVAL 30 MINUTE) LIMIT 1'
    );
    $recentView->execute(['post_id' => $post['id'], 'viewer_key' => $viewerKey]);
    if (!$recentView->fetchColumn()) {
        $recordView = db()->prepare('INSERT INTO post_views (post_id, viewer_key) VALUES (:post_id, :viewer_key)');
        $recordView->execute(['post_id' => $post['id'], 'viewer_key' => $viewerKey]);
    }

    $categoryQuery = db()->prepare(
        'SELECT c.name, c.slug FROM post_categories pc JOIN categories c ON c.id = pc.category_id WHERE pc.post_id = :post_id ORDER BY c.name'
    );
    $categoryQuery->execute(['post_id' => $post['id']]);
    $articleCategories = $categoryQuery->fetchAll();
    $tagQuery = db()->prepare(
        'SELECT t.name, t.slug FROM post_tags pt JOIN tags t ON t.id = pt.tag_id WHERE pt.post_id = :post_id ORDER BY t.name'
    );
    $tagQuery->execute(['post_id' => $post['id']]);
    $articleTags = $tagQuery->fetchAll();
    $relatedQuery = db()->prepare(
        "SELECT p.id, p.title, p.slug, p.excerpt, p.published_at
         FROM posts p
         WHERE p.id <> :post_id AND p.status = 'published' AND p.published_at <= NOW()
           AND (
             EXISTS (SELECT 1 FROM post_categories pc1 JOIN post_categories pc2 ON pc1.category_id = pc2.category_id
                     WHERE pc1.post_id = :current_category_post AND pc2.post_id = p.id)
             OR EXISTS (SELECT 1 FROM post_tags pt1 JOIN post_tags pt2 ON pt1.tag_id = pt2.tag_id
                        WHERE pt1.post_id = :current_tag_post AND pt2.post_id = p.id)
           )
         ORDER BY p.published_at DESC LIMIT 3"
    );
    $relatedQuery->execute(['post_id' => $post['id'], 'current_category_post' => $post['id'], 'current_tag_post' => $post['id']]);
    $relatedPosts = $relatedQuery->fetchAll();
    $commentQuery = db()->prepare(
        "SELECT id, parent_id, name, body, created_at FROM comments
         WHERE post_id = :post_id AND status = 'approved' ORDER BY COALESCE(parent_id, id), created_at"
    );
    $commentQuery->execute(['post_id' => $post['id']]);
    $articleComments = $commentQuery->fetchAll();

    $likeCountQuery = db()->prepare('SELECT COUNT(*) FROM post_likes WHERE post_id = :post_id');
    $likeCountQuery->execute(['post_id' => $post['id']]);
    $likeCount = (int) $likeCountQuery->fetchColumn();

    $likedCheck = db()->prepare('SELECT 1 FROM post_likes WHERE post_id = :post_id AND viewer_key = :viewer_key LIMIT 1');
    $likedCheck->execute(['post_id' => $post['id'], 'viewer_key' => $readingViewerKey]);
    $viewerLiked = (bool) $likedCheck->fetchColumn();

    if ($signedInReader !== null) {
        $bookmarkCheck = db()->prepare('SELECT 1 FROM bookmarks WHERE user_id = :user_id AND post_id = :post_id LIMIT 1');
        $bookmarkCheck->execute(['user_id' => $signedInReader['id'], 'post_id' => $post['id']]);
        $viewerBookmarked = (bool) $bookmarkCheck->fetchColumn();
    }

    $prevQuery = db()->prepare(
        "SELECT title, slug, published_at FROM posts
         WHERE status = 'published' AND published_at <= NOW()
           AND (published_at < :pub_at OR (published_at = :pub_at_eq AND id < :id))
         ORDER BY published_at DESC, id DESC LIMIT 1"
    );
    $prevQuery->execute([
        'pub_at' => $post['published_at'],
        'pub_at_eq' => $post['published_at'],
        'id' => $post['id'],
    ]);
    $prevPost = $prevQuery->fetch() ?: null;

    $nextQuery = db()->prepare(
        "SELECT title, slug, published_at FROM posts
         WHERE status = 'published' AND published_at <= NOW()
           AND (published_at > :pub_at OR (published_at = :pub_at_eq AND id > :id))
         ORDER BY published_at ASC, id ASC LIMIT 1"
    );
    $nextQuery->execute([
        'pub_at' => $post['published_at'],
        'pub_at_eq' => $post['published_at'],
        'id' => $post['id'],
    ]);
    $nextPost = $nextQuery->fetch() ?: null;

    if (!empty($post['series_id'])) {
        $sQuery = db()->prepare('SELECT id, title, slug, description FROM series WHERE id = ? LIMIT 1');
        $sQuery->execute([$post['series_id']]);
        $seriesInfo = $sQuery->fetch() ?: null;
        if ($seriesInfo) {
            $spQuery = db()->prepare("SELECT id, title, slug, series_order FROM posts WHERE series_id = ? AND status = 'published' AND published_at <= NOW() ORDER BY series_order ASC, published_at ASC");
            $spQuery->execute([$seriesInfo['id']]);
            $seriesPosts = $spQuery->fetchAll();
        }
    }

    if ($post['content_format'] === 'html') {
        $safeHtml = sanitize_article_html((string) $post['content']);
        $usedIds = [];
        $renderedContent = (string) preg_replace_callback(
            '/<(h[23])>(.*?)<\/\1>/is',
            static function (array $matches) use (&$tocItems, &$usedIds): string {
                $tag = strtolower($matches[1]);
                $innerHtml = $matches[2];
                $headingText = trim(html_entity_decode(strip_tags($innerHtml), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($headingText === '') {
                    return $matches[0];
                }
                $baseId = slugify($headingText);
                $id = $baseId;
                $suffix = 2;
                while (isset($usedIds[$id])) {
                    $id = $baseId . '-' . $suffix;
                    $suffix++;
                }
                $usedIds[$id] = true;
                $tocItems[] = ['id' => $id, 'text' => $headingText, 'level' => $tag === 'h3' ? 3 : 2];
                return '<' . $tag . ' id="' . h($id) . '">' . $innerHtml . '</' . $tag . '>';
            },
            $safeHtml
        );
    } else {
        $renderedContent = nl2br(h((string) $post['content']));
    }
}

if (!$post) {
    http_response_code(404);
}

$pageTitle = $post
    ? (string) ($post['seo_title'] !== '' ? $post['seo_title'] : $post['title'])
    : 'Story not found';
$pageMetaDescription = $post
    ? (string) ($post['meta_description'] !== '' ? $post['meta_description'] : $post['excerpt'])
    : 'This journal story is no longer available.';
$socialImage = $post
    ? (!empty($post['featured_image'])
        ? absolute_url((string) $post['featured_image'])
        : absolute_url('og-image.php?slug=' . rawurlencode((string) $post['slug'])))
    : '';
$canonicalUrl = $post ? article_url((string) $post['slug']) : '';
$ogType = $post ? 'article' : 'website';
$structuredData = null;
if ($post) {
    $structuredData = [
        '@context' => 'https://schema.org',
        '@type' => 'Article',
        'headline' => (string) $post['title'],
        'description' => $pageMetaDescription,
        'datePublished' => date(DATE_ATOM, strtotime((string) $post['published_at'])),
        'dateModified' => date(DATE_ATOM, strtotime((string) $post['updated_at'])),
        'author' => [
            '@type' => 'Person',
            'name' => (string) $post['author_name'],
        ],
        'publisher' => [
            '@type' => 'Organization',
            'name' => site_setting('site_name', 'Fieldnotes'),
        ],
        'mainEntityOfPage' => [
            '@type' => 'WebPage',
            '@id' => $canonicalUrl,
        ],
    ];
    if ($socialImage !== '') {
        $structuredData['image'] = [$socialImage];
    }
}
$activePage = 'home';
require __DIR__ . '/includes/header.php';
?>
<?php if (!$post): ?>
    <section class="empty-state not-found">
        <span class="empty-icon">↗</span>
        <p class="eyebrow">404 · Page not found</p>
        <h1>This story seems to have wandered off.</h1>
        <p>The link may be old, or the story is no longer available.</p>
        <a class="button button-dark" href="index.php">Back to the journal</a>
    </section>
<?php else: ?>
    <?php $estimatedReadMinutes = reading_time_minutes((string) $post['content']); ?>
    <?php $shareUrl = article_url((string) $post['slug']); ?>
    <?php $authorBio = trim((string) ($post['author_bio'] ?? '')); ?>
    <?php $authorWebsite = trim((string) ($post['author_website'] ?? '')); ?>
    <?php
    $isMembersOnly = ($post['access_level'] ?? 'free') === 'members';
    $canReadFull = !$isMembersOnly
        || ($signedInReader !== null && (
            in_array($signedInReader['role'], ['super_admin', 'editor', 'author'], true)
            || !empty($signedInReader['is_member'])
        ));
    $articleLang = (string) ($post['lang'] ?? 'en');
    ?>
    <div class="reading-progress" aria-hidden="true"><span class="reading-progress-bar" id="reading-progress-bar"></span></div>
    <div class="minutes-left-pill" id="minutes-left-pill" data-total-minutes="<?= $estimatedReadMinutes ?>" aria-live="off" hidden><?= $estimatedReadMinutes ?> min left</div>
    <article class="article-page" id="article-body" lang="<?= h($articleLang) ?>">
        <a class="back-link" href="index.php">← Back to all stories</a>
        <header class="article-header">
            <p class="eyebrow"><span class="eyebrow-line"></span><?= h((string) $post['category_names']) ?><?php if ($articleLang !== 'en'): ?> · <span class="lang-badge"><?= h(strtoupper($articleLang)) ?></span><?php endif; ?><?php if ($isMembersOnly): ?> · <span class="status-pill status-pending">Members only</span><?php endif; ?></p>
            <h1><?= h((string) $post['title']) ?></h1>
            <p class="article-deck"><?= h((string) $post['excerpt']) ?></p>
            <div class="article-byline">
                <?= avatar_html((string) $post['author_name'], (string) ($post['author_avatar'] ?? ''), true) ?>
                <div>
                    <strong><?php if (!empty($post['author_slug'])): ?><a href="<?= h(author_profile_url((string) $post['author_slug'])) ?>"><?= h((string) $post['author_name']) ?></a><?php else: ?><?= h((string) $post['author_name']) ?><?php endif; ?></strong>
                    <span>Published <?= h(format_date((string) $post['published_at'])) ?></span>
                </div>
                <span class="reading-time"><?= $estimatedReadMinutes ?> min read</span>
            </div>
        </header>
        <?php if ($seriesInfo !== null && count($seriesPosts) > 1):
            $partNumber = 1;
            foreach ($seriesPosts as $idx => $sp) {
                if ((int) $sp['id'] === (int) $post['id']) { $partNumber = $idx + 1; break; }
            }
        ?>
            <aside class="series-banner" aria-label="Series navigation">
                <div class="series-banner-head">
                    <span class="eyebrow">Series · Part <?= $partNumber ?> of <?= count($seriesPosts) ?></span>
                    <strong><?= h((string) $seriesInfo['title']) ?></strong>
                </div>
                <ol class="series-parts">
                    <?php foreach ($seriesPosts as $idx => $sp): ?>
                        <li class="<?= (int) $sp['id'] === (int) $post['id'] ? 'is-current' : '' ?>">
                            <a href="<?= h(article_url((string) $sp['slug'])) ?>"><span><?= $idx + 1 ?>.</span> <?= h((string) $sp['title']) ?></a>
                        </li>
                    <?php endforeach; ?>
                </ol>
            </aside>
        <?php endif; ?>
        <?php if (!empty($post['featured_image'])): ?>
            <img class="article-featured-image" src="<?= h((string) $post['featured_image']) ?>" alt="Featured image for <?= h((string) $post['title']) ?>">
        <?php endif; ?>
        <div class="article-layout">
            <aside class="article-aside">
                <span class="eyebrow">In this story</span>
                <span><?= h(format_date((string) $post['published_at'])) ?></span>
                <span>Estimated: <?= $estimatedReadMinutes ?> min read</span>
                <span class="reading-time-actual" id="reading-time-tracker"
                    data-post-id="<?= (int) $post['id'] ?>"
                    data-total-seconds="<?= $totalReadSeconds ?>"
                    title="Saved for this browser and article">
                    Time spent: <strong id="reading-time-value"><?= h(format_read_duration($totalReadSeconds)) ?></strong>
                </span>
                <?php if (count($tocItems) >= 2): ?>
                    <nav class="article-toc" aria-label="Table of contents">
                        <span class="eyebrow">Sections</span>
                        <?php foreach ($tocItems as $tocItem): ?>
                            <a class="<?= $tocItem['level'] === 3 ? 'toc-sub' : '' ?>" href="<?= h($shareUrl) ?>#<?= h($tocItem['id']) ?>"><?= h($tocItem['text']) ?></a>
                        <?php endforeach; ?>
                    </nav>
                <?php endif; ?>
                <div class="article-actions-rail" aria-label="Story actions">
                    <button class="action-pill like-button<?= $viewerLiked ? ' is-active' : '' ?>" type="button" id="like-article-btn" data-post-id="<?= (int) $post['id'] ?>" aria-pressed="<?= $viewerLiked ? 'true' : 'false' ?>">
                        <span class="action-icon" aria-hidden="true"><?= $viewerLiked ? '♥' : '♡' ?></span>
                        <span class="action-label" id="like-count-label"><?= $likeCount ?></span>
                    </button>
                    <button class="action-pill bookmark-button<?= $viewerBookmarked ? ' is-active' : '' ?>" type="button" id="bookmark-article-btn" data-post-id="<?= (int) $post['id'] ?>" aria-pressed="<?= $viewerBookmarked ? 'true' : 'false' ?>">
                        <span class="action-icon" aria-hidden="true"><?= $viewerBookmarked ? '◆' : '◇' ?></span>
                        <span class="action-label"><?= $viewerBookmarked ? 'Saved' : 'Save' ?></span>
                    </button>
                </div>
                <div class="audio-player-mini" aria-label="Audio narration">
                    <span class="eyebrow">Listen</span>
                    <div class="audio-controls-row">
                        <button type="button" class="pref-btn" id="tts-toggle">▶ Play</button>
                        <button type="button" class="pref-btn" id="tts-stop" hidden>■ Stop</button>
                        <select id="tts-rate" aria-label="Playback speed" class="tts-rate-select">
                            <option value="1">1×</option>
                            <option value="1.25">1.25×</option>
                            <option value="1.5">1.5×</option>
                        </select>
                    </div>
                </div>
                <div class="reader-prefs" aria-label="Reading display settings">
                    <span class="eyebrow">Display</span>
                    <div class="reader-prefs-row">
                        <button type="button" class="pref-btn" data-reader-size="sm" aria-label="Small text">A-</button>
                        <button type="button" class="pref-btn is-active" data-reader-size="md" aria-label="Default text">A</button>
                        <button type="button" class="pref-btn" data-reader-size="lg" aria-label="Large text">A+</button>
                        <button type="button" class="pref-btn" data-reader-font="toggle" aria-label="Toggle serif or sans font">Serif</button>
                    </div>
                </div>
                <div class="share-toolbar" aria-label="Share this story">
                    <span class="eyebrow">Share</span>
                    <button class="share-button" type="button" id="copy-article-link" data-url="<?= h($shareUrl) ?>">Copy link</button>
                    <a class="share-button" href="mailto:?subject=<?= rawurlencode((string) $post['title']) ?>&amp;body=<?= rawurlencode($shareUrl) ?>">Email</a>
                    <button class="share-button" type="button" onclick="window.print()" aria-label="Print or save as PDF">Print / PDF</button>
                </div>
            </aside>
            <div class="article-content<?= $canReadFull ? '' : ' is-paywalled' ?>" id="article-content-text">
                <?php if ($canReadFull): ?>
                    <?= $renderedContent ?>
                <?php else: ?>
                    <div class="paywall-preview"><?= substr($renderedContent, 0, 520) ?>…</div>
                    <div class="paywall-card">
                        <p class="eyebrow">Members-only story</p>
                        <h3>Continue reading with a member account</h3>
                        <p>Sign in or become a contributor to read the full essay and save stories to your library.</p>
                        <div class="form-actions-inline" style="justify-content:center;">
                            <a class="button button-dark" href="login.php">Sign in ↗</a>
                            <a class="button button-outline" href="register.php">Create account</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php if ($articleCategories !== [] || $articleTags !== []): ?>
            <div class="article-taxonomy">
                <?php foreach ($articleCategories as $item): ?><a href="<?= h(rtrim(APP_BASE_URL, '/') . '/index.php?category=' . urlencode((string) $item['slug']) . '#latest') ?>"><?= h((string) $item['name']) ?></a><?php endforeach; ?>
                <?php foreach ($articleTags as $item): ?><a href="<?= h(rtrim(APP_BASE_URL, '/') . '/index.php?tag=' . urlencode((string) $item['slug']) . '#latest') ?>">#<?= h((string) $item['name']) ?></a><?php endforeach; ?>
            </div>
        <?php endif; ?>
        <section class="author-bio-card" aria-label="About the author">
            <span class="author-avatar author-avatar-large"><?= h(strtoupper(substr((string) $post['author_name'], 0, 1))) ?></span>
            <div>
                <p class="eyebrow">Written by</p>
                <h3><?= h((string) $post['author_name']) ?></h3>
                <p><?= $authorBio !== '' ? h($authorBio) : 'Contributor at ' . h(site_setting('site_name', 'Fieldnotes')) . '.' ?></p>
                <?php if ($authorWebsite !== '' && preg_match('/^https?:\/\//i', $authorWebsite)): ?>
                    <a class="text-link" href="<?= h($authorWebsite) ?>" target="_blank" rel="noopener noreferrer">Visit website <span aria-hidden="true">↗</span></a>
                <?php endif; ?>
            </div>
        </section>
        <?php if ($prevPost !== null || $nextPost !== null): ?>
            <nav class="article-prev-next" aria-label="More stories">
                <?php if ($prevPost !== null): ?>
                    <a class="prev-next-card prev-card" href="<?= h(article_url((string) $prevPost['slug'])) ?>">
                        <span>← Previous story</span>
                        <strong><?= h((string) $prevPost['title']) ?></strong>
                    </a>
                <?php else: ?><div></div><?php endif; ?>
                <?php if ($nextPost !== null): ?>
                    <a class="prev-next-card next-card" href="<?= h(article_url((string) $nextPost['slug'])) ?>">
                        <span>Next story →</span>
                        <strong><?= h((string) $nextPost['title']) ?></strong>
                    </a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
        <?php if ($relatedPosts !== []): ?>
            <section class="related-stories"><h2>Related stories</h2><div class="related-story-grid">
                <?php foreach ($relatedPosts as $related): ?><a class="related-story" href="<?= h(article_url((string) $related['slug'])) ?>"><span><?= h(format_date((string) $related['published_at'])) ?></span><strong><?= h((string) $related['title']) ?></strong><small><?= h((string) $related['excerpt']) ?></small></a><?php endforeach; ?>
            </div></section>
        <?php endif; ?>
        <div class="article-end"><span>✳</span><p>Thanks for spending a little time with us.</p><a class="text-link" href="index.php">Discover more stories <span aria-hidden="true">↗</span></a></div>
        <section class="comments-section" id="comments">
            <h2>Join the conversation</h2>
            <p class="field-help">Comments are reviewed before appearing publicly. Your email address will not be displayed.</p>
            <div class="comment-list">
                <?php foreach ($articleComments as $comment): ?>
                    <article class="public-comment<?= $comment['parent_id'] ? ' public-comment-reply' : '' ?>">
                        <div class="comment-meta"><strong><?= h((string) $comment['name']) ?></strong><time><?= h(format_date((string) $comment['created_at'])) ?></time></div>
                        <p><?= nl2br(h((string) $comment['body'])) ?></p>
                        <button class="icon-action reply-comment" type="button" data-parent-id="<?= (int) $comment['id'] ?>" data-parent-name="<?= h((string) $comment['name']) ?>">Reply</button>
                    </article>
                <?php endforeach; ?>
                <?php if ($articleComments === []): ?><p class="field-help">No approved comments yet. Start the conversation.</p><?php endif; ?>
            </div>
            <form class="comment-form" action="comment-submit.php" method="post" id="comment-form">
                <?= csrf_field() ?>
                <input type="hidden" name="post_id" value="<?= (int) $post['id'] ?>">
                <input type="hidden" name="parent_id" id="comment-parent-id" value="">
                <p id="reply-context" class="field-help" aria-live="polite"></p>
                <div class="honeypot" aria-hidden="true"><label>Leave this field empty<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
                <label>Name<input name="name" maxlength="100" required></label>
                <label>Email<input name="email" type="email" maxlength="190" required></label>
                <label>Comment<textarea name="body" rows="5" maxlength="3000" required></textarea></label>
                <button class="button button-dark" type="submit">Submit for review <span aria-hidden="true">↗</span></button>
            </form>
        </section>
    </article>
    <script>
    const progressBar = document.getElementById('reading-progress-bar');
    const minutesPill = document.getElementById('minutes-left-pill');
    const articleBody = document.getElementById('article-body');
    if (progressBar && articleBody) {
        const totalEstMinutes = Number(minutesPill?.dataset.totalMinutes || 1);
        let ticking = false;
        const updateProgress = () => {
            const rect = articleBody.getBoundingClientRect();
            const total = Math.max(1, articleBody.offsetHeight - window.innerHeight * 0.65);
            const progress = Math.min(1, Math.max(0, -rect.top / total));
            progressBar.style.transform = `scaleX(${progress.toFixed(4)})`;
            if (minutesPill) {
                minutesPill.hidden = window.scrollY < 160;
                const minsLeft = Math.ceil(totalEstMinutes * (1 - progress));
                minutesPill.textContent = progress >= 0.96 ? 'Finished ✓' : `${Math.max(1, minsLeft)} min left`;
            }
            ticking = false;
        };
        window.addEventListener('scroll', () => {
            if (!ticking) {
                ticking = true;
                requestAnimationFrame(updateProgress);
            }
        }, { passive: true });
        updateProgress();
    }

    const articleEl = document.getElementById('article-body');
    const sizeBtns = document.querySelectorAll('[data-reader-size]');
    const fontBtn = document.querySelector('[data-reader-font="toggle"]');
    if (articleEl && (sizeBtns.length || fontBtn)) {
        const applyPrefs = (prefs) => {
            articleEl.dataset.readSize = prefs.size || 'md';
            articleEl.dataset.readFont = prefs.font || 'serif';
            sizeBtns.forEach((btn) => btn.classList.toggle('is-active', btn.dataset.readerSize === articleEl.dataset.readSize));
            if (fontBtn) fontBtn.textContent = articleEl.dataset.readFont === 'sans' ? 'Sans' : 'Serif';
        };
        let savedPrefs = { size: 'md', font: 'serif' };
        try {
            const raw = localStorage.getItem('fieldnotes-reader-prefs');
            if (raw) savedPrefs = { ...savedPrefs, ...JSON.parse(raw) };
        } catch (e) {}
        applyPrefs(savedPrefs);
        const persist = () => {
            try { localStorage.setItem('fieldnotes-reader-prefs', JSON.stringify(savedPrefs)); } catch (e) {}
        };
        sizeBtns.forEach((btn) => {
            btn.addEventListener('click', () => {
                savedPrefs.size = btn.dataset.readerSize || 'md';
                applyPrefs(savedPrefs);
                persist();
            });
        });
        if (fontBtn) {
            fontBtn.addEventListener('click', () => {
                savedPrefs.font = savedPrefs.font === 'sans' ? 'serif' : 'sans';
                applyPrefs(savedPrefs);
                persist();
            });
        }
    }

    // Reading Progress Resume (remembers exact scroll position)
    const resumeKey = 'fieldnotes-scroll:' + <?= json_encode((string) $post['id']) ?>;
    try {
        const savedScroll = Number(localStorage.getItem(resumeKey) || 0);
        if (savedScroll > 420 && window.scrollY < 100) {
            const toast = document.createElement('button');
            toast.type = 'button';
            toast.className = 'resume-reading-pill';
            toast.textContent = 'Continue where you left off ↓';
            toast.addEventListener('click', () => {
                window.scrollTo({ top: savedScroll, behavior: 'smooth' });
                toast.remove();
            });
            document.body.appendChild(toast);
            window.setTimeout(() => toast.remove(), 9000);
        }
        let scrollSaveTimer = null;
        window.addEventListener('scroll', () => {
            window.clearTimeout(scrollSaveTimer);
            scrollSaveTimer = window.setTimeout(() => {
                const maxScroll = document.documentElement.scrollHeight - window.innerHeight;
                if (window.scrollY > 300 && window.scrollY < maxScroll - 220) {
                    localStorage.setItem(resumeKey, String(Math.round(window.scrollY)));
                } else if (window.scrollY >= maxScroll - 220) {
                    localStorage.removeItem(resumeKey);
                }
            }, 300);
        }, { passive: true });
    } catch (e) {}

    // Web Speech API Audio Narration Player
    const ttsToggle = document.getElementById('tts-toggle');
    const ttsStop = document.getElementById('tts-stop');
    const ttsRate = document.getElementById('tts-rate');
    const articleContentNode = document.getElementById('article-content-text');
    if (ttsToggle && 'speechSynthesis' in window && articleContentNode) {
        let speaking = false;
        const stopSpeech = () => {
            window.speechSynthesis.cancel();
            speaking = false;
            ttsToggle.textContent = '▶ Play';
            if (ttsStop) ttsStop.hidden = true;
        };
        ttsToggle.addEventListener('click', () => {
            if (speaking) {
                if (window.speechSynthesis.paused) {
                    window.speechSynthesis.resume();
                    ttsToggle.textContent = '❚❚ Pause';
                } else {
                    window.speechSynthesis.pause();
                    ttsToggle.textContent = '▶ Resume';
                }
                return;
            }
            const text = (articleContentNode.innerText || '').trim();
            if (!text) return;
            const utter = new SpeechSynthesisUtterance(text);
            utter.rate = Number(ttsRate?.value || 1);
            utter.onend = stopSpeech;
            utter.onerror = stopSpeech;
            window.speechSynthesis.cancel();
            window.speechSynthesis.speak(utter);
            speaking = true;
            ttsToggle.textContent = '❚❚ Pause';
            if (ttsStop) ttsStop.hidden = false;
        });
        if (ttsStop) ttsStop.addEventListener('click', stopSpeech);
        window.addEventListener('beforeunload', stopSpeech);
    }

    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const csrfTokenValue = csrfMeta ? csrfMeta.content : '';

    const likeBtn = document.getElementById('like-article-btn');
    if (likeBtn) {
        likeBtn.addEventListener('click', async () => {
            likeBtn.disabled = true;
            try {
                const res = await fetch('post-like.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        post_id: Number(likeBtn.dataset.postId),
                        csrf_token: csrfTokenValue
                    })
                });
                const data = await res.json();
                if (data.ok) {
                    likeBtn.classList.toggle('is-active', Boolean(data.liked));
                    likeBtn.classList.remove('is-pop');
                    void likeBtn.offsetWidth;
                    likeBtn.classList.add('is-pop');
                    likeBtn.setAttribute('aria-pressed', String(Boolean(data.liked)));
                    const icon = likeBtn.querySelector('.action-icon');
                    const label = document.getElementById('like-count-label');
                    if (icon) icon.textContent = data.liked ? '♥' : '♡';
                    if (label) label.textContent = String(data.count);
                }
            } catch (error) {
                console.error('Could not update appreciation.', error);
            } finally {
                likeBtn.disabled = false;
            }
        });
    }

    const bookmarkBtn = document.getElementById('bookmark-article-btn');
    if (bookmarkBtn) {
        bookmarkBtn.addEventListener('click', async () => {
            bookmarkBtn.disabled = true;
            try {
                const res = await fetch('bookmark-toggle.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        post_id: Number(bookmarkBtn.dataset.postId),
                        csrf_token: csrfTokenValue
                    })
                });
                const data = await res.json();
                if (res.status === 401 && data.login_required) {
                    window.location.href = 'login.php';
                    return;
                }
                if (data.ok) {
                    bookmarkBtn.classList.toggle('is-active', Boolean(data.saved));
                    bookmarkBtn.setAttribute('aria-pressed', String(Boolean(data.saved)));
                    const icon = bookmarkBtn.querySelector('.action-icon');
                    const label = bookmarkBtn.querySelector('.action-label');
                    if (icon) icon.textContent = data.saved ? '◆' : '◇';
                    if (label) label.textContent = data.saved ? 'Saved' : 'Save';
                }
            } catch (error) {
                console.error('Could not update reading list.', error);
            } finally {
                bookmarkBtn.disabled = false;
            }
        });
    }

    const copyLinkBtn = document.getElementById('copy-article-link');
    if (copyLinkBtn) {
        copyLinkBtn.addEventListener('click', async () => {
            const url = copyLinkBtn.dataset.url || window.location.href;
            try {
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    await navigator.clipboard.writeText(url);
                } else {
                    const helper = document.createElement('input');
                    helper.value = url;
                    document.body.appendChild(helper);
                    helper.select();
                    document.execCommand('copy');
                    helper.remove();
                }
                const original = copyLinkBtn.textContent;
                copyLinkBtn.textContent = 'Copied ✓';
                copyLinkBtn.classList.add('is-copied');
                window.setTimeout(() => {
                    copyLinkBtn.textContent = original;
                    copyLinkBtn.classList.remove('is-copied');
                }, 2000);
            } catch (error) {
                copyLinkBtn.textContent = 'Failed';
            }
        });
    }

    document.querySelectorAll('.reply-comment').forEach((button) => {
        button.addEventListener('click', () => {
            document.getElementById('comment-parent-id').value = button.dataset.parentId;
            document.getElementById('reply-context').textContent = 'Replying to ' + button.dataset.parentName + '.';
            document.querySelector('#comment-form textarea[name="body"]').focus();
        });
    });

    const readingTracker = document.getElementById('reading-time-tracker');
    if (readingTracker) {
        const readingValue = document.getElementById('reading-time-value');
        const postId = readingTracker.dataset.postId;
        const snapshotPrefix = 'fieldnotes-reading-time:' + postId + ':';
        const sessionStorageKey = snapshotPrefix + 'session';
        const sessionPattern = /^[a-f0-9]{32}$/;
        const createReadingSession = () => {
            const bytes = crypto.getRandomValues(new Uint8Array(16));
            return Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
        };
        let readingSession = '';
        try {
            readingSession = sessionStorage.getItem(sessionStorageKey) || '';
            if (!sessionPattern.test(readingSession)) {
                readingSession = createReadingSession();
                sessionStorage.setItem(sessionStorageKey, readingSession);
            }
        } catch (error) {
            console.error('Could not initialize the reading-time session.', error);
            try {
                readingSession = createReadingSession();
            } catch (sessionError) {
                console.error('Could not generate a reading-time session.', sessionError);
                readingValue.textContent = 'Unavailable';
            }
        }

        if (readingSession) {
            const snapshotKey = snapshotPrefix + readingSession;
            let sessionSeconds = 0;
            let savedSessionSeconds = 0;
            let totalSeconds = Number(readingTracker.dataset.totalSeconds) || 0;
            let ready = false;
            let saving = false;
            let saveAgain = false;
            let trackingActive = !document.hidden;
            let lastTick = Date.now();

            const saveSession = async (sessionId, seconds, keepalive) => {
                const response = await fetch('reading-time.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        post_id: Number(postId),
                        reading_session: sessionId,
                        seconds: seconds
                    }),
                    keepalive: keepalive
                });
                const result = await response.json();
                if (!response.ok || !result.ok) {
                    throw new Error(result.error || 'Could not save reading time.');
                }
                return result;
            };

            const saveSnapshot = (key, snapshot) => {
                try {
                    localStorage.setItem(key, JSON.stringify(snapshot));
                } catch (error) {
                    console.error('Could not save the local reading-time backup.', error);
                }
            };

            const removeSnapshot = (key) => {
                try {
                    localStorage.removeItem(key);
                } catch (error) {
                    console.error('Could not clear the local reading-time backup.', error);
                }
            };

            const renderReadingTime = () => {
                const unpersistedSeconds = Math.max(0, sessionSeconds - savedSessionSeconds);
                readingValue.textContent = formatReadDuration(totalSeconds + unpersistedSeconds);
            };

            const updateSavedTotal = (result) => {
                totalSeconds = Math.max(totalSeconds, Number(result.total_seconds) || 0);
            };

            const syncPendingSnapshots = async () => {
                try {
                    const pending = [];
                    for (let index = 0; index < localStorage.length; index += 1) {
                        const key = localStorage.key(index);
                        if (!key || !key.startsWith(snapshotPrefix) || key === snapshotKey) {
                            continue;
                        }
                        const sessionId = key.slice(snapshotPrefix.length);
                        if (!sessionPattern.test(sessionId)) {
                            continue;
                        }
                        const snapshot = JSON.parse(localStorage.getItem(key) || '{}');
                        if (Number.isInteger(snapshot.seconds) && Number.isInteger(snapshot.savedSeconds)
                            && snapshot.seconds > snapshot.savedSeconds) {
                            pending.push({ key, sessionId, seconds: snapshot.seconds, savedSeconds: snapshot.savedSeconds });
                        }
                    }
                    for (const snapshot of pending) {
                        const result = await saveSession(snapshot.sessionId, snapshot.seconds, false);
                        removeSnapshot(snapshot.key);
                        updateSavedTotal(result);
                        renderReadingTime();
                    }
                } catch (error) {
                    console.error('Could not restore unsaved reading time.', error);
                }
            };

            const saveCurrentReadingTime = (keepalive) => {
                if (!ready || sessionSeconds <= savedSessionSeconds) {
                    return;
                }
                if (saving) {
                    saveAgain = true;
                    return;
                }
                saving = true;
                const snapshotSeconds = sessionSeconds;
                saveSession(readingSession, snapshotSeconds, keepalive)
                    .then((result) => {
                        savedSessionSeconds = Math.max(savedSessionSeconds, snapshotSeconds);
                        updateSavedTotal(result);
                        if (sessionSeconds > savedSessionSeconds) {
                            saveSnapshot(snapshotKey, { seconds: sessionSeconds, savedSeconds: savedSessionSeconds });
                        } else {
                            removeSnapshot(snapshotKey);
                        }
                        renderReadingTime();
                    })
                    .catch((error) => console.error('Could not save reading time.', error))
                    .finally(() => {
                        saving = false;
                        if (saveAgain || sessionSeconds - savedSessionSeconds >= 10) {
                            saveAgain = false;
                            saveCurrentReadingTime(false);
                        }
                    });
            };

            const advanceReadingClock = () => {
                const now = Date.now();
                if (ready && trackingActive && !document.hidden) {
                    const elapsed = Math.floor((now - lastTick) / 1000);
                    if (elapsed > 0) {
                        sessionSeconds += elapsed;
                        saveSnapshot(snapshotKey, { seconds: sessionSeconds, savedSeconds: savedSessionSeconds });
                        renderReadingTime();
                    }
                }
                lastTick = now;
            };

            const readSessionUrl = 'reading-time.php?post_id=' + encodeURIComponent(postId)
                + '&reading_session=' + encodeURIComponent(readingSession);
            fetch(readSessionUrl)
                .then(async (response) => {
                    const result = await response.json();
                    if (!response.ok || !result.ok) {
                        throw new Error(result.error || 'Could not load saved reading time.');
                    }
                    return result;
                })
                .then((result) => {
                    let localSnapshot = { seconds: 0, savedSeconds: 0 };
                    try {
                        const parsedSnapshot = JSON.parse(localStorage.getItem(snapshotKey) || '{}');
                        if (Number.isInteger(parsedSnapshot.seconds) && Number.isInteger(parsedSnapshot.savedSeconds)) {
                            localSnapshot = parsedSnapshot;
                        }
                    } catch (error) {
                        console.error('Could not restore the local reading-time backup.', error);
                    }
                    sessionSeconds = Math.max(Number(result.session_seconds) || 0, localSnapshot.seconds);
                    savedSessionSeconds = Number(result.session_seconds) || 0;
                    totalSeconds = Number(result.total_seconds) || 0;
                    ready = true;
                    lastTick = Date.now();
                    if (sessionSeconds > savedSessionSeconds) {
                        saveSnapshot(snapshotKey, { seconds: sessionSeconds, savedSeconds: savedSessionSeconds });
                    } else {
                        removeSnapshot(snapshotKey);
                    }
                    renderReadingTime();
                    if (sessionSeconds > savedSessionSeconds) {
                        saveCurrentReadingTime(false);
                    }
                    syncPendingSnapshots();
                })
                .catch((error) => {
                    console.error('Could not load saved reading time.', error);
                    readingValue.textContent = 'Unavailable';
                });

            setInterval(() => {
                advanceReadingClock();
                if (sessionSeconds - savedSessionSeconds >= 10) {
                    saveCurrentReadingTime(false);
                }
            }, 1000);
            document.addEventListener('visibilitychange', () => {
                advanceReadingClock();
                if (document.hidden) {
                    trackingActive = false;
                    saveCurrentReadingTime(true);
                } else {
                    trackingActive = true;
                    lastTick = Date.now();
                }
            });
            window.addEventListener('pagehide', () => {
                advanceReadingClock();
                trackingActive = false;
                saveCurrentReadingTime(true);
            });
            window.addEventListener('pageshow', () => {
                if (!document.hidden) {
                    trackingActive = true;
                    lastTick = Date.now();
                }
            });
        }
    }

    function formatReadDuration(seconds) {
        const safeSeconds = Math.max(0, Math.floor(seconds));
        const hours = Math.floor(safeSeconds / 3600);
        const minutes = Math.floor((safeSeconds % 3600) / 60);
        const remainingSeconds = safeSeconds % 60;
        if (hours > 0) {
            return hours + ' hr' + (minutes > 0 ? ' ' + minutes + ' min' : '');
        }
        if (minutes > 0) {
            return minutes + ' min' + (remainingSeconds > 0 ? ' ' + remainingSeconds + ' sec' : '');
        }
        return remainingSeconds + ' sec';
    }
    </script>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
