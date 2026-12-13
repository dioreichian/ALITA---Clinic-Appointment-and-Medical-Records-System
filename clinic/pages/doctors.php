<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

$currentUser = AccessGuard::requireRole(['Staff']);
$tab = (string) ($_GET['tab'] ?? 'doctors');
if (!in_array($tab, ['doctors', 'schedules', 'services'], true)) {
    $tab = 'doctors';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $action = (string) ($_POST['action'] ?? '');

        switch ($action) {
            case 'add_doctor':
                $doc = new Doctor(
                    (string) ($_POST['first_name'] ?? ''),
                    (string) ($_POST['last_name'] ?? ''),
                    (string) ($_POST['contact_no'] ?? ''),
                    (string) ($_POST['specialty'] ?? '')
                );
                $did = $doc->create();
                $doc->syncServices($_POST['service_ids'] ?? []);
                AuditLog::record($currentUser->getId(), 'DOCTOR_CREATED', 'Doctor', $did, 'Added ' . $doc->getDoctorTitle());
                flash('success', $doc->getDoctorTitle() . ' added.');
                $tab = 'doctors';
                break;

            case 'edit_doctor':
                $did = (int) ($_POST['doctor_id'] ?? 0);
                $doc = Doctor::findById($did);
                if (!$doc) throw new InvalidArgumentException('Doctor not found.');
                $doc->setFirstName((string) ($_POST['first_name'] ?? ''));
                $doc->setLastName((string) ($_POST['last_name'] ?? ''));
                $doc->setContactNo((string) ($_POST['contact_no'] ?? ''));
                $doc->setSpecialty((string) ($_POST['specialty'] ?? ''));
                $doc->update();
                $doc->syncServices($_POST['service_ids'] ?? []);
                AuditLog::record($currentUser->getId(), 'DOCTOR_UPDATED', 'Doctor', $did, 'Updated ' . $doc->getDoctorTitle());
                flash('success', 'Doctor details and offered services updated.');
                $tab = 'doctors';
                break;

            case 'remove_doctor':
                $did = (int) ($_POST['doctor_id'] ?? 0);
                $res = Doctor::deleteOrDeactivate($did);
                AuditLog::record($currentUser->getId(), 'DOCTOR_' . strtoupper($res), 'Doctor', $did, 'Doctor record ' . $res);
                flash('info', $res === 'deleted' ? 'Doctor deleted.' : 'Doctor deactivated (existing records preserved per BR-39).');
                $tab = 'doctors';
                break;

            case 'add_schedule_block':
                $did = (int) ($_POST['doctor_id'] ?? 0);
                $dow = (int) ($_POST['day_of_week'] ?? 1);
                $st  = (string) ($_POST['start_time'] ?? '08:00:00');
                $et  = (string) ($_POST['end_time'] ?? '12:00:00');
                $sched = new Schedule($did, $dow, $st, $et);
                $sid = $sched->create();
                AuditLog::record($currentUser->getId(), 'SCHEDULE_ADDED', 'Schedule', $sid, 'Added working block for doctor #' . $did);
                flash('success', 'Working schedule block added.');
                $tab = 'schedules';
                break;

            case 'delete_schedule_block':
                $sid = (int) ($_POST['schedule_id'] ?? 0);
                Schedule::delete($sid);
                $affected = SlotFinder::getNeedsReschedulingAppointments();
                AuditLog::record($currentUser->getId(), 'SCHEDULE_DELETED', 'Schedule', $sid, 'Removed weekly schedule block');
                flash(!empty($affected) ? 'warning' : 'info',
                    !empty($affected)
                        ? 'Working block removed. ' . count($affected) . ' appointment(s) now require rescheduling (BR-22)!'
                        : 'Working schedule block removed.'
                );
                $tab = 'schedules';
                break;

            case 'add_day_off':
                $did = (int) ($_POST['doctor_id'] ?? 0);
                $offDate = trim((string) ($_POST['off_date'] ?? ''));
                $mode = (string) ($_POST['off_mode'] ?? 'whole_day');
                $st = $mode === 'whole_day' ? '00:00:00' : (string) ($_POST['start_time'] ?? '08:00:00');
                $et = $mode === 'whole_day' ? '23:59:00' : (string) ($_POST['end_time'] ?? '17:00:00');
                $reason = trim((string) ($_POST['reason'] ?? 'Day Off'));

                $dayOff = new DayOff($did, $offDate, $st, $et, $reason, (int) $currentUser->getId());
                $oid = $dayOff->create();
                $affected = DayOff::findAffectedAppointments($did, $offDate, $dayOff->getStartTime(), $dayOff->getEndTime());
                AuditLog::record($currentUser->getId(), 'DAYOFF_ADDED', 'DayOff', $oid, 'Added day off for doctor #' . $did . ' on ' . $offDate);
                flash(!empty($affected) ? 'warning' : 'success',
                    !empty($affected)
                        ? 'Day off saved. ' . count($affected) . ' active appointment(s) flagged in Needs Rescheduling (BR-22)!'
                        : 'Day off saved.'
                );
                $tab = 'schedules';
                break;

            case 'delete_day_off':
                $oid = (int) ($_POST['dayoff_id'] ?? 0);
                DayOff::delete($oid);
                AuditLog::record($currentUser->getId(), 'DAYOFF_DELETED', 'DayOff', $oid, 'Removed day off');
                flash('info', 'Day off removed.');
                $tab = 'schedules';
                break;

            case 'add_service':
                $srv = new Service(
                    (string) ($_POST['name'] ?? ''),
                    InputValidator::money((string) ($_POST['price'] ?? ''))
                );
                $svId = $srv->create();
                AuditLog::record($currentUser->getId(), 'SERVICE_CREATED', 'Service', $svId, 'Added service ' . $srv->getName());
                flash('success', 'Service added.');
                $tab = 'services';
                break;

            case 'edit_service':
                $svId = (int) ($_POST['service_id'] ?? 0);
                $srv = Service::findById($svId);
                if (!$srv) throw new InvalidArgumentException('Service not found.');
                $srv->setName((string) ($_POST['name'] ?? ''));
                $srv->setPrice(InputValidator::money((string) ($_POST['price'] ?? '')));
                $srv->update();
                AuditLog::record($currentUser->getId(), 'SERVICE_UPDATED', 'Service', $svId, 'Updated service ' . $srv->getName() . ' to ₱' . number_format($srv->getPrice(), 2));
                flash('success', 'Service price updated (applies to future bookings only; existing receipts keep their snapshot price).');
                $tab = 'services';
                break;

            case 'remove_service':
                $svId = (int) ($_POST['service_id'] ?? 0);
                $res = Service::deleteOrDeactivate($svId);
                AuditLog::record($currentUser->getId(), 'SERVICE_' . strtoupper($res), 'Service', $svId, 'Service ' . $res);
                flash('info', $res === 'deleted' ? 'Service deleted.' : 'Service deactivated (past receipts keep history per BR-39).');
                $tab = 'services';
                break;
        }
    } catch (Throwable $e) {
        flash('danger', safeErrorMessage($e));
    }
    $selDocParam = isset($_POST['doctor_id']) ? '&doctor_id=' . (int) $_POST['doctor_id'] : '';
    header('Location: ' . BASE_URL . '/pages/doctors.php?tab=' . urlencode($tab) . $selDocParam);
    exit;
}

