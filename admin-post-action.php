<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

require_editor();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('admin-posts.php');
}
verify_csrf();

$postId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
$action = (string) ($_POST['action'] ?? '');
if (!$postId || !in_array($action, ['set_status', 'set_featured', 'trash', 'restore', 'purge'], true)) {
    flash('error', 'That story action is invalid. Please try again.');
    redirect('admin-posts.php');
}

$find = db()->prepare('SELECT * FROM posts WHERE id = :id LIMIT 1');
$find->execute(['id' => $postId]);
$post = $find->fetch();
if (!$post) {
    flash('error', 'That story no longer exists.');
    redirect('admin-posts.php');
}

$connection = db();
if ($action === 'set_featured') {
    if ($post['status'] !== 'published') {
        flash('error', 'Only published stories can be featured.');
        redirect('admin-posts.php');
    }
    $isFeatured = (int) $post['is_featured'] === 0;
    $connection->beginTransaction();
    record_post_revision($connection, $post, (int) current_author()['id']);
    $update = $connection->prepare('UPDATE posts SET is_featured = :is_featured WHERE id = :id');
    $update->execute(['is_featured' => (int) $isFeatured, 'id' => $postId]);
    log_activity($connection, (int) current_author()['id'], $isFeatured ? 'post_featured' : 'post_unfeatured', 'post', $postId);
    $connection->commit();
    flash('success', $isFeatured ? 'The story is featured on the homepage.' : 'The story was removed from featured stories.');
} elseif ($action === 'purge') {
    if ($post['status'] !== 'trash') {
        flash('error', 'Move the story to Trash before permanently deleting it.');
        redirect('admin-posts.php');
    }
    $connection->beginTransaction();
    $delete = $connection->prepare('DELETE FROM posts WHERE id = :id');
    $delete->execute(['id' => $postId]);
    log_activity($connection, (int) current_author()['id'], 'post_purged', 'post', $postId, ['title' => $post['title']]);
    $connection->commit();
    flash('success', 'The story has been permanently deleted.');
} elseif ($action === 'trash' || $action === 'restore') {
    if (($action === 'trash' && $post['status'] === 'trash') || ($action === 'restore' && $post['status'] !== 'trash')) {
        flash('error', 'That story has already changed status.');
        redirect('admin-posts.php');
    }
    $connection->beginTransaction();
    record_post_revision($connection, $post, (int) current_author()['id']);
    $newStatus = $action === 'trash' ? 'trash' : 'draft';
    $update = $connection->prepare(
        'UPDATE posts SET status = :status, trashed_at = :trashed_at, published_at = NULL, scheduled_at = NULL WHERE id = :id'
    );
    $update->execute([
        'status' => $newStatus, 'trashed_at' => $action === 'trash' ? date('Y-m-d H:i:s') : null, 'id' => $postId,
    ]);
    notify_user(
        $connection,
        (int) $post['author_id'],
        $action === 'trash' ? 'article_trashed' : 'article_restored',
        $action === 'trash' ? 'An editor moved your story to Trash.' : 'An editor restored your story as a draft.',
        'admin-posts.php?status=' . ($action === 'trash' ? 'trash' : 'draft')
    );
    log_activity($connection, (int) current_author()['id'], 'post_' . $action, 'post', $postId, ['title' => $post['title']]);
    $connection->commit();
    flash('success', $action === 'trash' ? 'The story has been moved to Trash.' : 'The story has been restored as a draft.');
} else {
    $newStatus = (string) ($_POST['status'] ?? '');
    if (!in_array($newStatus, ['draft', 'pending', 'published', 'scheduled'], true)) {
        flash('error', 'Choose a valid publishing status.');
        redirect('admin-posts.php');
    }
    $publishedAt = $newStatus === 'published'
        ? (($post['status'] === 'published' && $post['published_at'] !== null)
            ? (string) $post['published_at']
            : date('Y-m-d H:i:s'))
        : null;
    if ($newStatus === 'scheduled' && (empty($post['scheduled_at']) || strtotime((string) $post['scheduled_at']) <= time())) {
        flash('error', 'Add a future publication time before scheduling this story.');
        redirect('post-edit.php?id=' . $postId);
    }
    $update = db()->prepare('UPDATE posts SET status = :status, published_at = :published_at, scheduled_at = :scheduled_at WHERE id = :id');
    $connection->beginTransaction();
    $update->execute([
        'status' => $newStatus, 'published_at' => $publishedAt,
        'scheduled_at' => $newStatus === 'scheduled' ? $post['scheduled_at'] : null, 'id' => $postId,
    ]);
    $wasRejected = $newStatus === 'draft' && $post['status'] === 'pending';
    $noticeMessage = $newStatus === 'published'
        ? 'An editor published your story.'
        : ($wasRejected
            ? 'An editor requested changes to your submitted story.'
            : ($newStatus === 'pending' ? 'Your story was returned to editorial review.' : 'An editor changed your story publishing status.'));
    notify_user(
        $connection,
        (int) $post['author_id'],
        $newStatus === 'published' ? 'article_published' : ($wasRejected ? 'article_rejected' : 'article_status_changed'),
        $noticeMessage,
        $newStatus === 'published' ? article_url((string) $post['slug']) : 'post-edit.php?id=' . $postId
    );
    log_activity($connection, (int) current_author()['id'], 'post_status_changed', 'post', $postId, ['status' => $newStatus]);
    $connection->commit();
    $message = $newStatus === 'published'
        ? 'The story is now published.'
        : ($newStatus === 'scheduled'
            ? 'The story is scheduled.'
            : ($newStatus === 'pending'
                ? 'The story is back in the review queue.'
                : 'The story has been moved back to drafts.'));
    flash('success', $message);
}

redirect($action === 'restore' ? 'admin-posts.php?status=trash' : 'admin-posts.php');
