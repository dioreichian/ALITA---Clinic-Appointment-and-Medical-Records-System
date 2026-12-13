<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

// Redirect if already logged in
if ($existingUser = AccessGuard::getCurrentUser()) {
    header('Location: ' . ($existingUser->mustChangePassword() ? BASE_URL . '/change_password.php' : AccessGuard::getHomeUrl($existingUser)));
    exit;
}

$errorMsg = null;
$usernameVal = 'msantos';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usernameVal = trim((string) ($_POST['username'] ?? ''));
    $passwordVal = (string) ($_POST['password'] ?? '');

    try {
        if ($usernameVal === '' || mb_strlen($passwordVal) < MIN_PASSWORD_LENGTH) {
            throw new AuthenticationException('Please enter your username and a password of at least ' . MIN_PASSWORD_LENGTH . ' characters.');
        }
        $user = AccessGuard::login($usernameVal, $passwordVal);
        if ($user->mustChangePassword()) {
            flash('warning', 'Temporary password detected. Please set a new personal password before continuing.');
            header('Location: ' . BASE_URL . '/change_password.php');
        } else {
            flash('success', 'Welcome back, ' . $user->getDisplayName() . '!');
            header('Location: ' . AccessGuard::getHomeUrl($user));
        }
        exit;
    } catch (Throwable $e) {
        $errorMsg = safeErrorMessage($e);
    }
}

$pageTitle = 'Sign in';
require_once __DIR__ . '/includes/header.php';
$flashMsg = consumeFlash();
?>

<div class="position-fixed top-0 end-0 p-3" style="z-index: 20;">
  <button type="button" class="ib" id="themeToggleBtn" title="Toggle Light / Dark Mode" aria-label="Toggle Light / Dark Mode">
    <i class="bi bi-moon-stars" id="themeToggleIcon"></i>
  </button>
</div>

<div class="login">
  <div class="glass enter">
    <div class="login-brand">
      <?= alitaBrandMark() ?>
      <div class="text-start">
        <span class="brand-wordmark">ALITA</span>
        <span class="brand-tagline">CARE, CONNECTED</span>
      </div>
    </div>
    <h1 style="font-size: 28px; font-weight: 600;">Welcome back</h1>
    <p class="sub mb-3">Sign in to <?= e(APP_NAME) ?></p>

    <?php if ($flashMsg): ?>
      <div class="alert alert-<?= e($flashMsg['type']) ?> alert-glass text-start py-2 px-3 small" role="alert">
        <?= e($flashMsg['message']) ?>
      </div>
    <?php endif; ?>

    <?php if ($errorMsg): ?>
      <div class="alert alert-danger alert-glass text-start py-2 px-3 small d-flex align-items-center gap-2" role="alert">
        <i class="bi bi-exclamation-circle-fill"></i>
        <span><?= e($errorMsg) ?></span>
      </div>
    <?php endif; ?>

    <form method="post" action="<?= e(BASE_URL) ?>/index.php" autocomplete="on">
      
      <label class="lc-label" for="u">Username</label>
      <input class="lc-input" id="u" name="username" value="<?= e($usernameVal) ?>" autocomplete="username" required>

      <label class="lc-label" for="p">Password</label>
      <div class="position-relative">
        <input class="lc-input pe-5" id="p" name="password" type="password" value="password1" autocomplete="current-password" minlength="<?= MIN_PASSWORD_LENGTH ?>" required>
        <button type="button" class="eye" id="togglePwdBtn" aria-label="Show password">
          <i class="bi bi-eye"></i>
        </button>
      </div>

      <button type="submit" class="btn-lc w-100 mt-4 mb-3" style="height: 46px;">Sign In</button>
    </form>

    <small class="d-block mb-2">Accounts are created by the clinic Admin.</small>
    <div class="d-flex justify-content-center gap-1 flex-wrap">
      <button type="button" class="btn-lc sm ghost demo-fill" data-user="msantos" title="Staff View">Staff: msantos</button>
      <button type="button" class="btn-lc sm ghost demo-fill" data-user="ereyes" title="Doctor View">Doctor: ereyes</button>
      <button type="button" class="btn-lc sm ghost demo-fill" data-user="admin" title="Admin View">Admin: admin</button>
    </div>
  </div>
</div>

<script>
  document.getElementById('togglePwdBtn')?.addEventListener('click', function () {
    const inp = document.getElementById('p');
    const isPwd = inp.type === 'password';
    inp.type = isPwd ? 'text' : 'password';
    this.innerHTML = isPwd ? '<i class="bi bi-eye-slash"></i>' : '<i class="bi bi-eye"></i>';
  });
  document.querySelectorAll('.demo-fill').forEach(btn => {
    btn.addEventListener('click', () => {
      document.getElementById('u').value = btn.dataset.user;
      document.getElementById('p').value = 'password1';
    });
  });
</script>
<script src="<?= e(BASE_URL) ?>/assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
<script src="<?= e(BASE_URL) ?>/assets/js/app.js"></script>
</body>
</html>