$allDoctors = Doctor::findAll(false);
$activeDoctors = Doctor::findAll(true);
$allServices = Service::findAll(false);
$activeServices = Service::findAll(true);

$selectedDocId = (int) ($_GET['doctor_id'] ?? ($activeDoctors[0]?->getId() ?? 0));
$selectedDoctor = $selectedDocId > 0 ? Doctor::findById($selectedDocId) : null;
$docSchedules = $selectedDoctor ? Schedule::findByDoctor((int) $selectedDoctor->getId()) : [];
$allDayOffs = DayOff::findAll();

// Generate half-hour time options from 07:00 to 18:00
$halfHourOptions = [];
for ($h = 7; $h <= 18; $h++) {
    foreach (['00', '30'] as $m) {
        $halfHourOptions[] = sprintf('%02d:%s:00', $h, $m);
    }
}

$pageTitle = match ($tab) {
    'schedules' => 'Schedules & Days Off',
    'services'  => 'Services & Prices',
    default     => 'Doctors',
};
$activePage = $tab;
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<header class="ph">
  <div>
    <h1><?= e($pageTitle) ?></h1>
    <div class="tabs mt-2">
      <a href="?tab=doctors" class="<?= $tab === 'doctors' ? 'on' : '' ?>">Doctors</a>
      <a href="?tab=schedules&doctor_id=<?= $selectedDocId ?>" class="<?= $tab === 'schedules' ? 'on' : '' ?>">Schedules &amp; Days Off</a>
      <a href="?tab=services" class="<?= $tab === 'services' ? 'on' : '' ?>">Services &amp; Prices</a>
    </div>
  </div>

  <?php if ($tab === 'doctors'): ?>
    <button type="button" class="btn-lc dark" data-bs-toggle="modal" data-bs-target="#addDoctorModal">
      Add Doctor <i class="bi bi-plus-lg"></i>
    </button>
  <?php elseif ($tab === 'schedules'): ?>
    <div class="d-flex gap-2 flex-wrap">
      <button type="button" class="btn-lc ghost" data-bs-toggle="modal" data-bs-target="#addDayOffModal">
        <i class="bi bi-calendar-x"></i> Add Day Off
      </button>
      <button type="button" class="btn-lc dark" data-bs-toggle="modal" data-bs-target="#addScheduleModal">
        Add Working Block <i class="bi bi-plus-lg"></i>
      </button>
    </div>
  <?php else: ?>
    <button type="button" class="btn-lc dark" data-bs-toggle="modal" data-bs-target="#addServiceModal">
      Add Service <i class="bi bi-plus-lg"></i>
    </button>
  <?php endif; ?>
