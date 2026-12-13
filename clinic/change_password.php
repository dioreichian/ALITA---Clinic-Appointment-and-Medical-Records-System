<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$currentUser = AccessGuard::requireLogin(true);
$errorMsg = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $currentPwd = (string) ($_POST['current_password'] ?? '');
        $newPwd     = (string) ($_POST['new_password'] ?? '');
        $confirmPwd = (string) ($_POST['confirm_password'] ?? '');

        $currentUser->changeOwnPassword($currentPwd, $newPwd, $confirmPwd);
        AuditLog::record($currentUser->getId(), 'PASSWORD_CHANGED', 'User', $currentUser->getId(), 'User updated own password');
        flash('success', 'Password updated successfully.');
        header('Location: ' . AccessGuard::getHomeUrl($currentUser));
        exit;
    } catch (Throwable $e) {
        $errorMsg = safeErrorMessage($e);
    }
}

$pageTitle = 'Change Password';
$activePage = '';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<header class="ph">
  <div>
    <h1>Change Password</h1>
    <p class="sub">Minimum <?= MIN_PASSWORD_LENGTH ?> characters required (BR-43).</p>
  </div>
</header>

<?php if ($currentUser->mustChangePassword()): ?>
  <div class="alert alert-warning alert-glass d-flex align-items-center gap-2 mb-3" role="alert">
    <i class="bi bi-shield-exclamation fs-5"></i>
    <div>
      <strong>Action Required (FR-04):</strong> You signed in with a temporary password. You must set a new password before accessing other pages.
    </div>
  </div>
<?php endif; ?>

<?php if ($errorMsg): ?>
  <div class="alert alert-danger alert-glass" role="alert"><?= e($errorMsg) ?></div>
<?php endif; ?>

<div class="glass pad" style="max-width: 480px;">
  <form method="post">
    
    <label class="lc-label" for="cp1">Current / Temporary Password</label>
    <input class="lc-input" type="password" id="cp1" name="current_password" required>

    <label class="lc-label" for="cp2">New Password (at least <?= MIN_PASSWORD_LENGTH ?> characters)</label>
    <input class="lc-input" type="password" id="cp2" name="new_password" minlength="<?= MIN_PASSWORD_LENGTH ?>" required>

    <label class="lc-label" for="cp3">Confirm New Password</label>
    <input class="lc-input" type="password" id="cp3" name="confirm_password" minlength="<?= MIN_PASSWORD_LENGTH ?>" required>

    <div class="d-flex gap-2 mt-4">
      <button type="submit" class="btn-lc">Save New Password</button>
      <?php if (!$currentUser->mustChangePassword()): ?>
        <a href="<?= e(AccessGuard::getHomeUrl($currentUser)) ?>" class="btn-lc ghost">Cancel</a>
      <?php endif; ?>
    </div>
  </form>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
