<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

$currentUser = AccessGuard::requireRole(['Staff', 'Doctor']);
$isDoctor = ($currentUser instanceof DoctorUser);

// Handle Doctor Unavailable POST action 
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'cancel_appointment' && !$isDoctor) {
            $appointmentId = (int) ($_POST['appointment_id'] ?? 0);
            $reason = trim((string) ($_POST['cancel_reason'] ?? ''));
            Appointment::cancel($appointmentId, $reason, (int) $currentUser->getId());
            flash('warning', 'Appointment cancelled and any unpaid receipt marked Void.');
        } elseif ($action === 'doctor_unavailable') {
            $targetDocId = $isDoctor ? $currentUser->getDoctorId() : (int) ($_POST['doctor_id'] ?? 0);
            $targetDate  = $isDoctor ? date('Y-m-d') : trim((string) ($_POST['date'] ?? date('Y-m-d')));
            $mode        = (string) ($_POST['mode'] ?? 'whole_day');
            $fromTime    = (string) ($_POST['from_time'] ?? '08:00:00');
            $reason      = trim((string) ($_POST['reason'] ?? 'Doctor Unavailable'));

            $affected = DayOff::blockDoctorUnavailable($currentUser, $targetDocId, $targetDate, $mode, $fromTime, $reason);
            AuditLog::record(
                $currentUser->getId(),
                'DOCTOR_UNAVAILABLE_SET',
                'DayOff',
                $targetDocId,
                sprintf('Marked doctor #%d unavailable on %s (%s). Affected visits: %d', $targetDocId, $targetDate, $mode, count($affected))
            );

            if (!empty($affected)) {
                flash('warning', 'Doctor marked unavailable. ' . count($affected) . ' appointment(s) now appear in Needs Rescheduling!');
            } else {
                flash('success', 'Doctor unavailable time applied.');
            }
        } else {
            throw new InvalidArgumentException('Unknown schedule action.');
        }
    } catch (Throwable $e) {
        flash('danger', safeErrorMessage($e));
    }
    $redirDate = trim((string) ($_POST['date'] ?? date('Y-m-d')));
    $redirectUrl = BASE_URL . '/pages/schedule.php?date=' . urlencode($redirDate);
    if (!$isDoctor && (($_POST['action'] ?? '') === 'cancel_appointment')) {
        $redirectUrl .= '&doctor_id=' . (int) ($_POST['doctor_id'] ?? 0);
    }
    header('Location: ' . $redirectUrl);
    exit;
}

$today = date('Y-m-d');
$selectedDate = trim((string) ($_GET['date'] ?? $today));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
    $selectedDate = $today;
}

// Doctors view their own schedule; Staff can toggle All Doctors or a specific doctor
$filterDocId = $isDoctor ? $currentUser->getDoctorId() : (int) ($_GET['doctor_id'] ?? 0);
$activeDoctors = Doctor::findAll(true);
$gridData = SlotFinder::getDayGrid($selectedDate, $filterDocId > 0 ? $filterDocId : null);
$gridDoctors = $gridData['doctors'];

// Compute previous & next working days (skip Sunday)
$prevTs = strtotime($selectedDate . ' -1 day');
if ((int) date('w', $prevTs) === 0) {
    $prevTs = strtotime('-1 day', $prevTs);
}
$prevDate = date('Y-m-d', $prevTs);

$nextTs = strtotime($selectedDate . ' +1 day');
if ((int) date('w', $nextTs) === 0) {
    $nextTs = strtotime('+1 day', $nextTs);
}
$nextDate = date('Y-m-d', $nextTs);

$pageTitle = $isDoctor ? 'My Schedule' : 'Day Schedule';
$activePage = 'schedule';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<header class="ph">
  <div>
    <h1><?= e($pageTitle) ?></h1>
    <p class="sub mb-0">
      <?= $isDoctor ? 'Your 30-minute appointment slots for the selected date.' : 'Click an open (+) slot to book, or a booked slot to manage it.' ?>
    </p>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <button type="button" class="btn-lc red" data-bs-toggle="modal" data-bs-target="#unavailableModal">
      <i class="bi bi-slash-circle"></i> Doctor Unavailable
    </button>
    <button type="button" class="btn-lc ghost" onclick="window.print()">
      <i class="bi bi-printer"></i> Print
    </button>
  </div>
</header>

<!-- Next Available Results Banner (populated via JS) -->
<div id="nextAvailableResults" class="glass pad mb-3 d-none"></div>

