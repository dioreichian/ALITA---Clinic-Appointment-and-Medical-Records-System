<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

/** @var DoctorUser $currentUser */
$currentUser = AccessGuard::requireRole(['Doctor']);
$doctorId = $currentUser->getDoctorId();
$today = date('Y-m-d');

// Handle POST: Save Consultation Notes OR Update Medical Profile
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $redirApptId = (int) ($_POST['appointment_id'] ?? 0);
    try {
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'save_consultation') {
            $apptId    = (int) ($_POST['appointment_id'] ?? 0);
            $complaint = (string) ($_POST['complaint'] ?? '');
            $diagnosis = (string) ($_POST['diagnosis'] ?? '');
            $treatment = (string) ($_POST['treatment'] ?? '');
            $followUp  = trim((string) ($_POST['follow_up_date'] ?? ''));

            Consultation::saveForAppointment($currentUser, $apptId, $complaint, $diagnosis, $treatment, $followUp);
            flash('success', 'Consultation notes saved and visit marked Completed (BR-04).');
        } elseif ($action === 'save_profile') {
            $patientId  = (int) ($_POST['patient_id'] ?? 0);
            $bloodType  = (string) ($_POST['blood_type'] ?? '');
            $allergies  = (string) ($_POST['allergies'] ?? '');
            $conditions = (string) ($_POST['conditions'] ?? '');

            MedicalProfile::saveForPatient($currentUser, $patientId, $bloodType, $allergies, $conditions);
            flash('success', 'Patient medical profile updated (previous version archived in history).');
        }
    } catch (Throwable $e) {
        flash('danger', safeErrorMessage($e));
    }
    header('Location: ' . BASE_URL . '/pages/consult.php' . ($redirApptId > 0 ? '?appointment_id=' . $redirApptId : ''));
    exit;
}

// Fetch Doctor's today appointments separated into Waiting (Arrived, ordered by arrived_at) & Expected/Completed
$todaysAppts = Appointment::getByDate($today, $doctorId);
$waitingList = array_values(array_filter($todaysAppts, static fn(array $a): bool => $a['status'] === 'Arrived'));
usort($waitingList, static fn(array $x, array $y): int => strcmp((string) ($x['arrived_at'] ?? ''), (string) ($y['arrived_at'] ?? '')));

$otherTodayList = array_values(array_filter($todaysAppts, static fn(array $a): bool => in_array($a['status'], ['Booked', 'Completed'], true)));

// Determine active selected appointment
$selectedApptId = (int) ($_GET['appointment_id'] ?? 0);
if ($selectedApptId === 0) {
    if (!empty($waitingList)) {
        $selectedApptId = (int) $waitingList[0]['appointment_id'];
    } elseif (!empty($otherTodayList)) {
        $selectedApptId = (int) $otherTodayList[0]['appointment_id'];
    }
}

$selectedAppt = $selectedApptId > 0 ? Appointment::findById($selectedApptId) : null;
if ($selectedAppt && (int) $selectedAppt['doctor_id'] !== $doctorId) {
    $selectedAppt = null;
}

$consultation   = $selectedAppt ? Consultation::findByAppointment((int) $selectedAppt['appointment_id']) : null;
$medProfile     = $selectedAppt ? MedicalProfile::getForPatient($currentUser, (int) $selectedAppt['patient_id']) : null;
$pastVisits     = $selectedAppt ? Consultation::getPatientPastVisits($currentUser, (int) $selectedAppt['patient_id']) : [];
$consultHistory = ($consultation && !empty($consultation['consultation_id']))
    ? Consultation::getHistoryVersions((int) $consultation['consultation_id'])
    : [];
$profileHistory = ($medProfile && !empty($medProfile['profile_id']))
    ? MedicalProfile::getHistoryVersions((int) $medProfile['profile_id'])
    : [];

$syncSig = md5(json_encode($todaysAppts));

$pageTitle = 'Consultation';
$activePage = 'consult';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<header class="ph" id="dashboardAlerts">
  <div>
    <h1>Consultation</h1>
    <p class="sub mb-0">
      <?= e($currentUser->getDisplayName()) ?> · <?= e(date('l, M j, Y')) ?>
      <span class="badge rounded-pill text-bg-success bg-opacity-10 text-success ms-2" id="liveSyncBadge" data-signature="<?= e($syncSig) ?>">
        <i class="bi bi-broadcast"></i> Live Queue
      </span>
    </p>
  </div>
  <a class="btn-lc red" href="<?= e(BASE_URL) ?>/pages/schedule.php">
    <i class="bi bi-slash-circle"></i> Mark Unavailable Today
  </a>
</header>

