<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

header('Content-Type: application/json; charset=UTF-8');

$user = current_author();
if ($user === null || !in_array($user['role'], ['author', 'editor', 'super_admin'], true)) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
}

$postId = filter_var($_REQUEST['post_id'] ?? '', FILTER_VALIDATE_INT);
if (!$postId || $postId < 1) {
    echo json_encode(['ok' => false, 'error' => 'Invalid post_id']);
    exit;
}

$pdo = db();
$stmt = $pdo->prepare(
    'SELECT p.locked_by, p.locked_at, a.name AS locker_name
     FROM posts p LEFT JOIN authors a ON a.id = p.locked_by
     WHERE p.id = ? LIMIT 1'
);
$stmt->execute([$postId]);
$row = $stmt->fetch();
if (!$row) {
    echo json_encode(['ok' => false, 'error' => 'Not found']);
    exit;
}

$lockedByOther = !empty($row['locked_by'])
    && (int) $row['locked_by'] !== (int) $user['id']
    && !empty($row['locked_at'])
    && (strtotime((string) $row['locked_at']) > time() - 90);

if (!$lockedByOther) {
    $pdo->prepare('UPDATE posts SET locked_by = ?, locked_at = NOW() WHERE id = ?')
        ->execute([$user['id'], $postId]);
}

echo json_encode([
    'ok' => true,
    'locked' => $lockedByOther,
    'locked_by' => $lockedByOther ? (string) ($row['locker_name'] ?: 'Another editor') : null,
]);