</header>

<?php if ($tab === 'doctors'): ?>
  <!-- TAB 1: DOCTORS -->
  <div class="glass pad">
    <div class="tw">
      <table class="tbl">
        <thead>
          <tr>
            <th>Doctor</th>
            <th>Specialty</th>
            <th>Contact</th>
            <th>Services Offered</th>
            <th>Status</th>
            <th class="r">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($allDoctors as $doc):
            $did = (int) $doc->getId();
            $docSrvs = $doc->getServices();
            $srvNames = array_map(static fn(Service $s): string => $s->getName(), $docSrvs);
            $srvIdsJson = json_encode($doc->getServiceIds());
          ?>
            <tr>
              <td>
                <div class="d-flex align-items-center gap-2">
                  <?= renderDoctorAvatar($did, $doc->getDoctorTitle()) ?>
                  <b><?= e($doc->getDoctorTitle()) ?></b>
                </div>
              </td>
              <td><?= e($doc->getSpecialty() ?? '—') ?></td>
              <td><?= e($doc->getContactNo() ?? '—') ?></td>
              <td><?= !empty($srvNames) ? e(implode(', ', $srvNames)) : '<span class="sub">None assigned</span>' ?></td>
              <td><?= renderPill($doc->isActive() ? 'Active' : 'Inactive') ?></td>
              <td class="r">
                <div class="acts">
                  <button type="button" class="btn-lc sm ghost"
                          data-bs-toggle="modal" data-bs-target="#editDoctorModal"
                          data-id="<?= $did ?>"
                          data-first="<?= e($doc->getFirstName()) ?>"
                          data-last="<?= e($doc->getLastName()) ?>"
                          data-specialty="<?= e($doc->getSpecialty() ?? '') ?>"
                          data-phone="<?= e($doc->getContactNo() ?? '') ?>"
                          data-services='<?= e($srvIdsJson) ?>'>
                    Edit &amp; Services
                  </button>
                  <a class="btn-lc sm ghost" href="?tab=schedules&doctor_id=<?= $did ?>">Schedule</a>
                  <?php if ($doc->isActive()): ?>
                    <form method="post" class="d-inline" onsubmit="return confirm('Deactivate or remove this doctor? Existing appointments are preserved (BR-39).');">
                      
                      <input type="hidden" name="action" value="remove_doctor">
                      <input type="hidden" name="doctor_id" value="<?= $did ?>">
                      <button type="submit" class="btn-lc sm red">Deactivate</button>
                    </form>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

