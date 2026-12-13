<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

$currentUser = AccessGuard::requireRole(['Staff']);
$today = date('Y-m-d');
$weekStart = date('Y-m-d', strtotime($today . ' -' . ((int) date('N') - 1) . ' days'));
$weeklyAppointmentCount = (int) (Database::getInstance()->fetchOne(
    'SELECT COUNT(*) AS total FROM appointments WHERE appt_date BETWEEN ? AND ?',
    [$weekStart, $today]
)['total'] ?? 0);

// Handle POST status transitions (Check-in, Cancel, Mark No-Show, Undo No-Show, Mark Receipt Paid)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $action = (string) ($_POST['action'] ?? '');
        $apptId = (int) ($_POST['appointment_id'] ?? 0);
        $receiptId = (int) ($_POST['receipt_id'] ?? 0);

        switch ($action) {
            case 'checkin':
                Appointment::checkIn($apptId, (int) $currentUser->getId());
                flash('success', 'Patient checked in and added to doctor waiting list.');
                break;
            case 'cancel':
                $reason = trim((string) ($_POST['cancel_reason'] ?? ''));
                Appointment::cancel($apptId, $reason, (int) $currentUser->getId());
                flash('warning', 'Appointment cancelled and receipt marked Void.');
                break;
            case 'noshow':
                Appointment::markNoShow($apptId, (int) $currentUser->getId());
                flash('warning', 'Marked No-Show. Receipt is now Void and the slot is open again.');
                break;
            case 'undo_noshow':
                Appointment::undoNoShow($apptId, (int) $currentUser->getId());
                flash('success', 'No-Show undone. Patient restored to Arrived and receipt set back to Unpaid.');
                break;
            case 'mark_paid':
                Receipt::markPaid($receiptId, (int) $currentUser->getId());
                flash('success', 'Receipt marked Paid.');
                break;
            default:
                throw new InvalidArgumentException('Unknown dashboard action.');
        }
    } catch (Throwable $e) {
        flash('danger', safeErrorMessage($e));
    }
    header('Location: ' . BASE_URL . '/pages/dashboard.php');
    exit;
}

$todaysAppointments = Appointment::getByDate($today);
$pastDueList        = SlotFinder::getPastDueAppointments();
$needsReschedList   = SlotFinder::getNeedsReschedulingAppointments();
$followUpsList      = Consultation::getFollowUpsForStaff();

$completedCount = count(array_filter($todaysAppointments, static fn(array $a): bool => $a['status'] === 'Completed'));
$walkInCount    = count(array_filter($todaysAppointments, static fn(array $a): bool => $a['source'] === 'Walk-in'));
$noShowCount    = count(array_filter($todaysAppointments, static fn(array $a): bool => $a['status'] === 'No-Show'));
$unpaidItems    = array_filter($todaysAppointments, static fn(array $a): bool => $a['payment_status'] === 'Unpaid');
$unpaidCount    = count($unpaidItems);
$unpaidTotal    = array_reduce($unpaidItems, static fn(float $sum, array $a): float => $sum + (float) $a['receipt_fee'], 0.0);

$currentSlot = SlotFinder::getCurrentSlotFloor();
$upNext = array_slice(
    array_values(array_filter($todaysAppointments, static fn(array $a): bool => in_array($a['status'], ['Booked', 'Arrived'], true) && $a['start_time'] >= $currentSlot)),
    0,
    4
);

$calYear  = (int) ($_GET['y'] ?? date('Y'));
$calMonth = (int) ($_GET['m'] ?? date('n'));
$syncSig  = md5(json_encode([$todaysAppointments, $needsReschedList]));

