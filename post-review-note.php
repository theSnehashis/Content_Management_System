<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$editor = require_editor();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('admin-posts.php');
}
verify_csrf();

$postId = filter_var($_POST['post_id'] ?? '', FILTER_VALIDATE_INT);
$note = trim((string) ($_POST['note'] ?? ''));
$decision = in_array($_POST['decision'] ?? '', ['comment', 'changes_requested', 'approved'], true)
    ? (string) $_POST['decision']
    : 'comment';

if (!$postId || $postId < 1 || $note === '') {
    flash('error', 'Enter a review note before submitting.');
    redirect($postId ? 'post-edit.php?id=' . $postId : 'admin-posts.php');
}

$pdo = db();
$postStmt = $pdo->prepare('SELECT id, author_id, title FROM posts WHERE id = ? LIMIT 1');
$postStmt->execute([$postId]);
$post = $postStmt->fetch();
if (!$post) {
    flash('error', 'Story not found.');
    redirect('admin-posts.php');
}

$pdo->prepare('INSERT INTO post_review_notes (post_id, author_id, note, decision) VALUES (?, ?, ?, ?)')
    ->execute([$postId, $editor['id'], substr($note, 0, 2000), $decision]);

if ((int) $post['author_id'] !== (int) $editor['id']) {
    $label = $decision === 'changes_requested' ? 'Changes requested on' : ($decision === 'approved' ? 'Editorial approval note on' : 'New editorial note on');
    notify_user($pdo, (int) $post['author_id'], 'review_note', "{$label}: {$post['title']}", 'post-edit.php?id=' . $postId);
}
log_activity($pdo, (int) $editor['id'], 'review_note_added', 'post', $postId, ['decision' => $decision]);
flash('success', 'Editorial review note added.');
redirect('post-edit.php?id=' . $postId . '#review-notes');
