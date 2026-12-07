<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

require_admin();
$rawId = $_GET['id'] ?? null;
if ($rawId !== null && filter_var($rawId, FILTER_VALIDATE_INT) === false) {
    http_response_code(400);
    exit('Invalid user identifier.');
}
$userId = $rawId === null ? null : (int) $rawId;
$user = null;
if ($userId !== null) {
    $find = db()->prepare('SELECT id, name, email, bio, website, role, is_active FROM authors WHERE id = :id LIMIT 1');
    $find->execute(['id' => $userId]);
    $user = $find->fetch();
    if (!$user) {
        http_response_code(404);
        exit('That user account could not be found.');
    }
}

$name = (string) ($user['name'] ?? '');
$email = (string) ($user['email'] ?? '');
$bio = (string) ($user['bio'] ?? '');
$website = (string) ($user['website'] ?? '');
$role = (string) ($user['role'] ?? 'author');
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $bio = trim((string) ($_POST['bio'] ?? ''));
    $website = trim((string) ($_POST['website'] ?? ''));
    $role = (string) ($_POST['role'] ?? 'author');
    $password = (string) ($_POST['password'] ?? '');

    if ($name === '' || strlen($name) > 100) {
        $errors[] = 'Enter a name between 1 and 100 characters.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        $errors[] = 'Enter a valid email address.';
    }
    if (strlen($bio) > 500) {
        $errors[] = 'Keep the biography under 500 characters.';
    }
    if ($website !== '' && (!filter_var($website, FILTER_VALIDATE_URL) || !in_array(strtolower((string) parse_url($website, PHP_URL_SCHEME)), ['http', 'https'], true) || strlen($website) > 255)) {
        $errors[] = 'Enter a valid website URL beginning with http:// or https://.';
    }
    if ($userId === null) {
        if (!in_array($role, ['super_admin', 'editor', 'author', 'reader'], true)) {
            $errors[] = 'Choose a valid user role.';
        }
        if (strlen($password) < 10) {
            $errors[] = 'A new account needs a password of at least 10 characters.';
        }
    }

    if ($errors === []) {
        $duplicate = db()->prepare('SELECT id FROM authors WHERE email = :email AND (:id_is_null = 1 OR id <> :id_to_ignore) LIMIT 1');
        $duplicate->execute([
            'email' => $email,
            'id_is_null' => $userId === null ? 1 : 0,
            'id_to_ignore' => $userId ?? 0,
        ]);
        if ($duplicate->fetch()) {
            $errors[] = 'That email address already belongs to another account.';
        } elseif ($userId === null) {
            $connection = db();
            $connection->beginTransaction();
            try {
                $insert = $connection->prepare(
                    'INSERT INTO authors (name, email, password_hash, role, bio, website, is_active)
                     VALUES (:name, :email, :password_hash, :role, :bio, :website, 1)'
                );
                $insert->execute([
                    'name' => $name,
                    'email' => $email,
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    'role' => $role,
                    'bio' => $bio,
                    'website' => $website,
                ]);
                $newUserId = (int) $connection->lastInsertId();
                notify_user($connection, $newUserId, 'account_created', 'An administrator created your Fieldnotes account.', 'profile.php');
                log_activity($connection, (int) current_author()['id'], 'user_created', 'user', $newUserId, ['role' => $role]);
                $connection->commit();
            } catch (Throwable $exception) {
                if ($connection->inTransaction()) {
                    $connection->rollBack();
                }
                throw $exception;
            }
            flash('success', 'The user account has been created.');
            redirect('admin-authors.php');
        } else {
            $connection = db();
            $connection->beginTransaction();
            try {
                $update = $connection->prepare('UPDATE authors SET name = :name, email = :email, bio = :bio, website = :website WHERE id = :id');
                $update->execute(['name' => $name, 'email' => $email, 'bio' => $bio, 'website' => $website, 'id' => $userId]);
                log_activity($connection, (int) current_author()['id'], 'user_profile_managed', 'user', $userId);
                $connection->commit();
            } catch (Throwable $exception) {
                if ($connection->inTransaction()) {
                    $connection->rollBack();
                }
                throw $exception;
            }
            flash('success', 'The user account has been updated.');
            redirect('admin-authors.php');
        }
    }
}

$pageTitle = $userId === null ? 'Create user' : 'Edit user';
$activePage = 'admin';
require __DIR__ . '/includes/header.php';
?>
<section class="dashboard profile-page">
    <a class="back-link" href="admin-authors.php">← Back to user management</a>
    <div class="dashboard-list-heading admin-page-heading">
        <div><p class="eyebrow"><span class="eyebrow-line"></span>Account administration</p><h1><?= $userId === null ? 'Create a user' : 'Edit user details' ?></h1></div>
    </div>
    <section class="auth-card admin-user-card">
        <?php if ($errors !== []): ?><div class="form-errors" role="alert"><ul><?php foreach ($errors as $error): ?><li><?= h($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
        <form method="post" action="admin-user-edit.php<?= $userId !== null ? '?id=' . $userId : '' ?>" class="form-stack">
            <?= csrf_field() ?>
            <label>Name<input name="name" type="text" maxlength="100" value="<?= h($name) ?>" required></label>
            <label>Email address<input name="email" type="email" maxlength="190" value="<?= h($email) ?>" required></label>
            <label>Biography<textarea name="bio" rows="4" maxlength="500"><?= h($bio) ?></textarea></label>
            <label>Website<input name="website" type="url" maxlength="255" value="<?= h($website) ?>" placeholder="https://example.com"></label>
            <?php if ($userId === null): ?>
                <label>Initial password<input name="password" type="password" minlength="10" autocomplete="new-password" required></label>
                <label>Initial role<select name="role"><?php foreach (['reader', 'author', 'editor', 'super_admin'] as $option): ?><option value="<?= h($option) ?>" <?= $role === $option ? 'selected' : '' ?>><?= h(ucwords(str_replace('_', ' ', $option))) ?></option><?php endforeach; ?></select></label>
            <?php else: ?>
                <p class="field-help">Role and account activation are managed separately in the user list.</p>
            <?php endif; ?>
            <button class="button button-dark button-wide" type="submit"><?= $userId === null ? 'Create account' : 'Save user details' ?></button>
        </form>
    </section>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
