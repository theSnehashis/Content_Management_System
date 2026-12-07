<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$token = (string) ($_POST['token'] ?? $_GET['token'] ?? '');
if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
    http_response_code(400);
    exit('This unsubscribe link is invalid.');
}
$tokenHash = hash('sha256', $token);
$lookup = db()->prepare(
    "SELECT id, email FROM newsletter_subscribers
     WHERE unsubscribe_token_hash = :token_hash AND status IN ('active', 'pending') LIMIT 1"
);
$lookup->execute(['token_hash' => $tokenHash]);
$subscriber = $lookup->fetch();
if (!$subscriber) {
    http_response_code(410);
    exit('This unsubscribe link is expired or has already been used.');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $connection = db();
    $connection->beginTransaction();
    $unsubscribe = $connection->prepare(
        "UPDATE newsletter_subscribers SET status = 'unsubscribed', unsubscribe_token_hash = NULL,
            confirm_token_hash = NULL, token_expires_at = NULL, unsubscribed_at = NOW()
         WHERE unsubscribe_token_hash = :token_hash AND status IN ('active', 'pending')"
    );
    $unsubscribe->execute(['token_hash' => $tokenHash]);
    if ($unsubscribe->rowCount() !== 1) {
        $connection->rollBack();
        http_response_code(410);
        exit('This unsubscribe link is expired or has already been used.');
    }
    log_activity($connection, null, 'newsletter_subscriber_unsubscribed', 'newsletter_subscriber', (int) $subscriber['id']);
    $connection->commit();
    flash('success', 'Your email has been unsubscribed.');
    redirect('index.php#newsletter');
}

$pageTitle = 'Unsubscribe';
$activePage = '';
require __DIR__ . '/includes/header.php';
?>
<section class="auth-layout"><div class="auth-intro"><p class="eyebrow">Newsletter preferences</p><h1>Unsubscribe?</h1><p>Confirm removal of <?= h((string) $subscriber['email']) ?> from the Fieldnotes newsletter.</p></div><div class="auth-card"><form action="newsletter-unsubscribe.php" method="post" class="form-stack"><?= csrf_field() ?><input type="hidden" name="token" value="<?= h($token) ?>"><button class="button button-dark button-wide" type="submit">Unsubscribe</button><a class="auth-switch" href="index.php">Keep my subscription</a></form></div></section>
<?php require __DIR__ . '/includes/footer.php'; ?>
