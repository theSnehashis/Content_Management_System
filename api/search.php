<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');

$q = trim((string) ($_GET['q'] ?? ''));
if (mb_strlen($q) > 120) {
    $q = mb_substr($q, 0, 120);
}

$sql = "SELECT p.id, p.title, p.slug, p.excerpt, p.featured_image, p.published_at,
            a.name AS author_name,
            COALESCE((SELECT GROUP_CONCAT(c.name ORDER BY c.name SEPARATOR ', ')
                FROM post_categories pc JOIN categories c ON c.id = pc.category_id WHERE pc.post_id = p.id), p.category) AS category_names
        FROM posts p
        JOIN authors a ON a.id = p.author_id
        WHERE p.status = 'published' AND p.published_at <= NOW()";

$params = [];
if ($q !== '') {
    $sql .= " AND (p.title LIKE :title_q OR p.excerpt LIKE :excerpt_q OR p.content LIKE :content_q OR a.name LIKE :author_q)";
    $like = '%' . $q . '%';
    $params = [
        'title_q' => $like,
        'excerpt_q' => $like,
        'content_q' => $like,
        'author_q' => $like,
    ];
}

$sql .= " ORDER BY p.is_featured DESC, p.published_at DESC, p.id DESC LIMIT 8";

$stmt = db()->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$results = [];
foreach ($rows as $row) {
    $results[] = [
        'id' => (int) $row['id'],
        'title' => (string) $row['title'],
        'excerpt' => excerpt((string) $row['excerpt'], 100),
        'url' => article_url((string) $row['slug']),
        'author' => (string) $row['author_name'],
        'category' => (string) $row['category_names'],
        'date' => format_date((string) $row['published_at']),
        'image' => !empty($row['featured_image']) ? absolute_url((string) $row['featured_image']) : '',
    ];
}

echo json_encode(['ok' => true, 'results' => $results], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
