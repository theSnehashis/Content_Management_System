<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

header('Content-Type: application/json; charset=UTF-8');

$author = current_author();
if ($author === null) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
}

$raw = trim((string) ($_GET['slug'] ?? ''));
$excludeId = (int) ($_GET['exclude_id'] ?? 0);
$slug = slugify($raw);

$stmt = db()->prepare('SELECT id FROM posts WHERE slug = :s AND id <> :id LIMIT 1');
$stmt->execute(['s' => $slug, 'id' => $excludeId]);
$taken = (bool) $stmt->fetchColumn();

echo json_encode(['ok' => true, 'slug' => $slug, 'available' => !$taken]);
