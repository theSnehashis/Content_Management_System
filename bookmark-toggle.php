<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

header('Content-Type: application/json; charset=UTF-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed.']);
    exit;
}

$author = current_author();
if ($author === null) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Sign in to save stories to your reading list.', 'login_required' => true]);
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

$connection = db();
$check = $connection->prepare('SELECT id FROM bookmarks WHERE user_id = :user_id AND post_id = :post_id LIMIT 1');
$check->execute(['user_id' => $author['id'], 'post_id' => $postId]);
$existingId = $check->fetchColumn();

if ($existingId) {
    $delete = $connection->prepare('DELETE FROM bookmarks WHERE id = :id');
    $delete->execute(['id' => $existingId]);
    $saved = false;
} else {
    $insert = $connection->prepare('INSERT IGNORE INTO bookmarks (user_id, post_id) VALUES (:user_id, :post_id)');
    $insert->execute(['user_id' => $author['id'], 'post_id' => $postId]);
    $saved = true;
}

echo json_encode(['ok' => true, 'saved' => $saved]);
