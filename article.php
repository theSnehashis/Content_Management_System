<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$slug = trim((string) ($_GET['slug'] ?? ''));
$statement = db()->prepare(
    "SELECT p.*, a.name AS author_name,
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
$articleCategories = [];
$articleTags = [];
$relatedPosts = [];
$articleComments = [];
$totalReadSeconds = 0;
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
$socialImage = $post && !empty($post['featured_image'])
    ? rtrim(APP_BASE_URL, '/') . '/' . ltrim((string) $post['featured_image'], '/')
    : '';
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
    <?php $wordCount = str_word_count(strip_tags((string) $post['content'])); ?>
    <?php $estimatedReadMinutes = max(1, (int) ceil($wordCount / 220)); ?>
    <article class="article-page">
        <a class="back-link" href="index.php">← Back to all stories</a>
        <header class="article-header">
            <p class="eyebrow"><span class="eyebrow-line"></span><?= h((string) $post['category_names']) ?></p>
            <h1><?= h((string) $post['title']) ?></h1>
            <p class="article-deck"><?= h((string) $post['excerpt']) ?></p>
            <div class="article-byline">
                <span class="author-avatar author-avatar-large"><?= h(strtoupper(substr((string) $post['author_name'], 0, 1))) ?></span>
                <div><strong><?= h((string) $post['author_name']) ?></strong><span>Published <?= h(format_date((string) $post['published_at'])) ?></span></div>
                <span class="reading-time"><?= $estimatedReadMinutes ?> min read</span>
            </div>
        </header>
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
            </aside>
            <div class="article-content"><?= $post['content_format'] === 'html' ? sanitize_rich_html((string) $post['content']) : nl2br(h((string) $post['content'])) ?></div>
        </div>
        <?php if ($articleCategories !== [] || $articleTags !== []): ?>
            <div class="article-taxonomy">
                <?php foreach ($articleCategories as $item): ?><a href="<?= h(rtrim(APP_BASE_URL, '/') . '/index.php?category=' . urlencode((string) $item['slug']) . '#latest') ?>"><?= h((string) $item['name']) ?></a><?php endforeach; ?>
                <?php foreach ($articleTags as $item): ?><a href="<?= h(rtrim(APP_BASE_URL, '/') . '/index.php?tag=' . urlencode((string) $item['slug']) . '#latest') ?>">#<?= h((string) $item['name']) ?></a><?php endforeach; ?>
            </div>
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
