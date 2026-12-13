<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

$currentUser = AccessGuard::requireRole(['Admin']);

$q      = trim((string) ($_GET['q'] ?? ''));
$action = trim((string) ($_GET['action'] ?? ''));
$date   = trim((string) ($_GET['date'] ?? ''));

$logs = AuditLog::findByFilter($q, $action, $date, 200);
$distinctActions = AuditLog::getDistinctActions();

$pageTitle = 'Audit Log';
$activePage = 'audit_log';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<header class="ph">
  <div>
    <h1>Audit Log</h1>
    <p class="sub mb-0">Append-only security &amp; activity trail · Medical notes are never logged (FR-40, FR-41, BR-50).</p>
  </div>
</header>

<div class="glass pad">
  <form method="get" class="row g-2 mb-3 align-items-end">
    <div class="col-md-4">
      <label class="lc-label mt-0">Search Details / User / IP</label>
      <input class="lc-input" type="search" name="q" value="<?= e($q) ?>" placeholder="Search keyword...">
    </div>
    <div class="col-md-3">
      <label class="lc-label mt-0">Action</label>
      <select class="lc-select" name="action">
        <option value="">All Actions</option>
        <?php foreach ($distinctActions as $act): ?>
          <option value="<?= e($act) ?>" <?= $action === $act ? 'selected' : '' ?>><?= e($act) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3">
      <label class="lc-label mt-0">Date</label>
      <input class="lc-input" type="date" name="date" value="<?= e($date) ?>">
    </div>
    <div class="col-md-2 d-flex gap-1">
      <button type="submit" class="btn-lc w-100">Filter</button>
      <?php if ($q !== '' || $action !== '' || $date !== ''): ?>
        <a href="<?= e(BASE_URL) ?>/pages/audit_log.php" class="btn-lc ghost">Reset</a>
      <?php endif; ?>
    </div>
  </form>

  <div class="tw">
    <table class="tbl">
      <thead>
        <tr>
          <th>When</th>
          <th>User</th>
          <th>Role</th>
          <th>Action</th>
          <th>Record</th>
          <th>Details</th>
          <th>IP Address</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($logs)): ?>
          <tr><td colspan="7" class="sub text-center py-4">No audit events match your filter.</td></tr>
        <?php else: ?>
          <?php foreach ($logs as $row): ?>
            <tr>
              <td><small><?= e(date('M j, Y g:i:s A', strtotime($row['created_at']))) ?></small></td>
              <td><b><?= e($row['actor_name']) ?></b></td>
              <td><?= e($row['role'] ?? 'System') ?></td>
              <td><span class="pill" data-s="Booked"><?= e($row['action']) ?></span></td>
              <td>
                <small>
                  <?= e($row['record_type'] ?? '—') ?>
                  <?= $row['record_id'] ? '#' . (int) $row['record_id'] : '' ?>
                </small>
              </td>
              <td><?= e($row['details'] ?? '—') ?></td>
              <td><small><?= e($row['ip_address'] ?? '—') ?></small></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
