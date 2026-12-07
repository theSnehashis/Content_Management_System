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
    "SELECT email FROM newsletter_subscribers
     WHERE unsubscribe_token_hash = :token_hash AND status IN ('active', 'pending') LIMIT 1"
);
$lookup->execute(['token_hash' => $tokenHash]);
$subscriberEmail = $lookup->fetchColumn();
if ($subscriberEmail === false) {
    http_response_code(410);
    exit('This unsubscribe link is expired or has already been used.');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $unsubscribe = db()->prepare(
        "UPDATE newsletter_subscribers SET status = 'unsubscribed', unsubscribe_token_hash = NULL,
            confirm_token_hash = NULL, token_expires_at = NULL, unsubscribed_at = NOW()
         WHERE unsubscribe_token_hash = :token_hash AND status IN ('active', 'pending')"
    );
    $unsubscribe->execute(['token_hash' => $tokenHash]);
    flash('success', 'Your email has been unsubscribed.');
    redirect('index.php#newsletter');
}

$pageTitle = 'Unsubscribe';
$activePage = '';
require __DIR__ . '/includes/header.php';
?>
<section class="auth-layout"><div class="auth-intro"><p class="eyebrow">Newsletter preferences</p><h1>Unsubscribe?</h1><p>Confirm removal of <?= h((string) $subscriberEmail) ?> from the Fieldnotes newsletter.</p></div><div class="auth-card"><form action="newsletter-unsubscribe.php" method="post" class="form-stack"><?= csrf_field() ?><input type="hidden" name="token" value="<?= h($token) ?>"><button class="button button-dark button-wide" type="submit">Unsubscribe</button><a class="auth-switch" href="index.php">Keep my subscription</a></form></div></section>
<?php require __DIR__ . '/includes/footer.php'; ?>
