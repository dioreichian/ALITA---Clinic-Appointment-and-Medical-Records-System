<?php
declare(strict_types=1);
/** @var User $currentUser */
/** @var string $activePage */
$activePage = $activePage ?? '';

$role = $currentUser->getRole();
$homeUrl = AccessGuard::getHomeUrl($currentUser);

$navItems = match ($role) {
    'Admin' => [
        ['key' => 'admin_dashboard', 'label' => 'Overview',   'icon' => 'bi-grid-1x2',     'href' => BASE_URL . '/pages/admin_dashboard.php'],
        ['key' => 'accounts',  'label' => 'Accounts',  'icon' => 'bi-key',          'href' => BASE_URL . '/pages/accounts.php'],
        ['key' => 'audit_log', 'label' => 'Audit Log', 'icon' => 'bi-journal-text', 'href' => BASE_URL . '/pages/audit_log.php'],
    ],
    'Doctor' => [
        ['key' => 'consult',        'label' => 'Today’s Patients', 'icon' => 'bi-clock-history', 'href' => BASE_URL . '/pages/consult.php'],
        ['key' => 'medical_records', 'label' => 'Patient Records',  'icon' => 'bi-journal-medical', 'href' => BASE_URL . '/pages/medical_records.php'],
        ['key' => 'schedule',       'label' => 'My Schedule',      'icon' => 'bi-calendar3',     'href' => BASE_URL . '/pages/schedule.php'],
    ],
    default => [
        ['key' => 'dashboard', 'label' => 'Dashboard',    'icon' => 'bi-house-door',      'href' => BASE_URL . '/pages/dashboard.php'],
        ['key' => 'schedule',  'label' => 'Day Schedule', 'icon' => 'bi-calendar3',       'href' => BASE_URL . '/pages/schedule.php'],
        ['key' => 'book',      'label' => 'Appointments', 'icon' => 'bi-calendar-plus',   'href' => BASE_URL . '/pages/book.php'],
        ['key' => 'patients',  'label' => 'Patients',     'icon' => 'bi-people',          'href' => BASE_URL . '/pages/patients.php'],
        ['key' => 'doctors',   'label' => 'Doctors',      'icon' => 'bi-heart-pulse',     'href' => BASE_URL . '/pages/doctors.php?tab=doctors'],
        ['key' => 'schedules', 'label' => 'Schedules',    'icon' => 'bi-clock',           'href' => BASE_URL . '/pages/doctors.php?tab=schedules'],
        ['key' => 'services',  'label' => 'Services',     'icon' => 'bi-tag',             'href' => BASE_URL . '/pages/doctors.php?tab=services'],
        ['key' => 'receipts',  'label' => 'Receipts',     'icon' => 'bi-receipt',         'href' => BASE_URL . '/pages/receipts.php'],
    ],
};

