<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

require_editor();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('admin-comments.php');
}
verify_csrf();
$commentId = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT);
$action = (string) ($_POST['action'] ?? '');
if (!$commentId || $commentId < 1 || !in_array($action, ['set_status', 'delete'], true)) {
    flash('error', 'That comment action is invalid.');
    redirect('admin-comments.php');
}
$connection = db();
$find = $connection->prepare(
    'SELECT c.status, c.parent_id, c.user_id, p.author_id, p.slug, p.title,
        parent.user_id AS parent_user_id
     FROM comments c JOIN posts p ON p.id = c.post_id
     LEFT JOIN comments parent ON parent.id = c.parent_id
     WHERE c.id = :id LIMIT 1'
);
$find->execute(['id' => $commentId]);
$comment = $find->fetch();
if (!$comment) {
    flash('error', 'That comment no longer exists.');
    redirect('admin-comments.php');
}
if ($action === 'delete') {
    $connection->beginTransaction();
    $delete = $connection->prepare('DELETE FROM comments WHERE id = :id');
    $delete->execute(['id' => $commentId]);
    log_activity($connection, (int) current_author()['id'], 'comment_deleted', 'comment', $commentId);
    $connection->commit();
    flash('success', 'Comment deleted.');
} else {
    $status = (string) ($_POST['status'] ?? '');
    if (!in_array($status, ['approved', 'rejected', 'spam'], true)) {
        flash('error', 'Choose a valid moderation status.');
        redirect('admin-comments.php');
    }
    $connection->beginTransaction();
    $update = $connection->prepare('UPDATE comments SET status = :status WHERE id = :id');
    $update->execute(['status' => $status, 'id' => $commentId]);
    if ($status === 'approved') {
        if (!empty($comment['user_id'])) {
            notify_user(
                $connection,
                (int) $comment['user_id'],
                'comment_approved',
                'Your comment was approved on: ' . excerpt((string) $comment['title'], 140),
                article_url((string) $comment['slug']) . '#comments'
            );
        }
        if ((int) $comment['author_id'] !== (int) ($comment['user_id'] ?? 0)) {
            notify_user(
                $connection,
                (int) $comment['author_id'],
                'comment_approved',
                'A comment on your story was approved: ' . excerpt((string) $comment['title'], 140),
                article_url((string) $comment['slug']) . '#comments'
            );
        }
        if (!empty($comment['parent_user_id'])
            && (int) $comment['parent_user_id'] !== (int) $comment['author_id']
            && (int) $comment['parent_user_id'] !== (int) $comment['user_id']) {
            notify_user(
                $connection,
                (int) $comment['parent_user_id'],
                'comment_reply_approved',
                'A reply to your comment was approved on: ' . excerpt((string) $comment['title'], 140),
                article_url((string) $comment['slug']) . '#comments'
            );
        }
    } elseif ($status === 'rejected' && !empty($comment['user_id'])) {
        notify_user(
            $connection,
            (int) $comment['user_id'],
            'comment_rejected',
            'Your comment was not approved for publication.',
            article_url((string) $comment['slug']) . '#comments'
        );
    }
    log_activity($connection, (int) current_author()['id'], 'comment_' . $status, 'comment', $commentId);
    $connection->commit();
    flash('success', $status === 'approved' ? 'Comment approved and published.' : 'Comment moderation status updated.');
}
redirect('admin-comments.php');
