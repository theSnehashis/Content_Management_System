<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');

$key = verify_api_key();
if ($key === null) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Valid API key required (Authorization: Bearer <key>).']);
    exit;
}

$route = trim((string) ($_GET['route'] ?? 'posts'), '/');
$pdo = db();

if ($route === 'posts') {
    $limit = min(50, max(1, (int) ($_GET['limit'] ?? 20)));
    $stmt = $pdo->prepare(
        "SELECT p.id, p.title, p.slug, p.excerpt, p.content, p.content_format, p.category,
            p.featured_image, p.is_featured, p.published_at, p.updated_at,
            a.name AS author_name, a.slug AS author_slug
         FROM posts p JOIN authors a ON a.id = p.author_id
         WHERE p.status = 'published' AND p.published_at <= NOW()
         ORDER BY p.published_at DESC LIMIT :lim"
    );
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();
    foreach ($rows as &$r) {
        $r['url'] = article_url((string) $r['slug']);
        $r['reading_time_minutes'] = reading_time_minutes((string) $r['content']);
    }
    echo json_encode(['ok' => true, 'data' => $rows], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

if (preg_match('/^posts\/([a-z0-9-]+)$/', $route, $m)) {
    $stmt = $pdo->prepare(
        "SELECT p.*, a.name AS author_name, a.slug AS author_slug
         FROM posts p JOIN authors a ON a.id = p.author_id
         WHERE p.slug = :s AND p.status = 'published' AND p.published_at <= NOW() LIMIT 1"
    );
    $stmt->execute(['s' => $m[1]]);
    $post = $stmt->fetch();
    if (!$post) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Post not found.']);
        exit;
    }
    $post['url'] = article_url((string) $post['slug']);
    echo json_encode(['ok' => true, 'data' => $post], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($route === 'categories') {
    $rows = $pdo->query('SELECT id, name, slug, description FROM categories ORDER BY name')->fetchAll();
    echo json_encode(['ok' => true, 'data' => $rows], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($route === 'tags') {
    $rows = $pdo->query('SELECT id, name, slug FROM tags ORDER BY name')->fetchAll();
    echo json_encode(['ok' => true, 'data' => $rows], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($route === 'authors') {
    $rows = $pdo->query("SELECT id, name, slug, bio, website, avatar_path FROM authors WHERE is_active = 1 ORDER BY name")->fetchAll();
    echo json_encode(['ok' => true, 'data' => $rows], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

http_response_code(404);
echo json_encode(['ok' => false, 'error' => 'Unknown endpoint. Available: posts, posts/{slug}, categories, tags, authors']);
