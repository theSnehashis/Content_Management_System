<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$author = require_auth();
$profileErrors = [];
$passwordErrors = [];
$profileSaved = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'profile') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $bio = trim((string) ($_POST['bio'] ?? ''));
        $website = trim((string) ($_POST['website'] ?? ''));

        if ($name === '' || strlen($name) > 100) {
            $profileErrors[] = 'Enter a name between 1 and 100 characters.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            $profileErrors[] = 'Enter a valid email address.';
        }
        if (strlen($bio) > 500) {
            $profileErrors[] = 'Keep your biography under 500 characters.';
        }
        if ($website !== '' && (!filter_var($website, FILTER_VALIDATE_URL) || !in_array(strtolower((string) parse_url($website, PHP_URL_SCHEME)), ['http', 'https'], true) || strlen($website) > 255)) {
            $profileErrors[] = 'Enter a valid website URL beginning with http:// or https://.';
        }

        if ($profileErrors === []) {
            $check = db()->prepare('SELECT id FROM authors WHERE email = :email AND id <> :id LIMIT 1');
            $check->execute(['email' => $email, 'id' => $author['id']]);
            if ($check->fetch()) {
                $profileErrors[] = 'That email address is already associated with another account.';
            } else {
                $connection = db();
                $connection->beginTransaction();
                try {
                    $update = $connection->prepare('UPDATE authors SET name = :name, email = :email, bio = :bio, website = :website WHERE id = :id');
                    $update->execute(['name' => $name, 'email' => $email, 'bio' => $bio, 'website' => $website, 'id' => $author['id']]);
                    log_activity($connection, (int) $author['id'], 'profile_updated', 'user', (int) $author['id']);
                    $connection->commit();
                } catch (Throwable $exception) {
                    if ($connection->inTransaction()) {
                        $connection->rollBack();
                    }
                    throw $exception;
                }
                flash('success', 'Your profile has been updated.');
                redirect('profile.php');
            }
        }
    } elseif ($action === 'password') {
        $currentPassword = (string) ($_POST['current_password'] ?? '');
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');
        $statement = db()->prepare('SELECT password_hash FROM authors WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $author['id']]);
        $passwordHash = (string) $statement->fetchColumn();

        if (!password_verify($currentPassword, $passwordHash)) {
            $passwordErrors[] = 'Your current password is incorrect.';
        }
        if (strlen($newPassword) < 10) {
            $passwordErrors[] = 'Your new password must be at least 10 characters long.';
        }
        if ($newPassword !== $confirmPassword) {
            $passwordErrors[] = 'The new password confirmation does not match.';
        }

        if ($passwordErrors === []) {
            $connection = db();
            $connection->beginTransaction();
            try {
                $update = $connection->prepare('UPDATE authors SET password_hash = :password_hash WHERE id = :id');
                $update->execute(['password_hash' => password_hash($newPassword, PASSWORD_DEFAULT), 'id' => $author['id']]);
                $deleteTokens = $connection->prepare('DELETE FROM password_resets WHERE author_id = :id');
                $deleteTokens->execute(['id' => $author['id']]);
                log_activity($connection, (int) $author['id'], 'password_changed', 'user', (int) $author['id']);
                $connection->commit();
            } catch (Throwable $exception) {
                if ($connection->inTransaction()) {
                    $connection->rollBack();
                }
                throw $exception;
            }
            session_regenerate_id(true);
            flash('success', 'Your password has been changed.');
            redirect('profile.php');
        }
    }
}

$pageTitle = 'Your profile';
$activePage = 'dashboard';
require __DIR__ . '/includes/header.php';
?>
<section class="dashboard profile-page">
    <div class="dashboard-list-heading admin-page-heading">
        <div><p class="eyebrow"><span class="eyebrow-line"></span>Account settings</p><h1>Your profile</h1><p class="dashboard-welcome">Update how your name and bio appear to readers.</p></div>
    </div>
    <div class="profile-grid">
        <section class="auth-card">
            <p class="eyebrow">Public details</p><h2>Profile information</h2>
            <?php if ($profileErrors !== []): ?><div class="form-errors" role="alert"><ul><?php foreach ($profileErrors as $error): ?><li><?= h($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
            <form method="post" action="profile.php" class="form-stack">
                <?= csrf_field() ?><input type="hidden" name="action" value="profile">
                <label>Name<input name="name" type="text" maxlength="100" value="<?= h((string) ($_POST['name'] ?? $author['name'])) ?>" required></label>
                <label>Email address<input name="email" type="email" maxlength="190" value="<?= h((string) ($_POST['email'] ?? $author['email'])) ?>" required></label>
                <label>About you<textarea name="bio" rows="4" maxlength="500"><?= h((string) ($_POST['bio'] ?? $author['bio'])) ?></textarea></label>
                <label>Website<input name="website" type="url" maxlength="255" value="<?= h((string) ($_POST['website'] ?? $author['website'])) ?>" placeholder="https://example.com"></label>
                <button class="button button-dark button-wide" type="submit">Save profile</button>
            </form>
        </section>
        <section class="auth-card">
            <p class="eyebrow">Account security</p><h2>Change password</h2>
            <p class="form-intro">Choose a password with at least 10 characters.</p>
            <?php if ($passwordErrors !== []): ?><div class="form-errors" role="alert"><ul><?php foreach ($passwordErrors as $error): ?><li><?= h($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
            <form method="post" action="profile.php" class="form-stack">
                <?= csrf_field() ?><input type="hidden" name="action" value="password">
                <label>Current password<input name="current_password" type="password" autocomplete="current-password" required></label>
                <label>New password<input name="new_password" type="password" minlength="10" autocomplete="new-password" required></label>
                <label>Confirm new password<input name="confirm_password" type="password" minlength="10" autocomplete="new-password" required></label>
                <button class="button button-dark button-wide" type="submit">Update password</button>
            </form>
        </section>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
