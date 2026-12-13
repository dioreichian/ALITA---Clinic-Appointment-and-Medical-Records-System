<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php'; 

$currentUser = AccessGuard::requireRole(['Staff']); 
$today = date('Y-m-d');

$rescheduleId = isset($_GET['reschedule_id']) ? (int) $_GET['reschedule_id'] : 0; 
$rescheduleAppt = $rescheduleId > 0 ? Appointment::findById($rescheduleId) : null;
if ($rescheduleId > 0 && !$rescheduleAppt) {
    flash('danger', 'Appointment to reschedule was not found.');
    header('Location: ' . BASE_URL . '/pages/dashboard.php');
    exit;
}

// Handle POST: either quick patient registration or booking/rescheduling submit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $postAction = (string) ($_POST['post_action'] ?? 'book');

        if ($postAction === 'quick_register_patient') {
            $p = new Patient(
                (string) ($_POST['first_name'] ?? ''),
                (string) ($_POST['last_name'] ?? ''),
                (string) ($_POST['contact_no'] ?? ''),
                (string) ($_POST['birth_date'] ?? '')
            );
            $newPid = $p->create();
            AuditLog::record($currentUser->getId(), 'PATIENT_REGISTERED', 'Patient', $newPid, 'Quick-registered patient ' . $p->getFullName());
            flash('success', 'Registered ' . $p->getFullName() . ' and selected for booking.');
            header('Location: ' . BASE_URL . '/pages/book.php?patient_id=' . $newPid);
            exit;
        }

        $editApptId = (int) ($_POST['reschedule_id'] ?? 0);
        if ($editApptId > 0) {
            $newDocId = (int) ($_POST['doctor_id'] ?? 0);
            $newDate  = trim((string) ($_POST['appt_date'] ?? ''));
            $newTime  = trim((string) ($_POST['start_time'] ?? ''));
            Appointment::reschedule($editApptId, $newDocId, $newDate, $newTime, (int) $currentUser->getId());
            flash('success', 'Appointment rescheduled to ' . formatDateHuman($newDate) . ' at ' . formatTime12($newTime) . '.');
            header('Location: ' . BASE_URL . '/pages/dashboard.php');
            exit;
        }

        $patientId = (int) ($_POST['patient_id'] ?? 0);
        $doctorId  = (int) ($_POST['doctor_id'] ?? 0);
        $serviceId = (int) ($_POST['service_id'] ?? 0);
        $apptDate  = trim((string) ($_POST['appt_date'] ?? ''));
        $startTime = trim((string) ($_POST['start_time'] ?? ''));
        $source    = trim((string) ($_POST['source'] ?? 'Walk-in'));
        $notes     = trim((string) ($_POST['notes'] ?? ''));
        $checkInNow = !empty($_POST['immediate_checkin']);

        Appointment::book(
            $patientId,
            $doctorId,
            $serviceId,
            $apptDate,
            $startTime,
            $source,
            (int) $currentUser->getId(),
            $notes,
            $checkInNow
        );

        flash('success', 'Appointment booked for ' . formatDateHuman($apptDate) . ' at ' . formatTime12($startTime) . '.');
        header('Location: ' . BASE_URL . '/pages/dashboard.php');
        exit;
    } catch (Throwable $e) {
        flash('danger', safeErrorMessage($e));
    }
}

$activePatients = Patient::search('', false);
$activeServices = Service::findAll(true);
$activeDoctors  = Doctor::findAll(true);

// Build doctor->services map for client-side filtering
$doctorServicesMap = [];
foreach ($activeDoctors as $doc) {
    $doctorServicesMap[(int) $doc->getId()] = $doc->getServiceIds();
}