$pageTitle = 'Dashboard';
$activePage = 'dashboard';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<header class="ph">
  <div>
    <h1>Dashboard</h1>
    <p class="sub mb-0">
      <?= e(date('l, M j, Y')) ?>
      <span class="badge rounded-pill text-bg-success bg-opacity-10 text-success ms-2" id="liveSyncBadge" data-signature="<?= e($syncSig) ?>">
        <i class="bi bi-broadcast"></i> Live Sync
      </span>
    </p>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <a class="btn-lc ghost" href="<?= e(BASE_URL) ?>/pages/schedule.php">
      <i class="bi bi-calendar3"></i> Day Grid
    </a>
    <a class="btn-lc dark" href="<?= e(BASE_URL) ?>/pages/book.php?source=Walk-in">
      New Walk-in Booking <i class="bi bi-plus-lg"></i>
    </a>
  </div>
</header>

<div id="dashboardAlerts">
<!-- Bootstrap 5 Dismissible Alerts for Needs Rescheduling & Past-Due  -->
<?php if (!empty($needsReschedList)): ?>
  <div class="alert alert-danger alert-glass alert-dismissible fade show d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3" role="alert">
    <div>
      <i class="bi bi-exclamation-triangle-fill me-1"></i>
      <strong>Needs Rescheduling (<?= count($needsReschedList) ?>):</strong>
      Doctor schedule or emergency unavailability affected active visits. Please call and move them:
      <span class="d-block small mt-1">
        <?php foreach ($needsReschedList as $nr): ?>
          <a class="fw-semibold text-decoration-underline me-3" href="<?= e(BASE_URL) ?>/pages/book.php?reschedule_id=<?= (int) $nr['appointment_id'] ?>">
            <?= e($nr['patient_name']) ?> (<?= e($nr['contact_no']) ?> · <?= e(formatDateHuman($nr['appt_date'])) ?> <?= e(formatTime12($nr['start_time'])) ?> with <?= e($nr['doctor_name']) ?>)
          </a>
        <?php endforeach; ?>
      </span>
    </div>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
  </div>
<?php endif; ?>

<?php if (!empty($pastDueList)): ?>
  <div class="alert alert-warning alert-glass alert-dismissible fade show d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3" role="alert">
    <div>
      <i class="bi bi-clock-fill me-1"></i>
      <strong>Past-Due Appointments (<?= count($pastDueList) ?>):</strong>
      Scheduled time has passed without check-in or completion. Mark No-Show or Cancel so slots don't stay blocked.
    </div>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
  </div>
<?php endif; ?>
</div>

