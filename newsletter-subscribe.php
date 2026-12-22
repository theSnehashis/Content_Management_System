<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Use the newsletter form to subscribe.');
}
verify_csrf();
$email = strtolower(trim((string) ($_POST['email'] ?? '')));
if (trim((string) ($_POST['fax'] ?? '')) !== '') {
    http_response_code(400);
    exit('The subscription could not be accepted.');
}
$nlRateKey = 'newsletter:' . client_ip_hash();
if (!rate_limit_allowed($nlRateKey, 'newsletter', 5, 600)) {
    flash('error', 'Too many subscription attempts. Please wait a few minutes.');
    redirect('index.php#newsletter');
}
rate_limit_hit($nlRateKey, 'newsletter');
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
    flash('error', 'Enter a valid email address to subscribe.');
    redirect('index.php#newsletter');
}

$connection = db();
$existingQuery = $connection->prepare('SELECT id, status, confirmation_sent_at FROM newsletter_subscribers WHERE email = :email LIMIT 1');
$existingQuery->execute(['email' => $email]);
$existing = $existingQuery->fetch();
if ($existing && $existing['status'] === 'active') {
    flash('success', 'If this address is already confirmed, no further action is needed. Otherwise, check the inbox for confirmation instructions.');
    redirect('index.php#newsletter');
}
if ($existing && $existing['status'] === 'pending'
    && $existing['confirmation_sent_at'] !== null
    && strtotime((string) $existing['confirmation_sent_at']) > time() - 300) {
    flash('success', 'If a confirmation is needed, check your inbox for the message already sent.');
    redirect('index.php#newsletter');
}

$confirmToken = bin2hex(random_bytes(32));
$unsubscribeToken = bin2hex(random_bytes(32));
$connection->beginTransaction();
if ($existing) {
    $save = $connection->prepare(
        "UPDATE newsletter_subscribers SET status = 'pending', confirm_token_hash = :confirm_hash,
            unsubscribe_token_hash = :unsubscribe_hash, token_expires_at = :expires_at,
            confirmation_sent_at = NOW(), confirmed_at = NULL, unsubscribed_at = NULL WHERE id = :id"
    );
    $save->execute([
        'confirm_hash' => hash('sha256', $confirmToken),
        'unsubscribe_hash' => hash('sha256', $unsubscribeToken),
        'expires_at' => date('Y-m-d H:i:s', time() + 86400),
        'id' => $existing['id'],
    ]);
    $subscriberId = (int) $existing['id'];
} else {
    $save = $connection->prepare(
        'INSERT INTO newsletter_subscribers (email, status, confirm_token_hash, unsubscribe_token_hash, token_expires_at, confirmation_sent_at)
         VALUES (:email, :status, :confirm_hash, :unsubscribe_hash, :expires_at, NOW())'
    );
    $save->execute([
        'email' => $email,
        'status' => 'pending',
        'confirm_hash' => hash('sha256', $confirmToken),
        'unsubscribe_hash' => hash('sha256', $unsubscribeToken),
        'expires_at' => date('Y-m-d H:i:s', time() + 86400),
    ]);
    $subscriberId = (int) $connection->lastInsertId();
}
log_activity($connection, null, 'newsletter_confirmation_requested', 'newsletter_subscriber', $subscriberId);
$confirmUrl = rtrim(APP_BASE_URL, '/') . '/newsletter-confirm.php?token=' . urlencode($confirmToken);
$unsubscribeUrl = rtrim(APP_BASE_URL, '/') . '/newsletter-unsubscribe.php?token=' . urlencode($unsubscribeToken);
$message = "Confirm your Fieldnotes newsletter subscription:\n$confirmUrl\n\nYou can unsubscribe at any time:\n$unsubscribeUrl\n";
$headers = "From: " . MAIL_FROM . "\r\nContent-Type: text/plain; charset=UTF-8";
if (!mail($email, 'Confirm your Fieldnotes subscription', $message, $headers)) {
    $connection->rollBack();
    flash('error', 'Subscription email could not be sent. Please try again later or contact the site administrator.');
    redirect('index.php#newsletter');
}
$connection->commit();
flash('success', 'Check your inbox to confirm your newsletter subscription.');
redirect('index.php#newsletter');
