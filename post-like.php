<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

header('Content-Type: application/json; charset=UTF-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed.']);
    exit;
}

$payload = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid request payload.']);
    exit;
}

$submittedToken = (string) ($payload['csrf_token'] ?? '');
if (!hash_equals(csrf_token(), $submittedToken)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Session expired. Refresh the page and try again.']);
    exit;
}

$postId = filter_var($payload['post_id'] ?? null, FILTER_VALIDATE_INT);
if ($postId === false || $postId <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid story ID.']);
    exit;
}

$exists = db()->prepare("SELECT id FROM posts WHERE id = :id AND status = 'published' AND published_at <= NOW() LIMIT 1");
$exists->execute(['id' => $postId]);
if (!$exists->fetchColumn()) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Story not found.']);
    exit;
}

$viewerKey = reading_time_viewer_key();
$connection = db();

$check = $connection->prepare('SELECT id FROM post_likes WHERE post_id = :post_id AND viewer_key = :viewer_key LIMIT 1');
$check->execute(['post_id' => $postId, 'viewer_key' => $viewerKey]);
$existingId = $check->fetchColumn();

if ($existingId) {
    $delete = $connection->prepare('DELETE FROM post_likes WHERE id = :id');
    $delete->execute(['id' => $existingId]);
    $liked = false;
} else {
    $insert = $connection->prepare('INSERT IGNORE INTO post_likes (post_id, viewer_key) VALUES (:post_id, :viewer_key)');
    $insert->execute(['post_id' => $postId, 'viewer_key' => $viewerKey]);
    $liked = true;
}

$countStmt = $connection->prepare('SELECT COUNT(*) FROM post_likes WHERE post_id = :post_id');
$countStmt->execute(['post_id' => $postId]);
$count = (int) $countStmt->fetchColumn();

echo json_encode(['ok' => true, 'liked' => $liked, 'count' => $count]);