<div class="glass pad">
  <!-- Controls Toolbar -->
  <div class="d-flex gap-2 align-items-center mb-3 flex-wrap no-print">
    <?php if ($prevDate >= $today): ?>
      <a class="ib text-decoration-none" href="?date=<?= e($prevDate) ?>&doctor_id=<?= $filterDocId ?>" title="Previous Day">‹</a>
    <?php else: ?>
      <button type="button" class="ib" disabled>‹</button>
    <?php endif; ?>

    <b style="min-width: 125px; text-align: center;"><?= e(formatDateHuman($selectedDate)) ?></b>

    <a class="ib text-decoration-none" href="?date=<?= e($nextDate) ?>&doctor_id=<?= $filterDocId ?>" title="Next Day">›</a>

    <input type="date" class="lc-input" style="width: auto; height: 36px;" value="<?= e($selectedDate) ?>" min="<?= e($today) ?>"
           onchange="location.href='?date=' + this.value + '&doctor_id=<?= $filterDocId ?>'">

    <?php if (!$isDoctor): ?>
      <div class="seg">
        <a class="<?= $filterDocId === 0 ? 'on' : '' ?>" href="?date=<?= e($selectedDate) ?>&doctor_id=0">All Doctors</a>
        <?php foreach ($activeDoctors as $doc): ?>
          <a class="<?= $filterDocId === $doc->getId() ? 'on' : '' ?>" href="?date=<?= e($selectedDate) ?>&doctor_id=<?= (int) $doc->getId() ?>">
            <?= e($doc->getLastName()) ?>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <span class="flex-grow-1"></span>

    <button type="button" class="btn-lc dark" id="btnNextAvailable" data-doctor-id="<?= $filterDocId ?>" data-date="<?= e($selectedDate) ?>">
      <i class="bi bi-lightning-charge-fill"></i> Next Available
    </button>
  </div>

  <!-- Day Grid Matrix -->
  <div class="tw">
    <div class="sg" style="grid-template-columns: 80px repeat(<?= max(1, count($gridDoctors)) ?>, minmax(150px, 1fr));">
      <i></i>
      <?php foreach ($gridDoctors as $doc): ?>
        <div class="h">
          <?= renderDoctorAvatar((int) $doc->getId(), $doc->getDoctorTitle()) ?>
          <b><?= e($doc->getDoctorTitle()) ?></b>
          <small><?= e($doc->getSpecialty() ?? 'General') ?></small>
        </div>
      <?php endforeach; ?>

      <?php foreach ($gridData['slots'] as $time24 => $cells): ?>
        <div class="t"><?= e(formatTime12($time24)) ?></div>
        <?php foreach ($gridDoctors as $doc):
          $did = (int) $doc->getId();
          $cell = $cells[$did] ?? ['kind' => 'off', 'past' => false];
        ?>
          <?php if ($cell['kind'] === 'open'): ?>
            <?php if ($isDoctor): ?>
              <div class="slot open" style="cursor: default;">Open</div>
            <?php else: ?>
              <a class="slot open"
                 data-doc="<?= $did ?>"
                 data-time="<?= e($time24) ?>"
                 href="<?= e(BASE_URL) ?>/pages/book.php?doctor_id=<?= $did ?>&date=<?= e($selectedDate) ?>&time=<?= urlencode($time24) ?>"
                 title="Book <?= e(formatTime12($time24)) ?> with <?= e($doc->getDoctorTitle()) ?>">+</a>
            <?php endif; ?>

          <?php elseif ($cell['kind'] === 'off'): ?>
            <div class="slot off<?= !empty($cell['past']) ? ' past' : '' ?>">
              <?= !empty($cell['past']) ? '' : e($cell['reason'] ?? 'Off') ?>
            </div>

          <?php else:
            $a = $cell['appointment'];
            $manageUrl = $isDoctor
                ? BASE_URL . '/pages/consult.php?appointment_id=' . (int) $a['appointment_id']
                : BASE_URL . '/pages/dashboard.php';
          ?>
            <?php if (!$isDoctor && in_array($a['status'], ['Booked', 'Arrived'], true)): ?>
              <div class="slot-cell">
                <a class="slot <?= e($cell['kind']) ?>" href="<?= e($manageUrl) ?>" title="<?= e($a['patient_name']) ?> · <?= e($a['service_name']) ?>">
                  <span><?= e($a['status']) ?></span>
                  <small style="color: inherit; opacity: .9;"><?= e($a['patient_name']) ?></small>
                </a>
                <button type="button" class="btn-lc sm slot-cancel"
                        data-bs-toggle="modal" data-bs-target="#cancelScheduledApptModal"
                        data-appointment-id="<?= (int) $a['appointment_id'] ?>"
                        data-patient="<?= e($a['patient_name']) ?>"
                        data-doctor="<?= e($doc->getDoctorTitle()) ?>"
                        data-service="<?= e($a['service_name']) ?>"
                        data-date="<?= e(formatDateHuman($selectedDate)) ?>"
                        data-time="<?= e(formatTime12($time24)) ?>"
                        aria-label="Cancel appointment for <?= e($a['patient_name']) ?>"
                        title="Cancel appointment"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
              </div>
            <?php else: ?>
              <a class="slot <?= e($cell['kind']) ?>" href="<?= e($manageUrl) ?>" title="<?= e($a['patient_name']) ?> · <?= e($a['service_name']) ?>">
                <span><?= e($a['status']) ?></span>
                <small style="color: inherit; opacity: .9;"><?= e($a['patient_name']) ?></small>
              </a>
            <?php endif; ?>
          <?php endif; ?>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="legend">
    <span><i style="background:var(--open)"></i>Open</span>
    <span><i style="background:var(--booked)"></i>Booked</span>
    <span><i style="background:var(--arrived)"></i>Arrived</span>
    <span><i style="background:var(--completed)"></i>Completed</span>
    <span><i style="background:var(--off)"></i>Off / Unavailable</span>
  </div>
