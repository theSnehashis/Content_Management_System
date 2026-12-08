<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$signedInAuthor = current_author();
if ($signedInAuthor !== null) {
    redirect($signedInAuthor['role'] === 'editor' ? 'editor.php' : ($signedInAuthor['role'] === 'super_admin' ? 'admin.php' : 'dashboard.php'));
}

$email = '';
$error = '';
$administratorAccount = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $statement = db()->prepare('SELECT id, name, password_hash, role, is_active FROM authors WHERE email = :email LIMIT 1');
    $statement->execute(['email' => $email]);
    $author = $statement->fetch();

    if (!$author || !password_verify($password, (string) $author['password_hash']) || !(bool) $author['is_active']) {
        $error = 'That email and password combination did not match.';
    } elseif ($author['role'] === 'super_admin') {
        $administratorAccount = true;
        $error = 'Administrator accounts use the separate admin sign-in.';
    } else {
        if (password_needs_rehash((string) $author['password_hash'], PASSWORD_DEFAULT)) {
            $rehash = db()->prepare('UPDATE authors SET password_hash = :password_hash WHERE id = :id');
            $rehash->execute([
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'id' => $author['id'],
            ]);
        }
        log_activity(db(), (int) $author['id'], 'user_signed_in', 'user', (int) $author['id']);
        session_regenerate_id(true);
        unset($_SESSION['csrf_token']);
        $_SESSION['author_id'] = (int) $author['id'];
        $_SESSION['author_name'] = (string) $author['name'];
        $_SESSION['author_role'] = (string) $author['role'];
        flash('success', 'Welcome back. Your workspace is ready.');
        redirect($author['role'] === 'editor' ? 'editor.php' : 'dashboard.php');
    }
}

$pageTitle = 'Author sign in';
require __DIR__ . '/includes/header.php';
?>
<section class="auth-layout login-layout">
    <div class="auth-intro">
        <p class="eyebrow"><span class="eyebrow-line"></span>The author desk</p>
        <h1>Pick up<br><em>where you left off.</em></h1>
        <p>Sign in to find your drafts, submissions, and published work.</p>
        <a class="text-link" href="index.php">Read the journal <span aria-hidden="true">↗</span></a>
    </div>
    <div class="auth-card">
        <p class="eyebrow">Author account</p>
        <h2>Sign in</h2>
        <p class="form-intro">Your writing desk is ready.</p>
        <?php if ($error !== ''): ?><div class="form-errors" role="alert"><?= h($error) ?></div><?php endif; ?>
        <form method="post" action="login.php" class="form-stack">
            <?= csrf_field() ?>
            <label>Email address<input name="email" type="email" value="<?= h($email) ?>" autocomplete="email" required></label>
            <label>Password<input name="password" type="password" autocomplete="current-password" required></label>
            <button class="button button-dark button-wide" type="submit">Sign in to your studio <span aria-hidden="true">↗</span></button>
        </form>
        <p class="auth-switch"><a href="forgot-password.php">Forgot your password?</a></p>
        <p class="auth-switch">New to Fieldnotes? <a href="register.php">Create an account</a></p>
        <?php if ($administratorAccount): ?><p class="auth-switch"><a href="admin-login.php">Continue to admin sign in</a></p><?php else: ?><p class="auth-switch">Site administrator? <a href="admin-login.php">Admin sign in</a></p><?php endif; ?>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