// Initial selection defaults
$selPatientId = $rescheduleAppt ? (int) $rescheduleAppt['patient_id'] : (int) ($_GET['patient_id'] ?? ($activePatients[0]?->getId() ?? 0));
$selServiceId = $rescheduleAppt ? (int) $rescheduleAppt['service_id'] : (int) ($_GET['service_id'] ?? ($activeServices[0]?->getId() ?? 0));
$selDoctorId  = $rescheduleAppt ? (int) $rescheduleAppt['doctor_id']  : (int) ($_GET['doctor_id']  ?? ($activeDoctors[0]?->getId() ?? 0));
$selDate      = $rescheduleAppt ? (string) $rescheduleAppt['appt_date'] : trim((string) ($_GET['date'] ?? $today));
if ($selDate < $today || (int) date('w', strtotime($selDate)) === 0) {
    $selDate = (int) date('w', strtotime($today)) === 0 ? date('Y-m-d', strtotime($today . ' +1 day')) : $today;
}
$selTime   = trim((string) ($_GET['time'] ?? ''));
$selSource = trim((string) ($_GET['source'] ?? 'Walk-in'));

$calYear  = (int) ($_GET['y'] ?? date('Y', strtotime($selDate)));
$calMonth = (int) ($_GET['m'] ?? date('n', strtotime($selDate)));

$pageTitle = $rescheduleAppt ? 'Reschedule Appointment' : 'Book Appointment';
$activePage = 'book';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<header class="ph">
  <div>
    <h1><?= e($pageTitle) ?></h1>
    <p class="sub mb-0">
      <?= $rescheduleAppt
          ? 'Moving ' . e($rescheduleAppt['patient_name']) . ' (' . e($rescheduleAppt['service_name']) . ') to a new open slot.'
          : 'Calendly-style 30-minute slot picker · Instant Unpaid receipt generation.' ?>
    </p>
  </div>
  <?php if (!$rescheduleAppt): ?>
    <button type="button" class="btn-lc ghost" data-bs-toggle="modal" data-bs-target="#quickPatientModal">
      <i class="bi bi-person-plus"></i> New Patient
    </button>
  <?php else: ?>
    <a href="<?= e(BASE_URL) ?>/pages/dashboard.php" class="btn-lc ghost">Cancel Reschedule</a>
  <?php endif; ?>
</header>

<!-- 4-Step Progress Bar -->
<div class="steps" id="bookingSteps">
  <span class="step done"><i>1</i>Patient</span>
  <span class="step done"><i>2</i>Service</span>
  <span class="step cur"><i>3</i>Doctor and Time</span>
  <span class="step" id="step4Indicator"><i>4</i>Confirm</span>
</div>

