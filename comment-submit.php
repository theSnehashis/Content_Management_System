<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Submit comments from a published story.');
}
verify_csrf();

$postId = filter_var($_POST['post_id'] ?? '', FILTER_VALIDATE_INT);
$parentId = filter_var($_POST['parent_id'] ?? '', FILTER_VALIDATE_INT);
$parentId = $parentId === false || $parentId < 1 ? null : $parentId;
$name = trim((string) ($_POST['name'] ?? ''));
$email = strtolower(trim((string) ($_POST['email'] ?? '')));
$body = trim(strip_tags((string) ($_POST['body'] ?? '')));
if (trim((string) ($_POST['website'] ?? '')) !== '') {
    http_response_code(400);
    exit('The comment could not be accepted.');
}
$commentRateKey = 'comment:' . client_ip_hash();
if (!rate_limit_allowed($commentRateKey, 'comment', 6, 300)) {
    flash('error', 'Too many comments submitted recently. Please wait a few minutes.');
    redirect('index.php');
}
rate_limit_hit($commentRateKey, 'comment');
if (!$postId || $name === '' || strlen($name) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)
    || strlen($email) > 190 || $body === '' || strlen($body) > 3000) {
    flash('error', 'Add a valid name, email, and comment of no more than 3000 characters.');
    redirect('index.php');
}

$connection = db();
$postQuery = $connection->prepare(
    "SELECT id, slug, title, author_id FROM posts WHERE id = :id AND status = 'published' AND published_at <= NOW() LIMIT 1"
);
$postQuery->execute(['id' => $postId]);
$post = $postQuery->fetch();
$parent = null;
if (!$post) {
    http_response_code(404);
    exit('Comments are only open on published stories.');
}
if ($parentId !== null) {
    $parentQuery = $connection->prepare(
        "SELECT id, user_id, name FROM comments WHERE id = :id AND post_id = :post_id AND status = 'approved' LIMIT 1"
    );
    $parentQuery->execute(['id' => $parentId, 'post_id' => $postId]);
    $parent = $parentQuery->fetch();
    if (!$parent) {
        flash('error', 'Choose an existing approved comment to reply to.');
        redirect(article_url((string) $post['slug']) . '#comments');
    }
}
$rateLimit = $connection->prepare(
    'SELECT COUNT(*) FROM comments WHERE email = :email AND created_at >= DATE_SUB(NOW(), INTERVAL 5 MINUTE)'
);
$rateLimit->execute(['email' => $email]);
if ((int) $rateLimit->fetchColumn() >= 3) {
    flash('error', 'Please wait a few minutes before submitting another comment.');
    redirect(article_url((string) $post['slug']) . '#comments');
}

$commenter = current_author();
$connection->beginTransaction();
$insert = $connection->prepare(
    'INSERT INTO comments (post_id, parent_id, user_id, name, email, body, status)
     VALUES (:post_id, :parent_id, :user_id, :name, :email, :body, :status)'
);
$insert->execute([
    'post_id' => $postId,
    'parent_id' => $parentId,
    'user_id' => $commenter !== null ? $commenter['id'] : null,
    'name' => $name,
    'email' => $email,
    'body' => $body,
    'status' => 'pending',
]);
$commentId = (int) $connection->lastInsertId();
notify_editors($connection, 'comment_pending', 'A comment is waiting for moderation on: ' . excerpt((string) $post['title'], 150), 'admin-comments.php?status=pending');
if ($commenter === null || (int) $commenter['id'] !== (int) $post['author_id']) {
    notify_user(
        $connection,
        (int) $post['author_id'],
        'comment_pending',
        'A new comment is awaiting moderation on your story: ' . excerpt((string) $post['title'], 140),
        article_url((string) $post['slug']) . '#comments'
    );
}
if ($parentId !== null && !empty($parent['user_id'])) {
    $replyRecipientId = (int) $parent['user_id'];
    if (($commenter === null || (int) $commenter['id'] !== $replyRecipientId)
        && $replyRecipientId !== (int) $post['author_id']) {
        notify_user(
            $connection,
            $replyRecipientId,
            'comment_reply_pending',
            'Someone replied to your comment on: ' . excerpt((string) $post['title'], 140),
            article_url((string) $post['slug']) . '#comments'
        );
    }
}
log_activity($connection, $commenter !== null ? (int) $commenter['id'] : null, 'comment_submitted', 'comment', $commentId, [
    'post_id' => (int) $postId,
    'title' => (string) $post['title'],
]);
$connection->commit();
flash('success', 'Thanks for joining the conversation. Your comment will appear after moderation.');
redirect(article_url((string) $post['slug']) . '#comments');
