<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$author = require_author();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('dashboard.php');
}
verify_csrf();

$postId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
$action = (string) ($_POST['action'] ?? 'trash');
if (!$postId || !in_array($action, ['trash', 'restore'], true)) {
    flash('error', 'That story action is invalid.');
    redirect('dashboard.php');
}

$editorialAccess = author_can_manage_posts($author['id']);
$statement = $editorialAccess
    ? db()->prepare("UPDATE posts SET status = :status, trashed_at = :trashed_at, published_at = NULL, scheduled_at = NULL WHERE id = :id AND status " . ($action === 'trash' ? "<> 'trash'" : "= 'trash'"))
    : db()->prepare("UPDATE posts SET status = :status, trashed_at = :trashed_at, published_at = NULL, scheduled_at = NULL WHERE id = :id AND author_id = :author_id AND status " . ($action === 'trash' ? "<> 'trash'" : "= 'trash'"));
$parameters = [
    'status' => $action === 'trash' ? 'trash' : 'draft',
    'trashed_at' => $action === 'trash' ? date('Y-m-d H:i:s') : null,
    'id' => $postId,
];
if (!$editorialAccess) {
    $parameters['author_id'] = $author['id'];
}
$connection = db();
$connection->beginTransaction();
$statement->execute($parameters);

if ($statement->rowCount() === 0) {
    $connection->rollBack();
    flash('error', 'That story could not be found or has already changed.');
} else {
    log_activity($connection, (int) $author['id'], 'post_' . $action, 'post', $postId);
    $connection->commit();
    flash('success', $action === 'trash' ? 'The story has been moved to Trash.' : 'The story has been restored as a draft.');
}
redirect($editorialAccess ? 'admin-posts.php?status=trash' : ($action === 'restore' ? 'dashboard-trash.php' : 'dashboard.php'));
