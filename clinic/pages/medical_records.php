<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

/** @var DoctorUser|StaffUser $currentUser */
$currentUser = AccessGuard::requireRole(['Doctor', 'Staff']);
if ($currentUser instanceof StaffUser && !$currentUser->canViewAllMedicalRecords()) {
    $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Your account is not authorized to view patient medical records.'];
    header('Location: ' . AccessGuard::getHomeUrl($currentUser));
    exit;
}

$searchQuery = trim((string) ($_GET['q'] ?? ''));
$patients = $searchQuery !== '' ? Patient::searchForMedicalRecords($currentUser, $searchQuery) : [];
$selectedPatientId = filter_input(INPUT_GET, 'patient_id', FILTER_VALIDATE_INT);
$selectedPatient = null;
$medicalProfile = null;
$profileHistory = [];
$pastVisits = [];
$recordUnavailable = false;

if ($selectedPatientId !== false && $selectedPatientId !== null && $selectedPatientId > 0) {
    if (AccessGuard::canViewPatientMedicalRecords($currentUser, $selectedPatientId)) {
        $selectedPatient = Patient::findById($selectedPatientId);
    }

    if ($selectedPatient) {
        $medicalProfile = MedicalProfile::getForPatient($currentUser, $selectedPatientId);
        $pastVisits = Consultation::getPatientPastVisits($currentUser, $selectedPatientId);
        if (!empty($medicalProfile['profile_id'])) {
            $profileHistory = MedicalProfile::getHistoryVersions((int) $medicalProfile['profile_id']);
        }
    } else {
        http_response_code(404);
        $recordUnavailable = true;
    }
}

$pageTitle = 'Patient Medical Records';
$activePage = 'medical_records';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<header class="ph">
  <div>
    <h1>Patient Medical Records</h1>
    <p class="sub mb-0">Search patient records you’re authorized to view, including past visits, consultations, diagnoses, and treatment.</p>
  </div>
</header>

