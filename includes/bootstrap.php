<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/cms_helpers.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    session_set_cookie_params([
        'httponly' => true,
        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
    ]);
    session_start();
}

set_exception_handler(static function (Throwable $exception): void {
    error_log((string) $exception);
    http_response_code(500);
    $message = $exception instanceof RuntimeException
        ? $exception->getMessage()
        : 'Something went wrong while loading this page. Check the PHP error log for details.';
    echo '<!doctype html><html lang="en"><meta charset="utf-8"><title>Fieldnotes · Setup needed</title>'
        . '<body style="font:16px/1.6 Arial,sans-serif;max-width:680px;margin:12vh auto;padding:24px;color:#202b25">'
        . '<h1 style="font-family:Georgia,serif">Fieldnotes needs a little setup.</h1><p>'
        . htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
        . '</p><p>Once MySQL is running and the database is imported, refresh this page.</p></body></html>';
});

function h(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $location): never
{
    header('Location: ' . $location);
    exit;
}

function current_author(): ?array
{
    static $loaded = false;
    static $author = null;
    if ($loaded) {
        return $author;
    }
    $loaded = true;

    if (!isset($_SESSION['author_id'], $_SESSION['author_name'])) {
        return null;
    }

    $statement = db()->prepare('SELECT id, name, email, role, is_active, bio, website FROM authors WHERE id = :id LIMIT 1');
    $statement->execute(['id' => (int) $_SESSION['author_id']]);
    $author = $statement->fetch() ?: null;
    if ($author === null || !(bool) $author['is_active']) {
        unset($_SESSION['author_id'], $_SESSION['author_name'], $_SESSION['author_role']);
        if ($author !== null) {
            flash('error', 'Your account is inactive. Contact an administrator for help.');
        }
        $author = null;
        return null;
    }

    $author['id'] = (int) $author['id'];
    $_SESSION['author_name'] = (string) $author['name'];
    $_SESSION['author_role'] = (string) $author['role'];
    return $author;
}

function require_auth(): array
{
    $author = current_author();
    if ($author === null) {
        flash('error', 'Please sign in to access the author studio.');
        redirect('login.php');
    }

    return $author;
}

function forbidden(): never
{
    http_response_code(403);
    require __DIR__ . '/../403.php';
    exit;
}

function author_is_admin(int $authorId): bool
{
    $statement = db()->prepare("SELECT id FROM authors WHERE id = :id AND role = 'super_admin' AND is_active = 1 LIMIT 1");
    $statement->execute(['id' => $authorId]);
    return (bool) $statement->fetchColumn();
}

function author_can_manage_posts(int $authorId): bool
{
    $statement = db()->prepare("SELECT id FROM authors WHERE id = :id AND role IN ('super_admin', 'editor') AND is_active = 1 LIMIT 1");
    $statement->execute(['id' => $authorId]);
    return (bool) $statement->fetchColumn();
}

function require_admin(): array
{
    $author = current_author();
    if ($author === null) {
        flash('error', 'Please sign in as an administrator to access this page.');
        redirect('admin-login.php');
    }

    if (!author_is_admin($author['id'])) {
        forbidden();
    }

    $author['role'] = 'super_admin';
    return $author;
}

function require_editor(): array
{
    $author = require_auth();
    if (!author_can_manage_posts($author['id'])) {
        forbidden();
    }

    return $author;
}

function require_author(): array
{
    $author = require_auth();
    if (!in_array($author['role'], ['author', 'editor', 'super_admin'], true)) {
        forbidden();
    }

    return $author;
}

function csrf_token(): string
{
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $submitted = $_POST['csrf_token'] ?? '';
    if (!is_string($submitted) || !hash_equals(csrf_token(), $submitted)) {
        http_response_code(400);
        exit('Your session token has expired. Go back, refresh the page, and try again.');
    }
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function take_flash(): ?array
{
    $message = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);

    return is_array($message) ? $message : null;
}

function slugify(string $text): string
{
    if (function_exists('iconv')) {
        $transliterated = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
        if ($transliterated !== false) {
            $text = $transliterated;
        }
    }

    $slug = strtolower(trim((string) preg_replace('/[^a-zA-Z0-9]+/', '-', $text), '-'));
    return $slug !== '' ? $slug : 'story';
}

function article_url(string $slug): string
{
    return rtrim(APP_BASE_URL, '/') . '/story/' . rawurlencode($slug) . '/';
}

function excerpt(string $text, int $length = 160): string
{
    $text = trim((string) preg_replace('/\s+/', ' ', $text));
    if (strlen($text) <= $length) {
        return $text;
    }

    return rtrim(substr($text, 0, $length)) . '…';
}

