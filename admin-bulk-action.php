<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$editor = require_editor();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('admin.php');
}
verify_csrf();

$entity = (string) ($_POST['entity'] ?? '');
$action = (string) ($_POST['bulk_action'] ?? '');
$ids = positive_id_list($_POST['ids'] ?? []);

if ($ids === []) {
    flash('error', 'Select at least one item first.');
    redirect($entity === 'comments' ? 'admin-comments.php' : 'admin-posts.php');
}

$pdo = db();
$placeholders = implode(',', array_fill(0, count($ids), '?'));

if ($entity === 'posts') {
    if ($action === 'publish') {
        $pdo->prepare("UPDATE posts SET status = 'published', published_at = COALESCE(published_at, NOW()) WHERE id IN ($placeholders)")->execute($ids);
    } elseif ($action === 'draft') {
        $pdo->prepare("UPDATE posts SET status = 'draft' WHERE id IN ($placeholders)")->execute($ids);
    } elseif ($action === 'trash') {
        $pdo->prepare("UPDATE posts SET status = 'trash', trashed_at = NOW() WHERE id IN ($placeholders)")->execute($ids);
    } elseif ($action === 'restore') {
        $pdo->prepare("UPDATE posts SET status = 'draft', trashed_at = NULL WHERE id IN ($placeholders)")->execute($ids);
    } elseif ($action === 'feature') {
        $pdo->prepare("UPDATE posts SET is_featured = 1 WHERE id IN ($placeholders)")->execute($ids);
    } else {
        flash('error', 'Unsupported bulk action.');
        redirect('admin-posts.php');
    }
    cache_invalidate();
    log_activity($pdo, (int) $editor['id'], 'bulk_posts_' . $action, 'post', null, ['count' => count($ids)]);
    flash('success', sprintf('Updated %d %s (%s).', count($ids), count($ids) === 1 ? 'story' : 'stories', $action));
    redirect('admin-posts.php');
}

if ($entity === 'comments') {
    if (in_array($action, ['approved', 'rejected', 'spam'], true)) {
        $params = array_merge([$action], $ids);
        $pdo->prepare("UPDATE comments SET status = ? WHERE id IN ($placeholders)")->execute($params);
    } elseif ($action === 'delete') {
        $pdo->prepare("DELETE FROM comments WHERE id IN ($placeholders)")->execute($ids);
    } else {
        flash('error', 'Unsupported comment bulk action.');
        redirect('admin-comments.php');
    }
    log_activity($pdo, (int) $editor['id'], 'bulk_comments_' . $action, 'comment', null, ['count' => count($ids)]);
    flash('success', sprintf('Updated %d %s (%s).', count($ids), count($ids) === 1 ? 'comment' : 'comments', $action));
    redirect('admin-comments.php');
}

redirect('admin.php');