<section class="bento">
  <div class="glass pad s4">
    <h2 class="mb-3">Find a Patient</h2>
    <form method="get" class="d-flex gap-2 flex-wrap mb-3">
      <input class="lc-input flex-grow-1" type="search" name="q" value="<?= e($searchQuery) ?>"
             placeholder="Search name, phone, birth date, or patient ID" aria-label="Search patients">
      <button type="submit" class="btn-lc dark">Search</button>
      <?php if ($searchQuery !== ''): ?>
        <a class="btn-lc ghost" href="<?= e(BASE_URL) ?>/pages/medical_records.php">Clear</a>
      <?php endif; ?>
    </form>

    <?php if ($searchQuery === ''): ?>
      <p class="sub small mb-0">Enter a patient’s name, phone number, birth date, or ID to find their record.</p>
    <?php elseif (empty($patients)): ?>
      <p class="sub small mb-0">No patients found in your authorized records.</p>
    <?php else: ?>
      <div class="tw">
        <table class="tbl">
          <thead>
            <tr>
              <th>Patient</th>
              <th>Patient ID</th>
              <th>Last Visit</th>
              <th class="r">Record</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($patients as $patient): ?>
              <tr>
                <td>
                  <strong><?= e($patient->getFullName()) ?></strong><br>
                  <small><?= e($patient->getContactNo()) ?></small>
                </td>
                <td>PT-<?= sprintf('%04d', $patient->getId()) ?></td>
                <td><?= $patient->getLastVisit() ? e(formatDateHuman($patient->getLastVisit())) : '—' ?></td>
                <td class="r">
                  <a class="btn-lc sm ghost" href="<?= e(BASE_URL) ?>/pages/medical_records.php?<?= e(http_build_query(['q' => $searchQuery, 'patient_id' => $patient->getId()])) ?>">
                    View History
                  </a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

  <?php if ($recordUnavailable): ?>
    <div class="glass pad">
      <h2>Record unavailable</h2>
      <p class="sub mb-0">You do not have access to this patient’s medical record.</p>
    </div>
  <?php elseif ($selectedPatient): ?>
    <div class="s4 d-flex flex-column gap-3">
      <div class="glass pad">
        <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
          <div>
            <h2><?= e($selectedPatient->getFullName()) ?></h2>
            <p class="sub mb-0">
              PT-<?= sprintf('%04d', $selectedPatient->getId()) ?>
              · Born <?= e(formatDateHuman($selectedPatient->getBirthDate())) ?>
              · <?= e($selectedPatient->getContactNo()) ?>
            </p>
          </div>
          <a class="btn-lc sm ghost" href="<?= e(BASE_URL) ?>/pages/consult.php">
            <i class="bi bi-arrow-left"></i> Today’s Patients
          </a>
        </div>
      </div>

      <div class="glass pad">
        <h2 class="mb-3">Medical Profile</h2>
        <div class="row g-3">
          <div class="col-sm-4">
            <span class="lbl d-block">Blood Type</span>
            <strong><?= e($medicalProfile['blood_type'] ?: 'Not recorded') ?></strong>
          </div>
          <div class="col-sm-4">
            <span class="lbl d-block">Allergies</span>
            <strong><?= e($medicalProfile['allergies'] ?: 'None recorded') ?></strong>
          </div>
          <div class="col-sm-4">
            <span class="lbl d-block">Chronic Conditions</span>
            <strong><?= e($medicalProfile['conditions'] ?: 'None recorded') ?></strong>
          </div>
        </div>

        <?php if (!empty($profileHistory)): ?>
          <details class="mt-3">
            <summary class="fw-semibold">Previous profile versions (<?= count($profileHistory) ?>)</summary>
            <?php foreach ($profileHistory as $history):
              $old = json_decode($history['old_values'], true) ?: [];
            ?>
              <div class="border-top mt-2 pt-2">
                <div class="d-flex justify-content-between gap-2 flex-wrap small mb-1">
                  <strong>Edited by <?= e($history['editor_name']) ?></strong>
                  <span class="sub"><?= e(date('M j, Y g:i A', strtotime($history['changed_at']))) ?></span>
                </div>
                <p class="small mb-0">
                  Blood type: <?= e($old['blood_type'] ?? '—') ?> ·
                  Allergies: <?= e($old['allergies'] ?? '—') ?> ·
                  Conditions: <?= e($old['conditions'] ?? '—') ?>
                </p>
              </div>
            <?php endforeach; ?>
          </details>
        <?php endif; ?>
      </div>

      <div class="glass pad">
        <h2 class="mb-3">Previous Consultations (<?= count($pastVisits) ?>)</h2>
        <?php if (empty($pastVisits)): ?>
          <p class="sub mb-0">No previous consultations are recorded for this patient.</p>
        <?php else: ?>
          <div class="d-flex flex-column gap-3">
            <?php foreach ($pastVisits as $visit): ?>
              <article class="border rounded-3 p-3" style="border-color: var(--line) !important;">
                <header class="d-flex justify-content-between align-items-start gap-2 flex-wrap mb-2">
                  <div>
                    <strong><?= e(formatDateHuman($visit['appt_date'])) ?> · <?= e(formatTime12($visit['start_time'])) ?></strong>
                    <div class="sub small"><?= e($visit['service_name']) ?> · <?= e($visit['doctor_name']) ?></div>
                  </div>
                  <?php if (!empty($visit['follow_up_date'])): ?>
                    <span class="pill">Follow-up <?= e(formatDateHuman($visit['follow_up_date'])) ?></span>
                  <?php endif; ?>
                </header>
                <dl class="mb-0">
                  <dt>Complaint / Reason for Visit</dt>
                  <dd><?= nl2br(e($visit['complaint'] ?: 'Not recorded')) ?></dd>
                  <dt>Diagnosis</dt>
                  <dd><?= nl2br(e($visit['diagnosis'] ?: 'Not recorded')) ?></dd>
                  <dt>Treatment / Prescription</dt>
                  <dd><?= nl2br(e($visit['treatment'] ?: 'Not recorded')) ?></dd>
                </dl>
              </article>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
