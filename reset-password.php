<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$token = (string) ($_GET['token'] ?? $_POST['token'] ?? '');
$tokenValidFormat = preg_match('/^[a-f0-9]{64}$/', $token) === 1;
$reset = null;
if ($tokenValidFormat) {
    $find = db()->prepare(
        'SELECT pr.id, pr.author_id, a.role FROM password_resets pr
         JOIN authors a ON a.id = pr.author_id
         WHERE pr.token_hash = :token_hash AND pr.used_at IS NULL AND pr.expires_at > NOW() LIMIT 1'
    );
    $find->execute(['token_hash' => hash('sha256', $token)]);
    $reset = $find->fetch();
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (!$reset) {
        $errors[] = 'This reset link is invalid or has expired. Request a new one.';
    }
    $password = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');
    if (strlen($password) < 10) {
        $errors[] = 'Your new password must be at least 10 characters long.';
    }
    if ($password !== $confirmPassword) {
        $errors[] = 'The password confirmation does not match.';
    }

    if ($errors === []) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $lock = $pdo->prepare(
                'SELECT pr.id, pr.author_id, a.role FROM password_resets pr
                 JOIN authors a ON a.id = pr.author_id
                 WHERE pr.id = :id AND pr.used_at IS NULL AND pr.expires_at > NOW() FOR UPDATE'
            );
            $lock->execute(['id' => $reset['id']]);
            $lockedReset = $lock->fetch();
            if (!$lockedReset) {
                $pdo->rollBack();
                $errors[] = 'This reset link has already been used or has expired.';
            } else {
                $update = $pdo->prepare('UPDATE authors SET password_hash = :password_hash WHERE id = :author_id AND is_active = 1');
                $update->execute([
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    'author_id' => $lockedReset['author_id'],
                ]);
                if ($update->rowCount() !== 1) {
                    $pdo->rollBack();
                    $errors[] = 'The account is no longer active.';
                } else {
                    $used = $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE id = :id');
                    $used->execute(['id' => $lockedReset['id']]);
                    $removeOtherTokens = $pdo->prepare('DELETE FROM password_resets WHERE author_id = :author_id AND id <> :id');
                    $removeOtherTokens->execute(['author_id' => $lockedReset['author_id'], 'id' => $lockedReset['id']]);
                    log_activity($pdo, (int) $lockedReset['author_id'], 'password_reset_completed', 'user', (int) $lockedReset['author_id']);
                    $pdo->commit();
                    flash('success', 'Your password has been reset. Sign in with your new password.');
                    redirect($lockedReset['role'] === 'super_admin' ? 'admin-login.php' : 'login.php');
                }
            }
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }
}

$pageTitle = 'Choose a new password';
require __DIR__ . '/includes/header.php';
?>
<section class="auth-layout login-layout">
    <div class="auth-intro"><p class="eyebrow"><span class="eyebrow-line"></span>Secure your account</p><h1>Choose a new<br><em>password.</em></h1><p>Reset links expire after one hour and can only be used once.</p></div>
    <div class="auth-card">
        <p class="eyebrow">Password reset</p><h2>Set a new password</h2>
        <?php if (!$reset): ?>
            <div class="form-errors" role="alert">This reset link is invalid or expired. <a href="forgot-password.php">Request a new link</a>.</div>
        <?php else: ?>
            <?php if ($errors !== []): ?><div class="form-errors" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= h($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
            <form method="post" action="reset-password.php" class="form-stack">
                <?= csrf_field() ?><input type="hidden" name="token" value="<?= h($token) ?>">
                <label>New password<input name="password" type="password" minlength="10" autocomplete="new-password" required></label>
                <label>Confirm new password<input name="confirm_password" type="password" minlength="10" autocomplete="new-password" required></label>
                <button class="button button-dark button-wide" type="submit">Reset password</button>
            </form>
        <?php endif; ?>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