if ($currentUser instanceof StaffUser && $currentUser->canViewAllMedicalRecords()) {
    $navItems[] = [
        'key' => 'medical_records',
        'label' => 'Patient Records',
        'icon' => 'bi-journal-medical',
        'href' => BASE_URL . '/pages/medical_records.php',
    ];
}
?>
<div class="app glass">
  <!-- Desktop / Tablet Sidebar -->
  <aside class="app-sidebar">
    <a class="logo brand" href="<?= e($homeUrl) ?>" aria-label="<?= e(APP_NAME) ?> home">
      <?= alitaBrandMark() ?>
      <span class="brand-wordmark">ALITA<span class="brand-tagline">Clinic Management</span></span>
    </a>
    <nav class="side-nav" aria-label="Primary Navigation">
      <?php foreach ($navItems as $item): ?>
        <a href="<?= e($item['href']) ?>" class="<?= $activePage === $item['key'] ? 'on' : '' ?>" title="<?= e($item['label']) ?>">
          <i class="bi <?= e($item['icon']) ?> fs-5"></i>
          <span class="nav-label"><?= e($item['label']) ?></span>
        </a>
      <?php endforeach; ?>
    </nav>
    <div class="me">
      <div class="row-user">
        <span class="av" style="--c:var(--accent)"><?= e($currentUser->getInitials()) ?></span>
        <div class="user-meta text-truncate">
          <strong class="d-block text-truncate"><?= e($currentUser->getDisplayName()) ?></strong>
          <small><?= e($role) ?></small>
        </div>
      </div>
      <div class="me-links">
        <a href="<?= e(BASE_URL) ?>/change_password.php" title="Change Password">
          <i class="bi bi-shield-lock"></i><span>Password</span>
        </a>
        <a href="<?= e(BASE_URL) ?>/logout.php" class="logout-link" title="Log Out">
          <i class="bi bi-box-arrow-right"></i><span>Log Out</span>
        </a>
      </div>
    </div>
  </aside>

  <!-- Mobile Offcanvas Drawer -->
  <div class="offcanvas offcanvas-start glass-modal" tabindex="-1" id="mobileNavDrawer" aria-labelledby="mobileNavLabel">
    <div class="offcanvas-header">
      <a class="logo brand offcanvas-title p-0" href="<?= e($homeUrl) ?>" id="mobileNavLabel" aria-label="<?= e(APP_NAME) ?> home">
        <?= alitaBrandMark() ?>
        <span class="brand-wordmark">ALITA<span class="brand-tagline">CARE, CONNECTED</span></span>
      </a>
      <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="offcanvas-body d-flex flex-column">
      <nav class="side-nav mb-4">
        <?php foreach ($navItems as $item): ?>
          <a href="<?= e($item['href']) ?>" class="<?= $activePage === $item['key'] ? 'on' : '' ?>">
            <i class="bi <?= e($item['icon']) ?> fs-5"></i>
            <span><?= e($item['label']) ?></span>
          </a>
        <?php endforeach; ?>
      </nav>
      <div class="me mt-auto">
        <div class="row-user">
          <span class="av" style="--c:var(--accent)"><?= e($currentUser->getInitials()) ?></span>
          <div>
            <strong><?= e($currentUser->getDisplayName()) ?></strong>
            <small><?= e($role) ?></small>
          </div>
        </div>
        <div class="me-links">
          <a href="<?= e(BASE_URL) ?>/change_password.php"><i class="bi bi-shield-lock"></i> Password</a>
          <a href="<?= e(BASE_URL) ?>/logout.php" class="logout-link"><i class="bi bi-box-arrow-right"></i> Log Out</a>
        </div>
      </div>
    </div>
  </div>

  <!-- Right Column: Topbar + Main Scrollable Viewport -->
  <div class="col-main">
    <header class="top">
      <div class="top-leading">
        <button class="ib d-none d-lg-inline-grid" type="button" id="sidebarCollapseBtn" aria-label="Collapse navigation" title="Collapse navigation">
          <i class="bi bi-layout-sidebar-inset"></i>
        </button>
        <button class="ib d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#mobileNavDrawer" aria-label="Open navigation">
          <i class="bi bi-list fs-5"></i>
        </button>
        <span class="page-context"><?= e($pageTitle) ?></span>
      </div>

      <div class="top-actions">
        <a class="ib" href="<?= e($homeUrl) ?>#dashboardAlerts" title="Open workspace alerts" aria-label="Open workspace alerts">
          <i class="bi bi-bell"></i>
        </a>
        <button type="button" class="ib" id="themeToggleBtn" title="Toggle Light / Dark Mode" aria-label="Toggle Light / Dark Mode">
          <i class="bi bi-moon-stars" id="themeToggleIcon"></i>
        </button>
        <div class="dropdown">
          <button type="button" class="profile-trigger" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Open account menu">
            <span class="av"><?= e($currentUser->getInitials()) ?></span>
            <span class="profile-label d-none d-sm-block text-start">
              <strong><?= e($currentUser->getDisplayName()) ?></strong>
              <small><?= e($role) ?></small>
            </span>
            <i class="bi bi-chevron-down small"></i>
          </button>
          <ul class="dropdown-menu dropdown-menu-end profile-menu">
            <li class="px-2 py-1">
              <strong class="d-block"><?= e($currentUser->getDisplayName()) ?></strong>
              <small><?= e($currentUser->getUsername()) ?> · <?= e($role) ?></small>
            </li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item" href="<?= e(BASE_URL) ?>/change_password.php"><i class="bi bi-shield-lock me-2"></i>Account &amp; password</a></li>
            <li><a class="dropdown-item" href="<?= e(BASE_URL) ?>/logout.php"><i class="bi bi-box-arrow-right me-2"></i>Sign out</a></li>
          </ul>
        </div>
      </div>
    </header>

    <main class="app-content">
      <div class="enter">
        <?php
        // Show one-time last-login security notice after sign in 
        if (!empty($_SESSION['prev_login_notice'])):
            $notice = $_SESSION['prev_login_notice'];
            unset($_SESSION['prev_login_notice']);
            $lastLoginStr = $notice['last_login'] ? date('M j, Y g:i A', strtotime($notice['last_login'])) : 'First sign-in';
            $pwdChangeStr = $notice['password_changed_at'] ? date('M j, Y g:i A', strtotime($notice['password_changed_at'])) : 'Not recorded';
        ?>
          <div class="alert alert-info alert-glass alert-dismissible fade show d-flex align-items-center gap-2 mb-3" role="alert">
            <i class="bi bi-info-circle-fill fs-5"></i>
            <div>
              <strong>Security Notice:</strong> Previous login: <strong><?= e($lastLoginStr) ?></strong> · Last password change: <strong><?= e($pwdChangeStr) ?></strong>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
          </div>
        <?php endif; ?>
