<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/config/app.php';

$submitted = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $find = db()->prepare('SELECT id, email FROM authors WHERE email = :email AND is_active = 1 LIMIT 1');
        $find->execute(['email' => $email]);
        $account = $find->fetch();
        if ($account) {
            $token = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $token);
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $remove = $pdo->prepare('DELETE FROM password_resets WHERE author_id = :author_id');
                $remove->execute(['author_id' => $account['id']]);
                $insert = $pdo->prepare(
                    'INSERT INTO password_resets (author_id, token_hash, expires_at)
                     VALUES (:author_id, :token_hash, DATE_ADD(NOW(), INTERVAL 1 HOUR))'
                );
                $insert->execute(['author_id' => $account['id'], 'token_hash' => $tokenHash]);
                $pdo->commit();
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }

            $resetUrl = rtrim(APP_BASE_URL, '/') . '/reset-password.php?token=' . urlencode($token);
            $headers = 'From: ' . MAIL_FROM . "\r\n";
            if (!mail((string) $account['email'], 'Reset your Fieldnotes password', "Use this link within one hour to reset your password:\n\n" . $resetUrl, $headers)) {
                error_log('Password reset email delivery failed.');
                $remove = db()->prepare('DELETE FROM password_resets WHERE token_hash = :token_hash');
                $remove->execute(['token_hash' => $tokenHash]);
            }
        }
    }
    $submitted = true;
}

$pageTitle = 'Reset your password';
require __DIR__ . '/includes/header.php';
?>
<section class="auth-layout login-layout">
    <div class="auth-intro"><p class="eyebrow"><span class="eyebrow-line"></span>Account recovery</p><h1>A fresh start<br><em>is one email away.</em></h1><p>We’ll send a time-limited password reset link if an active account matches your email.</p></div>
    <div class="auth-card">
        <p class="eyebrow">Password help</p><h2>Forgot password?</h2>
        <?php if ($submitted): ?>
            <p class="form-intro">If an active account matches that email, a reset link has been sent. Check your inbox and spam folder.</p>
            <p class="auth-switch"><a href="login.php">Back to sign in</a></p>
        <?php else: ?>
            <p class="form-intro">Enter the email address on your account.</p>
            <form method="post" action="forgot-password.php" class="form-stack">
                <?= csrf_field() ?>
                <label>Email address<input name="email" type="email" maxlength="190" autocomplete="email" required></label>
                <button class="button button-dark button-wide" type="submit">Send reset link</button>
            </form>
            <p class="auth-switch"><a href="login.php">Back to sign in</a></p>
        <?php endif; ?>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