<form method="post" id="bookingForm">
  
  <input type="hidden" name="post_action" value="book">
  <input type="hidden" name="reschedule_id" id="rescheduleIdInput" value="<?= $rescheduleId ?>">
  <input type="hidden" name="service_id" id="selectedServiceInput" value="<?= $selServiceId ?>">
  <input type="hidden" name="doctor_id" id="selectedDoctorInput" value="<?= $selDoctorId ?>">
  <input type="hidden" name="appt_date" id="selectedDateInput" value="<?= e($selDate) ?>">
  <input type="hidden" name="start_time" id="selectedTimeInput" value="<?= e($selTime) ?>">

  <div class="bento">
    <!-- Left Column: Patient, Service & Doctor Picker -->
    <div class="glass pad s2">
      <h2 style="margin-bottom: 10px;">1. Patient and Service</h2>

      <label class="lc-label" for="patientSelect">Patient</label>
      <?php if ($rescheduleAppt): ?>
        <input type="hidden" name="patient_id" value="<?= $selPatientId ?>">
        <input class="lc-input" value="<?= e($rescheduleAppt['patient_name']) ?> (<?= e($rescheduleAppt['patient_contact']) ?>)" disabled>
      <?php else: ?>
        <select class="lc-select" name="patient_id" id="patientSelect" required>
          <?php foreach ($activePatients as $pt): ?>
            <option value="<?= (int) $pt->getId() ?>" <?= $selPatientId === $pt->getId() ? 'selected' : '' ?>>
              <?= e($pt->getDisplayLabel()) ?>
            </option>
          <?php endforeach; ?>
        </select>
      <?php endif; ?>

      <label class="lc-label">Service</label>
      <?php if ($rescheduleAppt): ?>
        <div class="opt sel mb-2">
          <strong><?= e($rescheduleAppt['service_name']) ?></strong>
          <small class="d-block">30 min · ₱<?= number_format((float) $rescheduleAppt['receipt_fee'], 2) ?></small>
        </div>
      <?php else: ?>
        <div class="opts" id="serviceCards">
          <?php foreach ($activeServices as $srv):
            $sid = (int) $srv->getId();
          ?>
            <button type="button"
                    class="opt service-opt <?= $selServiceId === $sid ? 'sel' : '' ?>"
                    data-service-id="<?= $sid ?>"
                    data-service-name="<?= e($srv->getName()) ?>"
                    data-service-price="<?= number_format($srv->getPrice(), 2) ?>">
              <b><?= e($srv->getName()) ?></b><br>
              <small>30 min · ₱<?= number_format($srv->getPrice(), 2) ?></small>
            </button>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <h2 style="margin: 18px 0 10px;">2. Doctor</h2>
      <div class="opts three" id="doctorCards">
        <?php foreach ($activeDoctors as $doc):
          $did = (int) $doc->getId();
        ?>
          <button type="button"
                  class="opt dc doctor-opt <?= $selDoctorId === $did ? 'sel' : '' ?>"
                  data-doctor-id="<?= $did ?>"
                  data-doctor-name="<?= e($doc->getDoctorTitle()) ?>">
            <?= renderDoctorAvatar($did, $doc->getDoctorTitle()) ?>
            <b><?= e($doc->getLastName()) ?></b>
            <small><?= e($doc->getSpecialty() ?? 'General') ?></small>
          </button>
        <?php endforeach; ?>
      </div>

      <?php if (!$rescheduleAppt): ?>
        <div class="row g-2 mt-2">
          <div class="col-sm-6">
            <label class="lc-label" for="sourceSelect">Booking Source</label>
            <select class="lc-select" name="source" id="sourceSelect">
              <option value="Walk-in" <?= $selSource === 'Walk-in' ? 'selected' : '' ?>>Walk-in</option>
              <option value="Phone" <?= $selSource === 'Phone' ? 'selected' : '' ?>>Phone</option>
            </select>
          </div>
          <div class="col-sm-6">
            <label class="lc-label" for="notesInput">Visit Note (Optional)</label>
            <input class="lc-input" type="text" name="notes" id="notesInput" placeholder="e.g., Follow-up checkup">
          </div>
        </div>

        <div class="form-check mt-3">
          <input class="form-check-input" type="checkbox" name="immediate_checkin" value="1" id="immediateCheckinChk">
          <label class="form-check-label small" for="immediateCheckinChk">
            Patient is already at the clinic (mark <strong>Arrived</strong> immediately for today)
          </label>
        </div>
      <?php endif; ?>
    </div>

    <!-- Right Column: Calendly Date & 30-Min Time Pills + Live Summary -->
    <div class="glass pad s2">
      <h2 style="margin-bottom: 10px;">3. Date and Time</h2>

      <div id="bookingCalendarWrap">
        <?= renderMiniCalendar($selDate, $calYear, $calMonth, '?date={date}&y={y}&m={m}&patient_id=' . $selPatientId . '&doctor_id=' . $selDoctorId . '&service_id=' . $selServiceId . ($rescheduleId ? '&reschedule_id=' . $rescheduleId : '')) ?>
      </div>

      <p class="lbl mt-3 mb-1" id="slotDateHeading">Available Times for <?= e(formatDateHuman($selDate)) ?></p>
      <div class="times" id="timeSlotsGrid">
        <div class="sub small">Loading open slots...</div>
      </div>

      <!-- Live Booking Summary -->
      <div class="sum" id="bookingSummary">
        <div><span>Patient</span><b id="sumPatient">—</b></div>
        <div><span>Service</span><b id="sumService">—</b></div>
        <div><span>Doctor</span><b id="sumDoctor">—</b></div>
        <div><span>Date &amp; Time</span><b id="sumDateTime">Pick an open time slot</b></div>
        <div><span>Estimated Fee</span><b id="sumFee">₱0.00</b></div>
      </div>

      <button type="submit" class="btn-lc w-100 mt-3" id="confirmBookingBtn" style="height: 46px;" disabled>
        <?= $rescheduleAppt ? 'Confirm Reschedule' : 'Confirm Booking' ?>
      </button>
    </div>
  </div>
