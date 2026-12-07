<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

if (current_author() !== null) {
    redirect('dashboard.php');
}

$name = '';
$email = '';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');

    if ($name === '' || strlen($name) > 100) {
        $errors[] = 'Enter a name between 1 and 100 characters.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        $errors[] = 'Enter a valid email address.';
    }
    if (strlen($password) < 10) {
        $errors[] = 'Your password must be at least 10 characters long.';
    }

    if ($errors === []) {
        $check = db()->prepare('SELECT id FROM authors WHERE email = :email LIMIT 1');
        $check->execute(['email' => $email]);
        if ($check->fetch()) {
            $errors[] = 'An account with that email already exists. Try signing in instead.';
        } else {
            $connection = db();
            $connection->beginTransaction();
            try {
                $insert = $connection->prepare('INSERT INTO authors (name, email, password_hash) VALUES (:name, :email, :password_hash)');
                $insert->execute([
                    'name' => $name,
                    'email' => $email,
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                ]);
                $newAuthorId = (int) $connection->lastInsertId();
                log_activity($connection, $newAuthorId, 'user_registered', 'user', $newAuthorId);
                $connection->commit();
            } catch (Throwable $exception) {
                if ($connection->inTransaction()) {
                    $connection->rollBack();
                }
                throw $exception;
            }
            session_regenerate_id(true);
            unset($_SESSION['csrf_token']);
            $_SESSION['author_id'] = $newAuthorId;
            $_SESSION['author_name'] = $name;
            $_SESSION['author_role'] = 'author';
            flash('success', 'Your author account is ready. You can save drafts or submit stories for review.');
            redirect('dashboard.php');
        }
    }
}

$pageTitle = 'Become an author';
require __DIR__ . '/includes/header.php';
?>
<section class="auth-layout">
    <div class="auth-intro">
        <p class="eyebrow"><span class="eyebrow-line"></span>Your words belong here</p>
        <h1>Make room<br>for <em>good ideas.</em></h1>
        <p>Join a community of curious writers sharing the things they've noticed, learned, and can't stop thinking about.</p>
        <div class="auth-note"><span>✳</span><span>Every good story starts with a first draft.</span></div>
    </div>
    <div class="auth-card">
        <p class="eyebrow">Create your account</p>
        <h2>Create your account</h2>
        <p class="form-intro">A few details, then you're ready to write.</p>
        <?php if ($errors !== []): ?>
            <div class="form-errors" role="alert"><strong>Almost there</strong><ul><?php foreach ($errors as $error): ?><li><?= h($error) ?></li><?php endforeach; ?></ul></div>
        <?php endif; ?>
        <form method="post" action="register.php" class="form-stack">
            <?= csrf_field() ?>
            <label>Your name<input name="name" type="text" value="<?= h($name) ?>" maxlength="100" autocomplete="name" required></label>
            <label>Email address<input name="email" type="email" value="<?= h($email) ?>" maxlength="190" autocomplete="email" required></label>
            <label>Password<input name="password" type="password" minlength="10" autocomplete="new-password" required><small>At least 10 characters.</small></label>
            <button class="button button-dark button-wide" type="submit">Create account <span aria-hidden="true">↗</span></button>
        </form>
        <p class="auth-switch">Already part of the journal? <a href="login.php">Sign in</a></p>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