<!-- Bento Grid -->
<section class="bento">
  <div class="glass tile">
    <span class="lbl">Today’s Appointments</span>
    <b class="num" data-n="<?= count($todaysAppointments) ?>">0</b>
    <small><?= $weeklyAppointmentCount ?> this week · <?= $completedCount ?> completed today</small>
  </div>
  <div class="glass tile">
    <span class="lbl">Walk-ins</span>
    <b class="num" data-n="<?= $walkInCount ?>">0</b>
    <small>of <?= count($todaysAppointments) ?> today</small>
  </div>
  <div class="glass tile">
    <span class="lbl">Unpaid Receipts</span>
    <b class="num" data-n="<?= $unpaidCount ?>">0</b>
    <small>₱<?= number_format($unpaidTotal, 2) ?></small>
  </div>
  <div class="glass tile">
    <span class="lbl">No-Shows</span>
    <b class="num" data-n="<?= $noShowCount ?>">0</b>
    <small>today</small>
  </div>

  <!-- Today's Appointments Table -->
  <div class="glass pad s4">
    <div class="ph" style="margin: 0 0 10px;">
      <h2>Today’s Appointments</h2>
      <div class="d-flex gap-2 flex-wrap">
        <span class="pill warn">Past-due <?= count($pastDueList) ?></span>
        <span class="pill" data-s="<?= count($needsReschedList) > 0 ? 'Cancelled' : 'Active' ?>">
          Needs Rescheduling <?= count($needsReschedList) ?>
        </span>
      </div>
    </div>

    <div class="tw">
      <table class="tbl">
        <thead>
          <tr>
            <th>Time</th>
            <th>Patient</th>
            <th>Doctor</th>
            <th>Service</th>
            <th>Status</th>
            <th>Payment</th>
            <th class="r">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($todaysAppointments)): ?>
            <tr>
              <td colspan="7" class="sub text-center py-4">No appointments booked for today yet.</td>
            </tr>
          <?php else: ?>
            <?php foreach ($todaysAppointments as $a):
              $aid = (int) $a['appointment_id'];
              $rid = (int) $a['receipt_id'];
              $isPastDue = ($a['status'] === 'Booked' && $a['start_time'] < $currentSlot);
            ?>
              <tr>
                <td>
                  <strong><?= e(formatTime12($a['start_time'])) ?></strong>
                  <?php if ($isPastDue): ?>
                    <span class="badge text-bg-warning ms-1" title="Time has passed">Due</span>
                  <?php endif; ?>
                </td>
                <td>
                  <strong><?= e($a['patient_name']) ?></strong><br>
                  <small><?= e($a['source']) ?> · <?= e($a['patient_contact']) ?></small>
                </td>
                <td>
                  <div class="d-flex align-items-center gap-2">
                    <?= renderDoctorAvatar((int) $a['doctor_id'], $a['doctor_name']) ?>
                    <span><?= e($a['doctor_name']) ?></span>
                  </div>
                </td>
                <td><?= e($a['service_name']) ?></td>
                <td><?= renderPill($a['status']) ?></td>
                <td><?= renderPill((string) $a['payment_status']) ?></td>
                <td class="r">
                  <div class="acts">
                    <?php if ($a['status'] === 'Booked'): ?>
                      <form method="post" class="d-inline">
                        
                        <input type="hidden" name="action" value="checkin">
                        <input type="hidden" name="appointment_id" value="<?= $aid ?>">
                        <button type="submit" class="btn-lc sm ghost">Check-in</button>
                      </form>
                      <a class="btn-lc sm ghost" href="<?= e(BASE_URL) ?>/pages/book.php?reschedule_id=<?= $aid ?>">Reschedule</a>
                      <?php if ($isPastDue): ?>
                        <form method="post" class="d-inline">
                          
                          <input type="hidden" name="action" value="noshow">
                          <input type="hidden" name="appointment_id" value="<?= $aid ?>">
                          <button type="submit" class="btn-lc sm amb">No-Show</button>
                        </form>
                      <?php endif; ?>
                      <button type="button" class="btn-lc sm red" data-bs-toggle="modal" data-bs-target="#cancelApptModal"
                              data-appt-id="<?= $aid ?>" data-patient="<?= e($a['patient_name']) ?>">
                        Cancel
                      </button>

                    <?php elseif ($a['status'] === 'Arrived'): ?>
                      <span class="sub small align-self-center me-1"><i class="bi bi-hourglass-split"></i> In Waiting List</span>
                      <button type="button" class="btn-lc sm red" data-bs-toggle="modal" data-bs-target="#cancelApptModal"
                              data-appt-id="<?= $aid ?>" data-patient="<?= e($a['patient_name']) ?>">
                        Cancel
                      </button>

                    <?php elseif ($a['status'] === 'Completed' && $a['payment_status'] === 'Unpaid'): ?>
                      <form method="post" class="d-inline">
                        
                        <input type="hidden" name="action" value="mark_paid">
                        <input type="hidden" name="receipt_id" value="<?= $rid ?>">
                        <button type="submit" class="btn-lc sm grn">Mark Paid (₱<?= number_format((float) $a['receipt_fee'], 0) ?>)</button>
                      </form>

                    <?php elseif ($a['status'] === 'No-Show' && $a['appt_date'] === $today): ?>
                      <form method="post" class="d-inline">
                        
                        <input type="hidden" name="action" value="undo_noshow">
                        <input type="hidden" name="appointment_id" value="<?= $aid ?>">
                        <button type="submit" class="btn-lc sm ghost" title="Undo same-day No-Show (BR-07)">Undo No-Show</button>
                      </form>

                    <?php else: ?>
                      <a class="sub small text-decoration-none" href="<?= e(BASE_URL) ?>/pages/receipts.php">Receipt</a>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Mini Calendar Jump to Day Schedule -->
  <div class="glass pad s2">
    <h2 style="margin-bottom: 10px;">Calendar</h2>
    <p class="sub small mb-2">Select any date to view or print its slot grid.</p>
    <?= renderMiniCalendar($today, $calYear, $calMonth, BASE_URL . '/pages/schedule.php?date={date}&y={y}&m={m}') ?>
  </div>

  <!-- Up Next & Follow-ups  -->
  <div class="glass pad s2 d-flex flex-column gap-3">
    <div>
      <h2 style="margin-bottom: 8px;">Up Next</h2>
      <?php if (empty($upNext)): ?>
        <p class="sub mb-0">No remaining scheduled visits today.</p>
      <?php else: ?>
        <?php foreach ($upNext as $nx): ?>
          <div class="sum">
            <div>
              <b><?= e(formatTime12($nx['start_time'])) ?> · <?= e($nx['patient_name']) ?></b>
              <span><?= e($nx['doctor_name']) ?></span>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>

    <div class="pt-2 border-top" style="border-color: var(--line) !important;">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h2>Upcoming Follow-ups</h2>
        <span class="badge rounded-pill text-bg-primary bg-opacity-10 text-primary"><?= count($followUpsList) ?></span>
      </div>
      <?php if (empty($followUpsList)): ?>
        <p class="sub small mb-0">No doctor-scheduled return visits yet.</p>
      <?php else: ?>
        <?php foreach (array_slice($followUpsList, 0, 4) as $fu): ?>
          <div class="sum d-flex justify-content-between align-items-center py-1">
            <div>
              <strong class="d-block"><?= e($fu['patient_name']) ?></strong>
              <small><?= e($fu['contact_no']) ?> · <?= e($fu['doctor_name']) ?> · Due <?= e(formatDateHuman($fu['follow_up_date'])) ?></small>
            </div>
            <a class="btn-lc sm ghost" href="<?= e(BASE_URL) ?>/pages/book.php?patient_id=<?= (int) $fu['patient_id'] ?>&doctor_id=<?= (int) $fu['doctor_id'] ?>&service_id=<?= (int) $fu['service_id'] ?>&date=<?= e($fu['follow_up_date']) ?>">
              Book
            </a>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</section>

