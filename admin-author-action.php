<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$admin = require_admin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('admin-authors.php');
}
verify_csrf();

$userId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
$action = (string) ($_POST['action'] ?? '');
$validActions = ['set_role', 'set_active', 'delete'];
if (!$userId || !in_array($action, $validActions, true)) {
    flash('error', 'That account action is invalid. Please try again.');
    redirect('admin-authors.php');
}
if ($userId === $admin['id']) {
    flash('error', 'You cannot change or delete your own administrator account here.');
    redirect('admin-authors.php');
}

$allowedRoles = ['super_admin', 'editor', 'author', 'reader'];
$newRole = (string) ($_POST['role'] ?? '');
$newActive = filter_var($_POST['is_active'] ?? null, FILTER_VALIDATE_INT);
if ($action === 'set_role' && !in_array($newRole, $allowedRoles, true)) {
    flash('error', 'Select a valid account role.');
    redirect('admin-authors.php');
}
if ($action === 'set_active' && !in_array($newActive, [0, 1], true)) {
    flash('error', 'Select a valid account status.');
    redirect('admin-authors.php');
}

$pdo = db();
$pdo->beginTransaction();
try {
    $superAdmins = $pdo->query("SELECT id FROM authors WHERE role = 'super_admin' AND is_active = 1 FOR UPDATE")->fetchAll();
    $find = $pdo->prepare('SELECT id, name, role, is_active FROM authors WHERE id = :id FOR UPDATE');
    $find->execute(['id' => $userId]);
    $target = $find->fetch();

    if (!$target) {
        $pdo->rollBack();
        flash('error', 'That user account no longer exists.');
        redirect('admin-authors.php');
    }

    $removesActiveSuperAdmin = $target['role'] === 'super_admin'
        && (bool) $target['is_active']
        && (($action === 'set_role' && $newRole !== 'super_admin')
            || ($action === 'set_active' && $newActive === 0)
            || $action === 'delete');
    if ($removesActiveSuperAdmin && count($superAdmins) <= 1) {
        $pdo->rollBack();
        flash('error', 'The last active super administrator cannot be removed or deactivated.');
        redirect('admin-authors.php');
    }

    if ($action === 'set_role') {
        $update = $pdo->prepare('UPDATE authors SET role = :role WHERE id = :id');
        $update->execute(['role' => $newRole, 'id' => $userId]);
        notify_user(
            $pdo,
            (int) $target['id'],
            'account_role_changed',
            'Your account access role was changed to ' . ucwords(str_replace('_', ' ', $newRole)) . '.',
            'profile.php'
        );
        log_activity($pdo, (int) $admin['id'], 'user_role_changed', 'user', $userId, ['role' => $newRole]);
        $pdo->commit();
        flash('success', 'The user role has been updated.');
    } elseif ($action === 'set_active') {
        $update = $pdo->prepare('UPDATE authors SET is_active = :is_active WHERE id = :id');
        $update->execute(['is_active' => $newActive, 'id' => $userId]);
        if ($newActive === 1) {
            notify_user($pdo, (int) $target['id'], 'account_activated', 'Your account has been activated.', 'dashboard.php');
        }
        log_activity($pdo, (int) $admin['id'], 'user_status_changed', 'user', $userId, ['is_active' => $newActive]);
        $pdo->commit();
        flash('success', $newActive === 1 ? 'The user account has been activated.' : 'The user account has been deactivated.');
    } else {
        $delete = $pdo->prepare('DELETE FROM authors WHERE id = :id');
        $delete->execute(['id' => $userId]);
        log_activity($pdo, (int) $admin['id'], 'user_deleted', 'user', $userId, ['name' => $target['name']]);
        $pdo->commit();
        flash('success', 'The account and its stories have been deleted.');
    }
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $exception;
}

redirect('admin-authors.php');