</div>

<?php if (!$isDoctor): ?>
<div class="modal fade" id="cancelScheduledApptModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content glass-modal">
      <form method="post">
        
        <input type="hidden" name="action" value="cancel_appointment">
        <input type="hidden" name="appointment_id" id="scheduledCancelApptId">
        <input type="hidden" name="date" value="<?= e($selectedDate) ?>">
        <input type="hidden" name="doctor_id" value="<?= $filterDocId ?>">
        <div class="modal-header">
          <h5 class="modal-title"><i class="bi bi-x-circle text-danger me-2"></i>Cancel Appointment</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <p>Cancel the appointment for <strong id="scheduledCancelPatient"></strong>?</p>
          <dl class="mb-3">
            <dt class="d-inline">Date and time:</dt>
            <dd class="d-inline" id="scheduledCancelDateTime"></dd><br>
            <dt class="d-inline">Doctor:</dt>
            <dd class="d-inline" id="scheduledCancelDoctor"></dd><br>
            <dt class="d-inline">Service:</dt>
            <dd class="d-inline" id="scheduledCancelService"></dd>
          </dl>
          <p class="sub small">The appointment slot will reopen, and any unpaid receipt will be voided.</p>
          <label class="lc-label" for="scheduledCancelReason">Cancellation Reason (Optional)</label>
          <input class="lc-input" type="text" id="scheduledCancelReason" name="cancel_reason" placeholder="e.g., Patient called to cancel">
        </div>
        <div class="modal-footer">
          <button type="button" class="btn-lc ghost" data-bs-dismiss="modal">Keep Booking</button>
          <button type="submit" class="btn-lc red">Confirm Cancellation</button>
        </div>
      </form>
    </div>
  </div>
</div>
<?php endif; ?>

<!-- Doctor Unavailable Modal  -->
<div class="modal fade" id="unavailableModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content glass-modal">
      <form method="post">
        
        <input type="hidden" name="action" value="doctor_unavailable">
        <div class="modal-header">
          <h5 class="modal-title"><i class="bi bi-slash-circle text-danger me-2"></i>Doctor Unavailable (Emergency)</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <p class="sub small">Blocks remaining slots and flags any affected active appointments in <strong>Needs Rescheduling</strong> (BR-22).</p>

          <?php if ($isDoctor): ?>
            <input type="hidden" name="doctor_id" value="<?= $currentUser->getDoctorId() ?>">
            <input type="hidden" name="date" value="<?= e($today) ?>">
            <div class="mb-2">
              <span class="lbl">Doctor:</span> <strong><?= e($currentUser->getDisplayName()) ?></strong> · <span class="lbl">Date:</span> <strong><?= e(formatDateHuman($today)) ?> (Today only)</strong>
            </div>
          <?php else: ?>
            <label class="lc-label">Doctor</label>
            <select class="lc-select" name="doctor_id" required>
              <?php foreach ($activeDoctors as $doc): ?>
                <option value="<?= (int) $doc->getId() ?>" <?= $filterDocId === $doc->getId() ? 'selected' : '' ?>>
                  <?= e($doc->getDoctorTitle()) ?>
                </option>
              <?php endforeach; ?>
            </select>

            <label class="lc-label">Date</label>
            <input class="lc-input" type="date" name="date" value="<?= e($selectedDate) ?>" min="<?= e($today) ?>" required>
          <?php endif; ?>

          <label class="lc-label">Block Coverage</label>
          <select class="lc-select" name="mode" id="unavailModeSelect" onchange="document.getElementById('unavailFromWrap').classList.toggle('d-none', this.value === 'whole_day')">
            <option value="whole_day">Whole Day (00:00 – 23:59)</option>
            <option value="from_time">From a Chosen Hour Onwards</option>
          </select>

          <div id="unavailFromWrap" class="d-none">
            <label class="lc-label">Start Blocking From</label>
            <select class="lc-select" name="from_time">
              <?php foreach (SlotFinder::getTimelineSlots() as $st): ?>
                <option value="<?= e($st) ?>"><?= e(formatTime12($st)) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <label class="lc-label">Reason</label>
          <input class="lc-input" type="text" name="reason" value="Emergency Unavailable" required>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn-lc ghost" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn-lc red">Block Time & Check Appointments</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
  document.getElementById('cancelScheduledApptModal')?.addEventListener('show.bs.modal', function (event) {
    const button = event.relatedTarget;
    if (!button) return;
    document.getElementById('scheduledCancelApptId').value = button.dataset.appointmentId;
    document.getElementById('scheduledCancelPatient').textContent = button.dataset.patient;
    document.getElementById('scheduledCancelDateTime').textContent = `${button.dataset.date} at ${button.dataset.time}`;
    document.getElementById('scheduledCancelDoctor').textContent = button.dataset.doctor;
    document.getElementById('scheduledCancelService').textContent = button.dataset.service;
  });
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