<?php elseif ($tab === 'schedules'): ?>
  <!-- TAB 2: WEEKLY SCHEDULES & DAYS OFF -->
  <div class="bento">
    <div class="glass pad">
      <h2 style="margin-bottom: 10px;">Doctors</h2>
      <div class="list">
        <?php foreach ($activeDoctors as $doc):
          $did = (int) $doc->getId();
        ?>
          <a href="?tab=schedules&doctor_id=<?= $did ?>" class="<?= $selectedDocId === $did ? 'on' : '' ?>">
            <?= renderDoctorAvatar($did, $doc->getDoctorTitle()) ?>
            <div>
              <b class="d-block"><?= e($doc->getDoctorTitle()) ?></b>
              <small><?= e($doc->getSpecialty() ?? 'General') ?></small>
            </div>
          </a>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="glass pad s3">
      <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h2>Weekly Working Hours · <?= $selectedDoctor ? e($selectedDoctor->getDoctorTitle()) : 'Select Doctor' ?></h2>
        <small>Blocks must start &amp; end on :00 or :30 (BR-19)</small>
      </div>

      <div class="wk mb-4">
        <?php for ($dow = 1; $dow <= 6; $dow++):
          $dayBlocks = array_filter($docSchedules, static fn(Schedule $s): bool => $s->getDayOfWeek() === $dow);
        ?>
          <div class="d-flex flex-column gap-2">
            <b><?= Schedule::dayName($dow) ?></b>
            <?php if (empty($dayBlocks)): ?>
              <span class="blk e">Off</span>
            <?php else: ?>
              <?php foreach ($dayBlocks as $blk): ?>
                <div class="blk d-flex justify-content-between align-items-center gap-1">
                  <span><?= substr($blk->getStartTime(), 0, 5) ?>–<?= substr($blk->getEndTime(), 0, 5) ?></span>
                  <form method="post" class="d-inline" onsubmit="return confirm('Remove this working block?');">
                    
                    <input type="hidden" name="action" value="delete_schedule_block">
                    <input type="hidden" name="doctor_id" value="<?= $selectedDocId ?>">
                    <input type="hidden" name="schedule_id" value="<?= (int) $blk->getId() ?>">
                    <button type="submit" class="border-0 bg-transparent text-white p-0 fw-bold" title="Remove block">×</button>
                  </form>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        <?php endfor; ?>
      </div>

      <h2 style="margin: 16px 0 8px;">Planned Days Off &amp; Unavailable Blocks</h2>
      <div class="tw">
        <table class="tbl">
          <thead>
            <tr>
              <th>Doctor</th>
              <th>Date</th>
              <th>Coverage</th>
              <th>Reason</th>
              <th class="r">Action</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($allDayOffs)): ?>
              <tr><td colspan="5" class="sub">No scheduled days off recorded.</td></tr>
            <?php else: ?>
              <?php foreach ($allDayOffs as $off): ?>
                <tr>
                  <td><b><?= e($off['doctor_name']) ?></b></td>
                  <td><?= e(formatDateHuman($off['off_date'])) ?></td>
                  <td>
                    <?= ($off['start_time'] === '00:00:00' && $off['end_time'] >= '23:59:00')
                        ? 'Whole Day'
                        : e(formatTime12($off['start_time']) . ' – ' . formatTime12($off['end_time'])) ?>
                  </td>
                  <td><?= e($off['reason'] ?? 'Day Off') ?></td>
                  <td class="r">
                    <form method="post" class="d-inline">
                      
                      <input type="hidden" name="action" value="delete_day_off">
                      <input type="hidden" name="doctor_id" value="<?= (int) $off['doctor_id'] ?>">
                      <input type="hidden" name="dayoff_id" value="<?= (int) $off['dayoff_id'] ?>">
                      <button type="submit" class="btn-lc sm red">Remove</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

<?php else: ?>
  <!-- TAB 3: SERVICES & PRICES -->
  <div class="glass pad">
    <p class="sub small mb-3">
      <i class="bi bi-info-circle"></i> Editing a service price updates future bookings only. Existing receipts keep their snapshot price (BR-27).
    </p>
    <div class="tw">
      <table class="tbl">
        <thead>
          <tr>
            <th>Service Name</th>
            <th>Duration</th>
            <th>Current Fee</th>
            <th>Status</th>
            <th class="r">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($allServices as $srv):
            $svId = (int) $srv->getId();
          ?>
            <tr>
              <td><b><?= e($srv->getName()) ?></b></td>
              <td>30 min</td>
              <td><b>₱<?= number_format($srv->getPrice(), 2) ?></b></td>
              <td><?= renderPill($srv->isActive() ? 'Active' : 'Inactive') ?></td>
              <td class="r">
                <div class="acts">
                  <button type="button" class="btn-lc sm ghost"
                          data-bs-toggle="modal" data-bs-target="#editServiceModal"
                          data-id="<?= $svId ?>"
                          data-name="<?= e($srv->getName()) ?>"
                          data-price="<?= e(number_format($srv->getPrice(), 2, '.', '')) ?>">
                    Edit Price
                  </button>
                  <?php if ($srv->isActive()): ?>
                    <form method="post" class="d-inline" onsubmit="return confirm('Deactivate or delete this service?');">
                      
                      <input type="hidden" name="action" value="remove_service">
                      <input type="hidden" name="service_id" value="<?= $svId ?>">
                      <button type="submit" class="btn-lc sm red">Deactivate</button>
                    </form>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<!-- Modals for Doctors, Schedules, Days Off & Services -->