function sanitize_rich_html(string $html): string
{
    $document = new DOMDocument('1.0', 'UTF-8');
    $previousErrorMode = libxml_use_internal_errors(true);
    $loaded = $document->loadHTML(
        '<?xml encoding="UTF-8"><div id="rich-root">' . $html . '</div>',
        LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
    );
    libxml_clear_errors();
    libxml_use_internal_errors($previousErrorMode);
    if (!$loaded) {
        return '';
    }

    $root = $document->getElementById('rich-root');
    if (!$root) {
        return '';
    }
    $allowedTags = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 'ul', 'ol', 'li', 'blockquote', 'h2', 'h3', 'a', 'code', 'pre', 'hr'];
    $removeTags = ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'form'];
    $sanitizeChildren = static function (DOMNode $parent) use (&$sanitizeChildren, $allowedTags, $removeTags): void {
        $children = [];
        foreach ($parent->childNodes as $child) {
            $children[] = $child;
        }
        foreach ($children as $child) {
            if (!$child instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($child->tagName);
            if (in_array($tag, $removeTags, true)) {
                $parent->removeChild($child);
                continue;
            }
            if (!in_array($tag, $allowedTags, true)) {
                $sanitizeChildren($child);
                while ($child->firstChild) {
                    $parent->insertBefore($child->firstChild, $child);
                }
                $parent->removeChild($child);
                continue;
            }

            $href = $tag === 'a' ? trim($child->getAttribute('href')) : '';
            while ($child->attributes->length > 0) {
                $child->removeAttributeNode($child->attributes->item(0));
            }
            if ($tag === 'a' && $href !== '' && preg_match('/^(https?:\/\/|\/|#)/i', $href)) {
                $child->setAttribute('href', $href);
                $child->setAttribute('rel', 'noopener noreferrer');
            }
            $sanitizeChildren($child);
        }
    };
    $sanitizeChildren($root);

    $result = '';
    foreach ($root->childNodes as $child) {
        $result .= $document->saveHTML($child);
    }
    return $result;
}

function plain_content_html(string $content): string
{
    $paragraphs = preg_split('/\R{2,}/', trim($content)) ?: [];
    $html = '';
    foreach ($paragraphs as $paragraph) {
        $html .= '<p>' . nl2br(h(trim($paragraph))) . '</p>';
    }
    return $html;
}

function positive_id_list(mixed $values): array
{
    if (!is_array($values)) {
        return [];
    }

    $ids = [];
    foreach ($values as $value) {
        $id = filter_var($value, FILTER_VALIDATE_INT);
        if ($id !== false && $id > 0) {
            $ids[$id] = $id;
        }
    }
    return array_values($ids);
}

function save_post_taxonomy(PDO $connection, int $postId, array $categoryIds, array $tagIds): void
{
    $deleteCategories = $connection->prepare('DELETE FROM post_categories WHERE post_id = :post_id');
    $deleteCategories->execute(['post_id' => $postId]);
    $insertCategory = $connection->prepare('INSERT INTO post_categories (post_id, category_id) VALUES (:post_id, :category_id)');
    foreach ($categoryIds as $categoryId) {
        $insertCategory->execute(['post_id' => $postId, 'category_id' => $categoryId]);
    }

    $deleteTags = $connection->prepare('DELETE FROM post_tags WHERE post_id = :post_id');
    $deleteTags->execute(['post_id' => $postId]);
    $insertTag = $connection->prepare('INSERT INTO post_tags (post_id, tag_id) VALUES (:post_id, :tag_id)');
    foreach ($tagIds as $tagId) {
        $insertTag->execute(['post_id' => $postId, 'tag_id' => $tagId]);
    }
}

function record_post_revision(PDO $connection, array $post, int $editorId): int
{
    $revision = $connection->prepare(
        'INSERT INTO post_revisions (post_id, editor_id, title, slug, excerpt, content, content_format, category,
            status, is_featured, featured_image, seo_title, meta_description, scheduled_at, published_at)
         VALUES (:post_id, :editor_id, :title, :slug, :excerpt, :content, :content_format, :category,
            :status, :is_featured, :featured_image, :seo_title, :meta_description, :scheduled_at, :published_at)'
    );
    $revision->execute([
        'post_id' => $post['id'], 'editor_id' => $editorId, 'title' => $post['title'], 'slug' => $post['slug'],
        'excerpt' => $post['excerpt'], 'content' => $post['content'], 'content_format' => $post['content_format'],
        'category' => $post['category'], 'status' => $post['status'], 'is_featured' => $post['is_featured'],
        'featured_image' => $post['featured_image'],
        'seo_title' => $post['seo_title'], 'meta_description' => $post['meta_description'],
        'scheduled_at' => $post['scheduled_at'], 'published_at' => $post['published_at'],
    ]);
    $revisionId = (int) $connection->lastInsertId();

    $categories = $connection->prepare(
        'INSERT INTO post_revision_categories (revision_id, category_id)
         SELECT :revision_id, category_id FROM post_categories WHERE post_id = :post_id'
    );
    $categories->execute(['revision_id' => $revisionId, 'post_id' => $post['id']]);
    $tags = $connection->prepare(
        'INSERT INTO post_revision_tags (revision_id, tag_id)
         SELECT :revision_id, tag_id FROM post_tags WHERE post_id = :post_id'
    );
    $tags->execute(['revision_id' => $revisionId, 'post_id' => $post['id']]);
    return $revisionId;
}