</form>

<!-- Quick Register Patient Modal -->
<?php if (!$rescheduleAppt): ?>
<div class="modal fade" id="quickPatientModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content glass-modal">
      <form method="post">
        
        <input type="hidden" name="post_action" value="quick_register_patient">
        <div class="modal-header">
          <h5 class="modal-title"><i class="bi bi-person-plus text-primary me-2"></i>Register New Patient</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <div class="row g-2">
            <div class="col-6">
              <label class="lc-label">First Name</label>
              <input class="lc-input" type="text" name="first_name" maxlength="50"
                     pattern="[\p{L}\p{M}' .-]+" title="Letters, spaces, apostrophes, hyphens, and periods only." required>
            </div>
            <div class="col-6">
              <label class="lc-label">Last Name</label>
              <input class="lc-input" type="text" name="last_name" maxlength="50"
                     pattern="[\p{L}\p{M}' .-]+" title="Letters, spaces, apostrophes, hyphens, and periods only." required>
            </div>
          </div>
          <label class="lc-label">Contact Number</label>
          <input class="lc-input" type="text" name="contact_no" placeholder="0917 123 4567" required>
          <label class="lc-label">Birth Date</label>
          <input class="lc-input" type="date" name="birth_date" max="<?= e($today) ?>" required>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn-lc ghost" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn-lc">Save &amp; Select Patient</button>
        </div>
      </form>
    </div>
  </div>