<div class="bento">
  <!-- Left Column: Waiting List (Arrived) + Expected / Completed -->
  <div class="glass pad">
    <h2 style="margin-bottom: 10px;">Waiting List (<?= count($waitingList) ?>)</h2>
    <div class="list mb-3">
      <?php if (empty($waitingList)): ?>
        <p class="sub small mb-2">No patients waiting in the lobby right now.</p>
      <?php else: ?>
        <?php foreach ($waitingList as $w):
          $wid = (int) $w['appointment_id'];
        ?>
          <a href="?appointment_id=<?= $wid ?>" class="<?= $selectedApptId === $wid ? 'on' : '' ?>">
            <span class="av" style="--c:var(--arrived)">
              <?= e(mb_strtoupper(mb_substr($w['patient_name'], 0, 2))) ?>
            </span>
            <div class="flex-grow-1">
              <b class="d-block"><?= e($w['patient_name']) ?></b>
              <small><?= e(formatTime12($w['start_time'])) ?> · <?= e($w['service_name']) ?></small>
            </div>
          </a>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>

    <h2 style="margin: 14px 0 8px;">Expected &amp; Completed</h2>
    <div class="list">
      <?php if (empty($otherTodayList)): ?>
        <p class="sub small mb-0">No other appointments scheduled today.</p>
      <?php else: ?>
        <?php foreach ($otherTodayList as $o):
          $oid = (int) $o['appointment_id'];
          $badgeColor = $o['status'] === 'Completed' ? 'var(--completed)' : 'var(--booked)';
        ?>
          <a href="?appointment_id=<?= $oid ?>" class="<?= $selectedApptId === $oid ? 'on' : '' ?>">
            <span class="av" style="--c:<?= $badgeColor ?>">
              <?= e(mb_strtoupper(mb_substr($o['patient_name'], 0, 2))) ?>
            </span>
            <div class="flex-grow-1">
              <b class="d-block"><?= e($o['patient_name']) ?></b>
              <small><?= e(formatTime12($o['start_time'])) ?> · <?= e($o['status']) ?></small>
            </div>
          </a>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>

  <!-- Right Column (s3): Consultation Form, Lasting Medical Profile, and Past Visits -->
  <div class="s3 d-flex flex-column gap-3">
    <?php if (!$selectedAppt): ?>
      <div class="glass pad text-center py-5">
        <h2>No Patient Selected</h2>
        <p class="sub mb-0">Select a patient from your Waiting List or Expected schedule on the left.</p>
      </div>
    <?php else:
      $aid = (int) $selectedAppt['appointment_id'];
      $pid = (int) $selectedAppt['patient_id'];
      $age = (int) date_diff(date_create($selectedAppt['patient_birth_date']), date_create('today'))->y;
    ?>
      <!-- Consultation Form Card -->
      <div class="glass pad">
        <div class="ph" style="margin: 0 0 10px;">
          <div>
            <h2><?= e($selectedAppt['patient_name']) ?> <small>(<?= $age ?> yrs · PT-<?= sprintf('%04d', $pid) ?>)</small></h2>
            <small>
              <?= e($selectedAppt['service_name']) ?> · <?= e(formatTime12($selectedAppt['start_time'])) ?>
              <?php if (!empty($selectedAppt['notes'])): ?>
                · Staff note: <em><?= e($selectedAppt['notes']) ?></em>
              <?php endif; ?>
            </small>
          </div>
          <div class="d-flex gap-2 align-items-center">
            <a class="btn-lc sm ghost" href="<?= e(BASE_URL) ?>/pages/medical_records.php?patient_id=<?= $pid ?>">
              <i class="bi bi-journal-medical"></i> Full History
            </a>
            <?= renderPill($selectedAppt['status']) ?>
            <?php if (!empty($consultHistory)): ?>
              <button type="button" class="btn-lc sm ghost" data-bs-toggle="modal" data-bs-target="#consultHistoryModal">
                <i class="bi bi-clock-history"></i> History (<?= count($consultHistory) ?>)
              </button>
            <?php endif; ?>
          </div>
        </div>

        <form method="post">
          
          <input type="hidden" name="action" value="save_consultation">
          <input type="hidden" name="appointment_id" value="<?= $aid ?>">

          <label class="lc-label" for="complaintField">Complaint / Reason for Visit</label>
          <textarea class="lc-textarea" id="complaintField" name="complaint" placeholder="Patient symptoms, duration, and chief complaint..."><?= e($consultation['complaint'] ?? ($selectedAppt['notes'] ?? '')) ?></textarea>

          <label class="lc-label" for="diagnosisField">Diagnosis</label>
          <textarea class="lc-textarea" id="diagnosisField" name="diagnosis" placeholder="Clinical assessment and diagnosis..."><?= e($consultation['diagnosis'] ?? '') ?></textarea>

          <label class="lc-label" for="treatmentField">Treatment / Prescription</label>
          <textarea class="lc-textarea" id="treatmentField" name="treatment" placeholder="Medications, dosage, instructions, or procedures..."><?= e($consultation['treatment'] ?? '') ?></textarea>

          <label class="lc-label" for="followUpField">Follow-up Date (Optional — Staff sees return date only, never medical text)</label>
          <input class="lc-input" type="date" id="followUpField" name="follow_up_date" style="max-width: 220px;" min="<?= e($today) ?>" value="<?= e($consultation['follow_up_date'] ?? '') ?>">

          <div class="d-flex justify-content-end mt-3">
            <button type="submit" class="btn-lc dark">
              <i class="bi bi-check2-circle"></i> Save &amp; Mark Completed
            </button>
          </div>
        </form>
      </div>

      <!-- Lasting Medical Profile Card  -->
      <div class="glass pad">
        <div class="d-flex justify-content-between align-items-center mb-2">
          <h2>Medical Profile (Lasting Record)</h2>
          <?php if (!empty($profileHistory)): ?>
            <button type="button" class="btn-lc sm ghost" data-bs-toggle="modal" data-bs-target="#profileHistoryModal">
              <i class="bi bi-clock-history"></i> Profile History (<?= count($profileHistory) ?>)
            </button>
          <?php endif; ?>
        </div>

        <form method="post">
          
          <input type="hidden" name="action" value="save_profile">
          <input type="hidden" name="appointment_id" value="<?= $aid ?>">
          <input type="hidden" name="patient_id" value="<?= $pid ?>">

          <div class="row g-2">
            <div class="col-md-3">
              <label class="lc-label">Blood Type</label>
              <select class="lc-select" name="blood_type">
                <option value="">Unknown</option>
                <?php foreach (['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] as $bt): ?>
                  <option value="<?= $bt ?>" <?= ($medProfile['blood_type'] ?? '') === $bt ? 'selected' : '' ?>><?= $bt ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-4">
              <label class="lc-label">Allergies</label>
              <input class="lc-input" type="text" name="allergies" value="<?= e($medProfile['allergies'] ?? '') ?>" placeholder="e.g., Penicillin, Peanuts">
            </div>
            <div class="col-md-5">
              <label class="lc-label">Chronic Conditions</label>
              <input class="lc-input" type="text" name="conditions" value="<?= e($medProfile['conditions'] ?? '') ?>" placeholder="e.g., Asthma, Hypertension">
            </div>
          </div>

          <div class="d-flex justify-content-end mt-3">
            <button type="submit" class="btn-lc ghost">Update Medical Profile</button>
          </div>
        </form>
      </div>

      <!-- Earlier Visits Across Clinic Doctors (Read-Only) -->
      <div class="glass pad">
        <h2 style="margin-bottom: 10px;">Earlier Consultations (All Clinic Doctors · Read-Only)</h2>
        <?php if (empty($pastVisits)): ?>
          <p class="sub small mb-0">No prior consultations recorded for this patient.</p>
        <?php else: ?>
          <div class="tw">
            <table class="tbl">
              <thead>
                <tr>
                  <th>Date</th>
                  <th>Doctor</th>
                  <th>Complaint</th>
                  <th>Diagnosis</th>
                  <th>Treatment</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($pastVisits as $pv): ?>
                  <tr>
                    <td><?= e(formatDateHuman($pv['appt_date'])) ?></td>
                    <td><b><?= e($pv['doctor_name']) ?></b></td>
                    <td style="white-space: normal; min-width: 160px;"><?= e($pv['complaint'] ?? '—') ?></td>
                    <td style="white-space: normal; min-width: 160px;"><?= e($pv['diagnosis'] ?? '—') ?></td>
                    <td style="white-space: normal; min-width: 160px;"><?= e($pv['treatment'] ?? '—') ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<!-- Consultation Edit History Modal  -->
<div class="modal fade" id="consultHistoryModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content glass-modal">
      <div class="modal-header">
        <h5 class="modal-title">Consultation Previous Versions (BR-34)</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <?php foreach ($consultHistory as $h):
          $old = json_decode($h['old_values'], true) ?: [];
        ?>
          <div class="p-3 mb-2 rounded-3 border" style="border-color: var(--line) !important;">
            <div class="d-flex justify-content-between small mb-1">
              <b>Edited by <?= e($h['editor_name']) ?></b>
              <span class="sub"><?= e(date('M j, Y g:i A', strtotime($h['changed_at']))) ?></span>
            </div>
            <div class="small">
              <div><strong>Complaint:</strong> <?= e($old['complaint'] ?? '—') ?></div>
              <div><strong>Diagnosis:</strong> <?= e($old['diagnosis'] ?? '—') ?></div>
              <div><strong>Treatment:</strong> <?= e($old['treatment'] ?? '—') ?></div>
              <div><strong>Follow-up:</strong> <?= e($old['follow_up_date'] ?? '—') ?></div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<!-- Profile Edit History Modal  -->
<div class="modal fade" id="profileHistoryModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content glass-modal">
      <div class="modal-header">
        <h5 class="modal-title">Medical Profile Previous Versions (BR-34)</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <?php foreach ($profileHistory as $h):
          $old = json_decode($h['old_values'], true) ?: [];
        ?>
          <div class="p-3 mb-2 rounded-3 border" style="border-color: var(--line) !important;">
            <div class="d-flex justify-content-between small mb-1">
              <b>Edited by <?= e($h['editor_name']) ?></b>
              <span class="sub"><?= e(date('M j, Y g:i A', strtotime($h['changed_at']))) ?></span>
            </div>
            <div class="small">
              <div><strong>Blood Type:</strong> <?= e($old['blood_type'] ?? '—') ?></div>
              <div><strong>Allergies:</strong> <?= e($old['allergies'] ?? '—') ?></div>
              <div><strong>Conditions:</strong> <?= e($old['conditions'] ?? '—') ?></div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