function notify_user(PDO $connection, int $userId, string $type, string $message, string $link): void
{
    $notice = $connection->prepare(
        'INSERT INTO notifications (user_id, type, message, link) VALUES (:user_id, :type, :message, :link)'
    );
    $notice->execute(['user_id' => $userId, 'type' => $type, 'message' => $message, 'link' => $link]);
}

function notify_editors(PDO $connection, string $type, string $message, string $link): void
{
    $editors = $connection->query(
        "SELECT id FROM authors WHERE is_active = 1 AND role IN ('super_admin', 'editor')"
    )->fetchAll(PDO::FETCH_COLUMN);
    foreach ($editors as $editorId) {
        notify_user($connection, (int) $editorId, $type, $message, $link);
    }
}

function site_setting(string $key, string $default = ''): string
{
    static $settings = null;
    if ($settings === null) {
        $settings = [];
        foreach (db()->query('SELECT setting_key, setting_value FROM site_settings')->fetchAll() as $row) {
            $settings[(string) $row['setting_key']] = (string) $row['setting_value'];
        }
    }
    return $settings[$key] ?? $default;
}

function log_activity(PDO $connection, ?int $actorId, string $action, string $entityType, ?int $entityId, array $details = []): void
{
    $encodedDetails = json_encode($details, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $log = $connection->prepare(
        'INSERT INTO activity_logs (actor_id, action, entity_type, entity_id, details)
         VALUES (:actor_id, :action, :entity_type, :entity_id, :details)'
    );
    $log->execute([
        'actor_id' => $actorId,
        'action' => $action,
        'entity_type' => $entityType,
        'entity_id' => $entityId,
        'details' => $encodedDetails,
    ]);
}

function csv_safe_cell(mixed $value): string
{
    $cell = (string) ($value ?? '');
    return preg_match('/^[\x00-\x20]*[=+\-@]/', $cell) ? "'" . $cell : $cell;
}

function format_date(?string $date): string
{
    if ($date === null || $date === '') {
        return '';
    }

    return date('M j, Y', strtotime($date));
}

function format_read_duration(int $seconds): string
{
    $seconds = max(0, $seconds);
    $hours = intdiv($seconds, 3600);
    $minutes = intdiv($seconds % 3600, 60);
    $remainingSeconds = $seconds % 60;

    if ($hours > 0) {
        return $hours . ' hr' . ($minutes > 0 ? ' ' . $minutes . ' min' : '');
    }

    if ($minutes > 0) {
        return $minutes . ' min' . ($remainingSeconds > 0 ? ' ' . $remainingSeconds . ' sec' : '');
    }

    return $remainingSeconds . ' sec';
}

function reading_time_minutes(string $content, int $wordsPerMinute = 220): int
{
    $plain = trim(strip_tags(html_entity_decode($content, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    $words = $plain === '' ? 0 : str_word_count($plain);
    return max(1, (int) ceil($words / max(1, $wordsPerMinute)));
}

function format_activity_details(string $detailsJson): string
{
    $decoded = json_decode($detailsJson, true);
    if (!is_array($decoded) || $decoded === []) {
        $trimmed = trim($detailsJson);
        return $trimmed === '{}' || $trimmed === '[]' ? '—' : $trimmed;
    }

    $parts = [];
    foreach ($decoded as $key => $value) {
        $label = ucfirst(str_replace('_', ' ', (string) $key));
        if (is_bool($value)) {
            $parts[] = $label . ': ' . ($value ? 'Yes' : 'No');
        } elseif (is_scalar($value) || $value === null) {
            $stringVal = trim((string) ($value ?? ''));
            if ($stringVal !== '') {
                $parts[] = $label . ': ' . $stringVal;
            }
        }
    }

    return $parts !== [] ? implode(' · ', $parts) : '—';
}

function unread_notification_count(int $userId): int
{
    $statement = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = :user_id AND is_read = 0');
    $statement->execute(['user_id' => $userId]);
    return (int) $statement->fetchColumn();
}

function absolute_url(string $path = ''): string
{
    $base = rtrim(APP_BASE_URL, '/');
    if ($path === '') {
        return $base . '/';
    }
    return $base . '/' . ltrim($path, '/');
}

function reading_time_viewer_key(): string
{
    $cookieName = 'fieldnotes_reader_id';
    $readerToken = $_COOKIE[$cookieName] ?? '';
    if (!is_string($readerToken) || !preg_match('/\A[a-f0-9]{64}\z/i', $readerToken)) {
        $readerToken = bin2hex(random_bytes(32));
        $basePath = parse_url(APP_BASE_URL, PHP_URL_PATH);
        $cookiePath = is_string($basePath) && $basePath !== ''
            ? rtrim($basePath, '/') . '/'
            : '/';
        setcookie($cookieName, $readerToken, [
            'expires' => time() + (5 * 365 * 24 * 60 * 60),
            'path' => $cookiePath,
            'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    return hash('sha256', 'browser:' . $readerToken);
}
