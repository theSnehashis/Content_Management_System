<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../includes/bootstrap.php';

$connection = db();
$connection->beginTransaction();
$due = $connection->query(
    "SELECT id, author_id, slug FROM posts WHERE status = 'scheduled' AND scheduled_at <= NOW() FOR UPDATE"
)->fetchAll();
$publish = $connection->prepare(
    "UPDATE posts SET status = 'published', published_at = scheduled_at, scheduled_at = NULL WHERE id = :id"
);
foreach ($due as $post) {
    $publish->execute(['id' => $post['id']]);
    notify_user($connection, (int) $post['author_id'], 'article_published', 'Your scheduled story is now published.', article_url((string) $post['slug']));
    log_activity($connection, null, 'scheduled_post_published', 'post', (int) $post['id'], ['slug' => (string) $post['slug']]);
}
$connection->commit();
fwrite(STDOUT, sprintf("Published %d scheduled stories.\n", count($due)));
