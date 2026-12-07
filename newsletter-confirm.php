<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$token = (string) ($_GET['token'] ?? '');
if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
    http_response_code(400);
    exit('This confirmation link is invalid.');
}
$connection = db();
$connection->beginTransaction();
$lookup = $connection->prepare(
    "SELECT id FROM newsletter_subscribers
     WHERE confirm_token_hash = :token_hash AND status = 'pending' AND token_expires_at > NOW() FOR UPDATE"
);
$lookup->execute(['token_hash' => hash('sha256', $token)]);
$subscriberId = $lookup->fetchColumn();
if ($subscriberId === false) {
    $connection->rollBack();
    http_response_code(410);
    $pageTitle = 'Subscription link expired';
    require __DIR__ . '/includes/header.php';
    echo '<section class="empty-state"><h1>This link has expired.</h1><p>Submit the newsletter form again to request a fresh confirmation.</p><a class="button button-dark" href="index.php#newsletter">Return to Fieldnotes</a></section>';
    require __DIR__ . '/includes/footer.php';
    exit;
}
$confirm = $connection->prepare(
    "UPDATE newsletter_subscribers SET status = 'active', confirm_token_hash = NULL,
        token_expires_at = NULL, confirmed_at = NOW() WHERE id = :id"
);
$confirm->execute(['id' => $subscriberId]);
log_activity($connection, null, 'newsletter_subscriber_confirmed', 'newsletter_subscriber', (int) $subscriberId);
$connection->commit();
flash('success', 'Your newsletter subscription is confirmed.');
redirect('index.php#newsletter');