</div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', () => {
  const doctorServicesMap = <?= json_encode($doctorServicesMap) ?>;
  const ignoreApptId = <?= $rescheduleId ?>;
  const isReschedule = <?= $rescheduleAppt ? 'true' : 'false' ?>;

  const inpService = document.getElementById('selectedServiceInput');
  const inpDoctor  = document.getElementById('selectedDoctorInput');
  const inpDate    = document.getElementById('selectedDateInput');
  const inpTime    = document.getElementById('selectedTimeInput');
  const btnConfirm = document.getElementById('confirmBookingBtn');
  const step4      = document.getElementById('step4Indicator');
  const slotsGrid  = document.getElementById('timeSlotsGrid');

  let currentServiceName = <?= json_encode($rescheduleAppt ? $rescheduleAppt['service_name'] : '') ?>;
  let currentServicePrice = <?= json_encode($rescheduleAppt ? number_format((float) $rescheduleAppt['receipt_fee'], 2) : '0.00') ?>;
  let currentDoctorName = '';
  let currentDateLabel = <?= json_encode(formatDateHuman($selDate)) ?>;

  function syncDoctorAvailabilityByService() {
    const sid = parseInt(inpService.value || '0', 10);
    let firstValidDoc = null;
    document.querySelectorAll('.doctor-opt').forEach(btn => {
      const did = parseInt(btn.dataset.doctorId, 10);
      const offered = (doctorServicesMap[did] || []).includes(sid);
      btn.style.display = offered ? '' : 'none';
      if (offered && !firstValidDoc) firstValidDoc = btn;
    });
    const activeDocBtn = document.querySelector('.doctor-opt.sel');
    if (!activeDocBtn || activeDocBtn.style.display === 'none') {
      document.querySelectorAll('.doctor-opt').forEach(b => b.classList.remove('sel'));
      if (firstValidDoc) {
        firstValidDoc.classList.add('sel');
        inpDoctor.value = firstValidDoc.dataset.doctorId;
      }
    }
    const chosenDoc = document.querySelector('.doctor-opt.sel');
    currentDoctorName = chosenDoc ? chosenDoc.dataset.doctorName : '—';
  }

  function updateSummary() {
    const ptSel = document.getElementById('patientSelect');
    const ptName = ptSel ? ptSel.options[ptSel.selectedIndex]?.text.split('(')[0].trim() : <?= json_encode($rescheduleAppt['patient_name'] ?? '—') ?>;
    document.getElementById('sumPatient').textContent = ptName || '—';

    if (!isReschedule) {
      const activeSrv = document.querySelector('.service-opt.sel');
      if (activeSrv) {
        currentServiceName = activeSrv.dataset.serviceName;
        currentServicePrice = activeSrv.dataset.servicePrice;
      }
    }
    document.getElementById('sumService').textContent = currentServiceName || '—';
    document.getElementById('sumDoctor').textContent = currentDoctorName || '—';
    document.getElementById('sumFee').textContent = '₱' + currentServicePrice;

    const chosenPill = document.querySelector('.tp.sel');
    if (inpTime.value && chosenPill) {
      document.getElementById('sumDateTime').textContent = `${currentDateLabel} at ${chosenPill.textContent}`;
      btnConfirm.disabled = false;
      step4?.classList.add('cur');
    } else {
      document.getElementById('sumDateTime').textContent = 'Pick an open time slot';
      btnConfirm.disabled = true;
      step4?.classList.remove('cur');
    }
  }

  async function loadSlots(preselectTime = '') {
    const did = inpDoctor.value;
    const dt = inpDate.value;
    if (!did || !dt) return;

    slotsGrid.innerHTML = '<div class="sub small">Checking availability...</div>';
    try {
      const res = await fetch(`${window.LC_CONFIG.baseUrl}/api/slots.php?doctor_id=${encodeURIComponent(did)}&date=${encodeURIComponent(dt)}&ignore_id=${ignoreApptId}`);
      const data = await res.json();
      currentDateLabel = data.date_label || dt;
      document.getElementById('slotDateHeading').textContent = `Available Times for ${currentDateLabel}`;

      if (!data.timeline || data.timeline.length === 0) {
        slotsGrid.innerHTML = '<div class="sub small">No working slots on this date.</div>';
        inpTime.value = '';
        updateSummary();
        return;
      }

      let foundSelected = false;
      slotsGrid.innerHTML = data.timeline.map(s => {
        const isSel = s.open && preselectTime && s.value === preselectTime;
        if (isSel) foundSelected = true;
        return `<button type="button" class="tp${isSel ? ' sel' : ''}" data-time="${s.value}" ${s.open ? '' : 'disabled'}>${s.label}</button>`;
      }).join('');

      inpTime.value = foundSelected ? preselectTime : '';

      slotsGrid.querySelectorAll('.tp:not(:disabled)').forEach(pill => {
        pill.addEventListener('click', () => {
          slotsGrid.querySelectorAll('.tp').forEach(p => p.classList.remove('sel'));
          pill.classList.add('sel');
          inpTime.value = pill.dataset.time;
          updateSummary();
        });
      });

      updateSummary();
    } catch (err) {
      slotsGrid.innerHTML = '<div class="text-danger small">Failed to load time slots.</div>';
    }
  }

  // Service selection
  document.querySelectorAll('.service-opt').forEach(btn => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('.service-opt').forEach(b => b.classList.remove('sel'));
      btn.classList.add('sel');
      inpService.value = btn.dataset.serviceId;
      syncDoctorAvailabilityByService();
      loadSlots();
    });
  });

  // Doctor selection
  document.querySelectorAll('.doctor-opt').forEach(btn => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('.doctor-opt').forEach(b => b.classList.remove('sel'));
      btn.classList.add('sel');
      inpDoctor.value = btn.dataset.doctorId;
      currentDoctorName = btn.dataset.doctorName;
      loadSlots();
    });
  });

  // Calendar day selection without full page reload
  document.querySelectorAll('#bookingCalendarWrap a.d[data-cal-date]').forEach(dayLink => {
    dayLink.addEventListener('click', (e) => {
      e.preventDefault();
      document.querySelectorAll('#bookingCalendarWrap .d').forEach(d => d.classList.remove('sel'));
      dayLink.classList.add('sel');
      inpDate.value = dayLink.dataset.calDate;
      loadSlots();
    });
  });

  document.getElementById('patientSelect')?.addEventListener('change', updateSummary);

  syncDoctorAvailabilityByService();
  loadSlots(<?= json_encode($selTime) ?>);
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