<div class="modal fade" id="addDoctorModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content glass-modal">
      <form method="post">
        
        <input type="hidden" name="action" value="add_doctor">
        <div class="modal-header">
          <h5 class="modal-title">Add New Doctor</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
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
          <label class="lc-label">Specialty</label>
          <input class="lc-input" type="text" name="specialty" placeholder="e.g., Pediatrics">
          <label class="lc-label">Contact Number</label>
          <input class="lc-input" type="text" name="contact_no" placeholder="0917-555-0100">
          <label class="lc-label">Services Offered</label>
          <?php foreach ($activeServices as $srv): ?>
            <div class="form-check">
              <input class="form-check-input" type="checkbox" name="service_ids[]" value="<?= (int) $srv->getId() ?>" id="newDocSrv<?= (int) $srv->getId() ?>">
              <label class="form-check-label" for="newDocSrv<?= (int) $srv->getId() ?>"><?= e($srv->getName()) ?></label>
            </div>
          <?php endforeach; ?>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn-lc ghost" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn-lc">Save Doctor</button>
        </div>
      </form>
    </div>
  </div>
</div>

<div class="modal fade" id="editDoctorModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content glass-modal">
      <form method="post">
        
        <input type="hidden" name="action" value="edit_doctor">
        <input type="hidden" name="doctor_id" id="editDocId">
        <div class="modal-header">
          <h5 class="modal-title">Edit Doctor &amp; Offered Services</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="row g-2">
            <div class="col-6">
              <label class="lc-label">First Name</label>
              <input class="lc-input" type="text" name="first_name" id="editDocFirst" maxlength="50"
                     pattern="[\p{L}\p{M}' .-]+" title="Letters, spaces, apostrophes, hyphens, and periods only." required>
            </div>
            <div class="col-6">
              <label class="lc-label">Last Name</label>
              <input class="lc-input" type="text" name="last_name" id="editDocLast" maxlength="50"
                     pattern="[\p{L}\p{M}' .-]+" title="Letters, spaces, apostrophes, hyphens, and periods only." required>
            </div>
          </div>
          <label class="lc-label">Specialty</label>
          <input class="lc-input" type="text" name="specialty" id="editDocSpec">
          <label class="lc-label">Contact Number</label>
          <input class="lc-input" type="text" name="contact_no" id="editDocPhone">
          <label class="lc-label">Services Offered (BR-15)</label>
          <?php foreach ($activeServices as $srv): ?>
            <div class="form-check">
              <input class="form-check-input edit-doc-srv" type="checkbox" name="service_ids[]" value="<?= (int) $srv->getId() ?>" id="editDocSrv<?= (int) $srv->getId() ?>">
              <label class="form-check-label" for="editDocSrv<?= (int) $srv->getId() ?>"><?= e($srv->getName()) ?></label>
            </div>
          <?php endforeach; ?>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn-lc ghost" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn-lc">Save Changes</button>
        </div>
      </form>
    </div>
  </div>
</div>

<div class="modal fade" id="addScheduleModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content glass-modal">
      <form method="post">
        
        <input type="hidden" name="action" value="add_schedule_block">
        <input type="hidden" name="doctor_id" value="<?= $selectedDocId ?>">
        <div class="modal-header">
          <h5 class="modal-title">Add Weekly Working Block</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <label class="lc-label">Day of Week</label>
          <select class="lc-select" name="day_of_week" required>
            <?php for ($d = 1; $d <= 6; $d++): ?>
              <option value="<?= $d ?>"><?= Schedule::dayName($d) ?></option>
            <?php endfor; ?>
          </select>
          <div class="row g-2">
            <div class="col-6">
              <label class="lc-label">Start Time (:00 or :30)</label>
              <select class="lc-select" name="start_time">
                <?php foreach ($halfHourOptions as $opt): ?>
                  <option value="<?= e($opt) ?>" <?= $opt === '08:00:00' ? 'selected' : '' ?>><?= e(formatTime12($opt)) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-6">
              <label class="lc-label">End Time (:00 or :30)</label>
              <select class="lc-select" name="end_time">
                <?php foreach ($halfHourOptions as $opt): ?>
                  <option value="<?= e($opt) ?>" <?= $opt === '12:00:00' ? 'selected' : '' ?>><?= e(formatTime12($opt)) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn-lc ghost" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn-lc">Save Block</button>
        </div>
      </form>
    </div>
  </div>