<!-- Cancel Appointment Bootstrap Modal  -->
<div class="modal fade" id="cancelApptModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content glass-modal">
      <form method="post">
        
        <input type="hidden" name="action" value="cancel">
        <input type="hidden" name="appointment_id" id="cancelModalApptId" value="">
        <div class="modal-header">
          <h5 class="modal-title"><i class="bi bi-x-circle text-danger me-2"></i>Cancel Appointment</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <p class="mb-2">Cancel appointment for <strong id="cancelModalPatientName"></strong>? The slot will immediately reopen and the receipt will become <strong>Void</strong>.</p>
          <label class="lc-label" for="cancelReasonInput">Cancellation Reason (Optional)</label>
          <input class="lc-input" type="text" id="cancelReasonInput" name="cancel_reason" placeholder="e.g., Patient called to cancel / left before being seen">
        </div>
        <div class="modal-footer">
          <button type="button" class="btn-lc ghost" data-bs-dismiss="modal">Keep Booking</button>
          <button type="submit" class="btn-lc red">Confirm Cancellation</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
  document.getElementById('cancelApptModal')?.addEventListener('show.bs.modal', function (event) {
    const btn = event.relatedTarget;
    if (!btn) return;
    document.getElementById('cancelModalApptId').value = btn.getAttribute('data-appt-id') || '';
    document.getElementById('cancelModalPatientName').textContent = btn.getAttribute('data-patient') || '';
  });
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
