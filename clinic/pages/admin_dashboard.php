<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

$currentUser = AccessGuard::requireRole(['Admin']);
$db = Database::getInstance();
$today = date('Y-m-d');
$weekStart = date('Y-m-d', strtotime($today . ' -6 days'));

$activePatients = (int) ($db->fetchOne('SELECT COUNT(*) AS total FROM patients WHERE is_active = 1')['total'] ?? 0);
$activeDoctors = (int) ($db->fetchOne('SELECT COUNT(*) AS total FROM doctors WHERE is_active = 1')['total'] ?? 0);
$activeAccounts = (int) ($db->fetchOne('SELECT COUNT(*) AS total FROM users WHERE is_active = 1')['total'] ?? 0);
$appointmentsThisMonth = (int) ($db->fetchOne(
    'SELECT COUNT(*) AS total FROM appointments
     WHERE appt_date >= DATE_FORMAT(CURDATE(), "%Y-%m-01")
       AND appt_date < DATE_ADD(LAST_DAY(CURDATE()), INTERVAL 1 DAY)'
)['total'] ?? 0);
$lockedAccounts = (int) ($db->fetchOne(
    'SELECT COUNT(*) AS total FROM users WHERE is_active = 1 AND locked_until > NOW()'
)['total'] ?? 0);
$todayAuditEvents = (int) ($db->fetchOne(
    'SELECT COUNT(*) AS total FROM audit_log WHERE created_at >= CURDATE()'
)['total'] ?? 0);

$roleCounts = $db->fetchAll(
    'SELECT role, COUNT(*) AS total FROM users WHERE is_active = 1 GROUP BY role ORDER BY role ASC'
);
$trendRows = $db->fetchAll(
    'SELECT appt_date, COUNT(*) AS total FROM appointments
     WHERE appt_date BETWEEN ? AND ? GROUP BY appt_date ORDER BY appt_date ASC',
    [$weekStart, $today]
);
$trendByDate = [];
foreach ($trendRows as $row) {
    $trendByDate[(string) $row['appt_date']] = (int) $row['total'];
}

$trend = [];
for ($offset = 0; $offset < 7; $offset++) {
    $date = date('Y-m-d', strtotime($weekStart . ' +' . $offset . ' days'));
    $trend[] = [
        'date' => $date,
        'label' => date('D', strtotime($date)),
        'total' => $trendByDate[$date] ?? 0,
    ];
}
$maxTrend = max(1, ...array_column($trend, 'total'));

$pageTitle = 'Overview';
$activePage = 'admin_dashboard';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<header class="ph">
  <div>
    <h1>ALITA Overview</h1>
    <p class="sub mb-0">System-wide operational metrics · <?= e(formatDateHuman($today)) ?></p>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <a class="btn-lc ghost" href="<?= e(BASE_URL) ?>/pages/audit_log.php"><i class="bi bi-journal-text"></i> Audit Log</a>
    <a class="btn-lc" href="<?= e(BASE_URL) ?>/pages/accounts.php"><i class="bi bi-people"></i> Manage Accounts</a>
  </div>
</header>

<section class="bento" id="dashboardAlerts" aria-label="Aggregate system overview">
  <article class="glass tile">
    <span class="lbl">Active Patients</span>
    <b class="num" data-n="<?= $activePatients ?>">0</b>
    <small>Registered patient records</small>
  </article>
  <article class="glass tile">
    <span class="lbl">Active Doctors</span>
    <b class="num" data-n="<?= $activeDoctors ?>">0</b>
    <small>Available clinical accounts</small>
  </article>
  <article class="glass tile">
    <span class="lbl">Appointments This Month</span>
    <b class="num" data-n="<?= $appointmentsThisMonth ?>">0</b>
    <small>Aggregate scheduling volume</small>
  </article>
  <article class="glass tile">
    <span class="lbl">Active Accounts</span>
    <b class="num" data-n="<?= $activeAccounts ?>">0</b>
    <small><?= $lockedAccounts ?> currently locked</small>
  </article>

  <article class="glass pad s2">
    <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
      <div>
        <h2>Appointment Trend</h2>
        <p class="sub small mb-0">Appointments per day · last 7 days</p>
      </div>
      <i class="bi bi-calendar2-week fs-5 text-primary" aria-hidden="true"></i>
    </div>
    <div class="admin-chart" role="img" aria-label="Appointments per day for the last seven days">
      <?php foreach ($trend as $day):
        $height = (int) round(($day['total'] / $maxTrend) * 100);
      ?>
        <div class="admin-chart-day" title="<?= e(formatDateHuman($day['date'])) ?>: <?= $day['total'] ?> appointment(s)">
          <strong><?= $day['total'] ?></strong>
          <div class="admin-chart-track"><span style="height: <?= max(4, $height) ?>%;"></span></div>
          <small><?= e($day['label']) ?></small>
        </div>
      <?php endforeach; ?>
    </div>
  </article>

  <article class="glass pad s2">
    <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
      <div>
        <h2>Account Overview</h2>
        <p class="sub small mb-0">Active accounts by role</p>
      </div>
      <i class="bi bi-person-gear fs-5 text-primary" aria-hidden="true"></i>
    </div>
    <?php if (empty($roleCounts)): ?>
      <p class="sub mb-0">No active accounts available.</p>
    <?php else: ?>
      <?php foreach ($roleCounts as $row): ?>
        <div class="sum admin-role-row">
          <strong><?= e($row['role']) ?></strong>
          <span><?= (int) $row['total'] ?></span>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
    <div class="sum admin-role-row">
      <strong>Audit events today</strong>
      <span><?= $todayAuditEvents ?></span>
    </div>
    <a href="<?= e(BASE_URL) ?>/pages/accounts.php" class="btn-lc sm ghost mt-3">Review accounts</a>
  </article>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
