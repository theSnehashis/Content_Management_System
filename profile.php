<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$author = require_auth();
$pdo = db();
$profileErrors = [];
$passwordErrors = [];

$fullStmt = $pdo->prepare('SELECT id, name, slug, email, role, bio, website, avatar_path, social_twitter, social_instagram, email_digest_opt_in, totp_secret, totp_enabled FROM authors WHERE id = ? LIMIT 1');
$fullStmt->execute([$author['id']]);
$account = $fullStmt->fetch() ?: $author;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'profile') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $bio = trim((string) ($_POST['bio'] ?? ''));
        $website = trim((string) ($_POST['website'] ?? ''));
        $twitter = trim((string) ($_POST['social_twitter'] ?? ''));
        $instagram = trim((string) ($_POST['social_instagram'] ?? ''));
        $digest = isset($_POST['email_digest_opt_in']) ? 1 : 0;
        $avatarPath = (string) ($account['avatar_path'] ?? '');

        if ($name === '' || strlen($name) > 100) $profileErrors[] = 'Enter a name between 1 and 100 characters.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) $profileErrors[] = 'Enter a valid email address.';
        if (strlen($bio) > 500) $profileErrors[] = 'Keep your biography under 500 characters.';
        if ($website !== '' && (!filter_var($website, FILTER_VALIDATE_URL) || !in_array(strtolower((string) parse_url($website, PHP_URL_SCHEME)), ['http', 'https'], true) || strlen($website) > 255)) {
            $profileErrors[] = 'Enter a valid website URL beginning with http:// or https://.';
        }

        if (!empty($_FILES['avatar']['tmp_name']) && ($_FILES['avatar']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $file = $_FILES['avatar'];
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file((string) $file['tmp_name']);
            $extMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            if (!isset($extMap[$mime]) || (int) $file['size'] > 2 * 1024 * 1024) {
                $profileErrors[] = 'Avatar must be a JPEG, PNG, or WebP image under 2 MB.';
            } else {
                $dir = __DIR__ . '/uploads/avatars';
                if (!is_dir($dir)) @mkdir($dir, 0755, true);
                $filename = 'avatar-' . $author['id'] . '-' . bin2hex(random_bytes(5)) . '.' . $extMap[$mime];
                $dest = $dir . '/' . $filename;
                if (move_uploaded_file((string) $file['tmp_name'], $dest)) {
                    $opt = optimize_uploaded_image($dest, $dest, 400, 84);
                    $avatarPath = 'uploads/avatars/' . basename((string) $opt['path']);
                }
            }
        }

        if ($profileErrors === []) {
            $check = $pdo->prepare('SELECT id FROM authors WHERE email = :email AND id <> :id LIMIT 1');
            $check->execute(['email' => $email, 'id' => $author['id']]);
            if ($check->fetch()) {
                $profileErrors[] = 'That email address is already associated with another account.';
            } else {
                $slug = !empty($account['slug']) ? (string) $account['slug'] : slugify($name);
                $pdo->prepare(
                    'UPDATE authors SET name = ?, slug = ?, email = ?, bio = ?, website = ?, avatar_path = ?,
                        social_twitter = ?, social_instagram = ?, email_digest_opt_in = ? WHERE id = ?'
                )->execute([$name, $slug, $email, $bio, $website, $avatarPath, $twitter, $instagram, $digest, $author['id']]);
                log_activity($pdo, (int) $author['id'], 'profile_updated', 'user', (int) $author['id']);
                flash('success', 'Your profile has been updated.');
                redirect('profile.php');
            }
        }
    } elseif ($action === 'password') {
        $currentPassword = (string) ($_POST['current_password'] ?? '');
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');
        $statement = $pdo->prepare('SELECT password_hash FROM authors WHERE id = ? LIMIT 1');
        $statement->execute([$author['id']]);
        $passwordHash = (string) $statement->fetchColumn();

        if (!password_verify($currentPassword, $passwordHash)) $passwordErrors[] = 'Your current password is incorrect.';
        if (strlen($newPassword) < 10) $passwordErrors[] = 'Your new password must be at least 10 characters long.';
        if ($newPassword !== $confirmPassword) $passwordErrors[] = 'The new password confirmation does not match.';

        if ($passwordErrors === []) {
            $pdo->prepare('UPDATE authors SET password_hash = ? WHERE id = ?')->execute([password_hash($newPassword, PASSWORD_DEFAULT), $author['id']]);
            $pdo->prepare('DELETE FROM password_resets WHERE author_id = ?')->execute([$author['id']]);
            log_activity($pdo, (int) $author['id'], 'password_changed', 'user', (int) $author['id']);
            session_regenerate_id(true);
            flash('success', 'Your password has been changed.');
            redirect('profile.php');
        }
    } elseif ($action === 'setup_2fa') {
        $secret = totp_generate_secret();
        $pdo->prepare('UPDATE authors SET totp_secret = ?, totp_enabled = 0 WHERE id = ?')->execute([$secret, $author['id']]);
        flash('success', '2FA secret generated. Add it to your authenticator app and enter a 6-digit code to activate.');
        redirect('profile.php');
    } elseif ($action === 'enable_2fa') {
        $code = trim((string) ($_POST['totp_code'] ?? ''));
        if (!empty($account['totp_secret']) && totp_verify((string) $account['totp_secret'], $code)) {
            $pdo->prepare('UPDATE authors SET totp_enabled = 1 WHERE id = ?')->execute([$author['id']]);
            log_activity($pdo, (int) $author['id'], '2fa_enabled', 'user', (int) $author['id']);
            flash('success', 'Two-factor authentication is now enabled.');
        } else {
            flash('error', 'That 6-digit code did not match. Try again.');
        }
        redirect('profile.php');
    } elseif ($action === 'disable_2fa') {
        $pdo->prepare('UPDATE authors SET totp_enabled = 0, totp_secret = NULL WHERE id = ?')->execute([$author['id']]);
        log_activity($pdo, (int) $author['id'], '2fa_disabled', 'user', (int) $author['id']);
        flash('success', 'Two-factor authentication has been disabled.');
        redirect('profile.php');
    } elseif ($action === 'revoke_session') {
        $sid = (int) ($_POST['session_id'] ?? 0);
        $pdo->prepare('DELETE FROM user_sessions WHERE id = ? AND user_id = ?')->execute([$sid, $author['id']]);
        flash('success', 'Session removed.');
        redirect('profile.php');
    }
}