</div>

<div class="modal fade" id="addDayOffModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content glass-modal">
      <form method="post">
        
        <input type="hidden" name="action" value="add_day_off">
        <div class="modal-header">
          <h5 class="modal-title">Add Planned Day Off</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <label class="lc-label">Doctor</label>
          <select class="lc-select" name="doctor_id" required>
            <?php foreach ($activeDoctors as $doc): ?>
              <option value="<?= (int) $doc->getId() ?>" <?= $selectedDocId === $doc->getId() ? 'selected' : '' ?>><?= e($doc->getDoctorTitle()) ?></option>
            <?php endforeach; ?>
          </select>
          <label class="lc-label">Date</label>
          <input class="lc-input" type="date" name="off_date" min="<?= date('Y-m-d') ?>" required>
          <label class="lc-label">Coverage</label>
          <select class="lc-select" name="off_mode" onchange="document.getElementById('dayOffRangeRow').classList.toggle('d-none', this.value === 'whole_day')">
            <option value="whole_day">Whole Day</option>
            <option value="range">Specific Hours</option>
          </select>
          <div class="row g-2 d-none" id="dayOffRangeRow">
            <div class="col-6">
              <label class="lc-label">Start Time</label>
              <select class="lc-select" name="start_time">
                <?php foreach ($halfHourOptions as $opt): ?>
                  <option value="<?= e($opt) ?>"><?= e(formatTime12($opt)) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-6">
              <label class="lc-label">End Time</label>
              <select class="lc-select" name="end_time">
                <?php foreach ($halfHourOptions as $opt): ?>
                  <option value="<?= e($opt) ?>" <?= $opt === '17:00:00' ? 'selected' : '' ?>><?= e(formatTime12($opt)) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
          <label class="lc-label">Reason</label>
          <input class="lc-input" type="text" name="reason" placeholder="e.g., Medical Conference">
        </div>
        <div class="modal-footer">
          <button type="button" class="btn-lc ghost" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn-lc">Save Day Off</button>
        </div>
      </form>
    </div>
  </div>
</div>

<div class="modal fade" id="addServiceModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content glass-modal">
      <form method="post">
        
        <input type="hidden" name="action" value="add_service">
        <div class="modal-header">
          <h5 class="modal-title">Add Service</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <label class="lc-label">Service Name</label>
          <input class="lc-input" type="text" name="name" required>
          <label class="lc-label">Fee (₱)</label>
          <input class="lc-input" type="number" step="0.01" min="0" name="price" required>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn-lc ghost" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn-lc">Save Service</button>
        </div>
      </form>
    </div>
  </div>
</div>

<div class="modal fade" id="editServiceModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content glass-modal">
      <form method="post">
        
        <input type="hidden" name="action" value="edit_service">
        <input type="hidden" name="service_id" id="editSrvId">
        <div class="modal-header">
          <h5 class="modal-title">Edit Service &amp; Price</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <label class="lc-label">Service Name</label>
          <input class="lc-input" type="text" name="name" id="editSrvName" required>
          <label class="lc-label">Fee (₱)</label>
          <input class="lc-input" type="number" step="0.01" min="0" name="price" id="editSrvPrice" required>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn-lc ghost" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn-lc">Save Changes</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
document.getElementById('editDoctorModal')?.addEventListener('show.bs.modal', function (e) {
  const btn = e.relatedTarget;
  if (!btn) return;
  document.getElementById('editDocId').value    = btn.dataset.id;
  document.getElementById('editDocFirst').value = btn.dataset.first;
  document.getElementById('editDocLast').value  = btn.dataset.last;
  document.getElementById('editDocSpec').value  = btn.dataset.specialty;
  document.getElementById('editDocPhone').value = btn.dataset.phone;
  const sids = JSON.parse(btn.dataset.services || '[]');
  document.querySelectorAll('.edit-doc-srv').forEach(chk => {
    chk.checked = sids.includes(parseInt(chk.value, 10));
  });
});

document.getElementById('editServiceModal')?.addEventListener('show.bs.modal', function (e) {
  const btn = e.relatedTarget;
  if (!btn) return;
  document.getElementById('editSrvId').value    = btn.dataset.id;
  document.getElementById('editSrvName').value  = btn.dataset.name;
  document.getElementById('editSrvPrice').value = btn.dataset.price;
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
