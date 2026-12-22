<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$signedInAccount = current_author();
if ($signedInAccount !== null && $signedInAccount['role'] === 'super_admin') {
    redirect('admin.php');
}

$email = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $totpCode = trim((string) ($_POST['totp_code'] ?? ''));
    $rateKey = 'admin-login:' . hash('sha256', $email . '|' . client_ip_hash());
    if (!rate_limit_allowed($rateKey, 'login', 6, 900)) {
        $error = 'Too many failed attempts. Please wait 15 minutes before trying again.';
    } else {
        $statement = db()->prepare('SELECT id, name, password_hash, role, is_active, totp_secret, totp_enabled FROM authors WHERE email = :email LIMIT 1');
        $statement->execute(['email' => $email]);
        $account = $statement->fetch();

        if (!$account || !password_verify($password, (string) $account['password_hash'])
            || !(bool) $account['is_active'] || $account['role'] !== 'super_admin') {
            rate_limit_hit($rateKey, 'login');
            $error = 'That administrator email and password combination did not match.';
        } elseif ((bool) $account['totp_enabled'] && !empty($account['totp_secret']) && !totp_verify((string) $account['totp_secret'], $totpCode)) {
            rate_limit_hit($rateKey, 'login');
            $error = $totpCode === '' ? 'Enter the 6-digit code from your authenticator app.' : 'That 2FA code was invalid or expired.';
        } else {
            rate_limit_clear($rateKey, 'login');
            if (password_needs_rehash((string) $account['password_hash'], PASSWORD_DEFAULT)) {
                $rehash = db()->prepare('UPDATE authors SET password_hash = :password_hash WHERE id = :id');
                $rehash->execute([
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    'id' => $account['id'],
                ]);
            }
            if ($signedInAccount !== null && (int) $signedInAccount['id'] !== (int) $account['id']) {
                log_activity(db(), (int) $signedInAccount['id'], 'user_signed_out', 'user', (int) $signedInAccount['id']);
            }
            log_activity(db(), (int) $account['id'], 'admin_signed_in', 'user', (int) $account['id']);
            session_regenerate_id(true);
            unset($_SESSION['csrf_token']);
            $_SESSION['author_id'] = (int) $account['id'];
            $_SESSION['author_name'] = (string) $account['name'];
            $_SESSION['author_role'] = 'super_admin';
            track_current_session((int) $account['id']);
            flash('success', 'Welcome to the administration workspace.');
            redirect('admin.php');
        }
    }
}

$pageTitle = 'Admin sign in';
require __DIR__ . '/includes/header.php';
?>
<section class="auth-layout login-layout">
    <div class="auth-intro">
        <p class="eyebrow"><span class="eyebrow-line"></span>Site administration</p>
        <h1>Keep the journal<br><em>in good hands.</em></h1>
        <p>This private portal is for site administrators. Contributors should use the author sign-in.</p>
        <a class="text-link" href="index.php">Read the journal <span aria-hidden="true">↗</span></a>
    </div>
    <div class="auth-card">
        <p class="eyebrow">Administrator account</p>
        <h2>Admin sign in</h2>
        <p class="form-intro">Sign in to manage every story, account, and site setting.</p>
        <?php if ($signedInAccount !== null && $signedInAccount['role'] !== 'super_admin'): ?><p class="review-notice">Signing in will switch from your current author account to the administrator account.</p><?php endif; ?>
        <?php if ($error !== ''): ?><div class="form-errors" role="alert"><?= h($error) ?></div><?php endif; ?>
        <form method="post" action="admin-login.php" class="form-stack">
            <?= csrf_field() ?>
            <label>Administrator email<input name="email" type="email" value="<?= h($email) ?>" autocomplete="username" required></label>
            <label>Password<input name="password" type="password" autocomplete="current-password" required></label>
            <label>2FA code <small>Only if enabled</small><input name="totp_code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" placeholder="6-digit code"></label>
            <button class="button button-dark button-wide" type="submit">Sign in to admin <span aria-hidden="true">↗</span></button>
        </form>
        <p class="auth-switch"><a href="forgot-password.php">Forgot your password?</a></p>
        <p class="auth-switch"><a href="login.php">Author sign in</a></p>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