track_current_session((int) $author['id']);
$sessionsStmt = $pdo->prepare('SELECT id, session_hash, user_agent, ip_masked, last_seen_at FROM user_sessions WHERE user_id = ? ORDER BY last_seen_at DESC LIMIT 10');
$sessionsStmt->execute([$author['id']]);
$sessions = $sessionsStmt->fetchAll();
$currentHash = hash('sha256', 'sess:' . session_id());

$pageTitle = 'Your profile';
$activePage = 'profile';
require __DIR__ . '/includes/header.php';
?>
<section class="dashboard profile-page">
    <div class="dashboard-list-heading admin-page-heading">
        <div>
            <p class="eyebrow"><span class="eyebrow-line"></span>Account settings</p>
            <h1>Your profile</h1>
            <p class="dashboard-welcome">Manage your public identity, avatar, 2FA security, and active sessions.</p>
        </div>
        <?php if (!empty($account['slug'])): ?><a class="button button-outline" href="<?= h(author_profile_url((string) $account['slug'])) ?>">View public profile ↗</a><?php endif; ?>
    </div>

    <div class="profile-grid">
        <section class="auth-card">
            <p class="eyebrow">Public details</p><h2>Profile information</h2>
            <div style="display:flex;align-items:center;gap:14px;margin-bottom:16px;">
                <?= avatar_html((string) $account['name'], (string) ($account['avatar_path'] ?? ''), true) ?>
                <small style="color:var(--muted);">Shown on articles and your public author page.</small>
            </div>
            <?php if ($profileErrors !== []): ?><div class="form-errors" role="alert"><ul><?php foreach ($profileErrors as $error): ?><li><?= h($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
            <form method="post" action="profile.php" enctype="multipart/form-data" class="form-stack">
                <?= csrf_field() ?><input type="hidden" name="action" value="profile">
                <label>Profile photo<input name="avatar" type="file" accept="image/jpeg,image/png,image/webp"><small>JPEG, PNG, or WebP · 2 MB max</small></label>
                <label>Name<input name="name" type="text" maxlength="100" value="<?= h((string) $account['name']) ?>" required></label>
                <label>Email address<input name="email" type="email" maxlength="190" value="<?= h((string) $account['email']) ?>" required></label>
                <label>About you<textarea name="bio" rows="4" maxlength="500"><?= h((string) ($account['bio'] ?? '')) ?></textarea></label>
                <label>Website<input name="website" type="url" maxlength="255" value="<?= h((string) ($account['website'] ?? '')) ?>" placeholder="https://example.com"></label>
                <label>X / Twitter handle<input name="social_twitter" maxlength="190" value="<?= h((string) ($account['social_twitter'] ?? '')) ?>" placeholder="@yourhandle"></label>
                <label>Instagram handle<input name="social_instagram" maxlength="190" value="<?= h((string) ($account['social_instagram'] ?? '')) ?>" placeholder="@yourhandle"></label>
                <label class="checkbox-label"><input type="checkbox" name="email_digest_opt_in" value="1" <?= !empty($account['email_digest_opt_in']) ? 'checked' : '' ?>> Receive editorial digest emails</label>
                <button class="button button-dark button-wide" type="submit">Save profile</button>
            </form>
        </section>

        <div style="display:grid;gap:20px;align-content:start;">
            <section class="auth-card">
                <p class="eyebrow">Account security</p><h2>Change password</h2>
                <?php if ($passwordErrors !== []): ?><div class="form-errors" role="alert"><ul><?php foreach ($passwordErrors as $error): ?><li><?= h($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
                <form method="post" action="profile.php" class="form-stack">
                    <?= csrf_field() ?><input type="hidden" name="action" value="password">
                    <label>Current password<input name="current_password" type="password" autocomplete="current-password" required></label>
                    <label>New password<input name="new_password" type="password" minlength="10" autocomplete="new-password" required></label>
                    <label>Confirm new password<input name="confirm_password" type="password" minlength="10" autocomplete="new-password" required></label>
                    <button class="button button-dark button-wide" type="submit">Update password</button>
                </form>
            </section>

            <section class="auth-card">
                <p class="eyebrow">Two-factor authentication</p><h2>TOTP 2FA</h2>
                <?php if (!empty($account['totp_enabled'])): ?>
                    <p><span class="status-pill status-active">Enabled</span> Your account requires a 6-digit authenticator code at sign-in.</p>
                    <form method="post" action="profile.php" onsubmit="return confirm('Disable two-factor authentication?');">
                        <?= csrf_field() ?><input type="hidden" name="action" value="disable_2fa">
                        <button class="button button-outline" type="submit">Disable 2FA</button>
                    </form>
                <?php elseif (!empty($account['totp_secret'])): ?>
                    <p>Add this setup key to Google Authenticator, 1Password, or Authy:</p>
                    <p><code style="user-select:all;font-size:13px;"><?= h((string) $account['totp_secret']) ?></code></p>
                    <p class="field-help" style="word-break:break-all;font-size:11px;"><?= h(totp_provisioning_uri((string) $account['totp_secret'], (string) $account['email'])) ?></p>
                    <form method="post" action="profile.php" class="form-stack">
                        <?= csrf_field() ?><input type="hidden" name="action" value="enable_2fa">
                        <label>Enter 6-digit code<input name="totp_code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required></label>
                        <button class="button button-dark" type="submit">Verify &amp; enable 2FA</button>
                    </form>
                <?php else: ?>
                    <p class="field-help">Protect your account with time-based one-time passwords (RFC 6238).</p>
                    <form method="post" action="profile.php"><?= csrf_field() ?><input type="hidden" name="action" value="setup_2fa"><button class="button button-dark" type="submit">Set up 2FA</button></form>
                <?php endif; ?>
            </section>
        </div>
    </div>

    <section class="taxonomy-panel" style="margin-top:24px;">
        <h2>Active sessions</h2>
        <div class="post-table-wrap">
            <table class="post-table">
                <thead><tr><th>Device / Browser</th><th>IP</th><th>Last active</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($sessions as $s): $isCurrent = hash_equals($currentHash, (string) $s['session_hash']); ?>
                    <tr>
                        <td><?= h(substr((string) $s['user_agent'], 0, 80)) ?><?= $isCurrent ? ' <span class="status-pill status-active">This device</span>' : '' ?></td>
                        <td><code><?= h((string) $s['ip_masked']) ?></code></td>
                        <td class="table-date"><?= h(format_date((string) $s['last_seen_at'])) ?></td>
                        <td><?php if (!$isCurrent): ?><form method="post" action="profile.php"><?= csrf_field() ?><input type="hidden" name="action" value="revoke_session"><input type="hidden" name="session_id" value="<?= (int) $s['id'] ?>"><button class="icon-action delete-action" type="submit">Revoke</button></form><?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
