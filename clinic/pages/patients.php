<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

$currentUser = AccessGuard::requireRole(['Staff']);
$today = date('Y-m-d');
$duplicateMatches = [];
$pendingNewPatient = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'register') {
            $first = trim((string) ($_POST['first_name'] ?? ''));
            $last  = trim((string) ($_POST['last_name'] ?? ''));
            $phone = trim((string) ($_POST['contact_no'] ?? ''));
            $bday  = trim((string) ($_POST['birth_date'] ?? ''));
            $force = !empty($_POST['force_create']);

            // Warn if a patient with the same name and birth date already exists
            $dups = Patient::findPossibleDuplicates($first, $last, $bday);
            if (!empty($dups) && !$force) {
                $duplicateMatches = $dups;
                $pendingNewPatient = ['first_name' => $first, 'last_name' => $last, 'contact_no' => $phone, 'birth_date' => $bday];
            } else {
                $patient = new Patient($first, $last, $phone, $bday);
                $pid = $patient->create();
                AuditLog::record($currentUser->getId(), 'PATIENT_REGISTERED', 'Patient', $pid, 'Registered patient ' . $patient->getFullName());
                flash('success', 'Patient ' . $patient->getFullName() . ' registered.');
                header('Location: ' . BASE_URL . '/pages/patients.php');
                exit;
            }
        } elseif ($action === 'update') {
            $pid = (int) ($_POST['patient_id'] ?? 0);
            $patient = Patient::findById($pid);
            if (!$patient) {
                throw new InvalidArgumentException('Patient record not found.');
            }
            $patient->setFirstName((string) ($_POST['first_name'] ?? ''));
            $patient->setLastName((string) ($_POST['last_name'] ?? ''));
            $patient->setContactNo((string) ($_POST['contact_no'] ?? ''));
            $patient->setBirthDate((string) ($_POST['birth_date'] ?? ''));
            $patient->update();

            AuditLog::record($currentUser->getId(), 'PATIENT_UPDATED', 'Patient', $pid, 'Updated patient ' . $patient->getFullName());
            flash('success', 'Patient details updated.');
            header('Location: ' . BASE_URL . '/pages/patients.php');
            exit;
        } elseif ($action === 'delete_or_archive') {
            $pid = (int) ($_POST['patient_id'] ?? 0);
            $outcome = Patient::deleteOrArchive($pid);
            AuditLog::record($currentUser->getId(), 'PATIENT_' . strtoupper($outcome), 'Patient', $pid, 'Patient record ' . $outcome . ' (BR-38)');
            flash('info', $outcome === 'deleted' ? 'Patient record deleted (no visit history).' : 'Patient archived because visit history exists (BR-38).');
            header('Location: ' . BASE_URL . '/pages/patients.php');
            exit;
        } elseif ($action === 'restore') {
            $pid = (int) ($_POST['patient_id'] ?? 0);
            $patient = Patient::findById($pid);
            if ($patient) {
                $patient->restore();
                AuditLog::record($currentUser->getId(), 'PATIENT_RESTORED', 'Patient', $pid, 'Restored archived patient ' . $patient->getFullName());
                flash('success', 'Patient restored to Active.');
            }
            header('Location: ' . BASE_URL . '/pages/patients.php');
            exit;
        }
    } catch (Throwable $e) {
        flash('danger', safeErrorMessage($e));
        header('Location: ' . BASE_URL . '/pages/patients.php');
        exit;
    }
}

$searchQuery = trim((string) ($_GET['q'] ?? ''));
$perPage = 20;
$currentPage = max(1, (int) ($_GET['page'] ?? 1));
$totalPatients = Patient::countSearch($searchQuery, true);
$totalPages = max(1, (int) ceil($totalPatients / $perPage));
$currentPage = min($currentPage, $totalPages);
$offset = ($currentPage - 1) * $perPage;
$patients = Patient::searchPage($searchQuery, true, $perPage, $offset);

$pageTitle = 'Patients';
$activePage = 'patients';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<header class="ph">
  <div>
    <h1>Patients</h1>
    <p class="sub mb-0">Search before registering to avoid duplicates · <?= $totalPatients ?> record(s)</p>
  </div>
  <button type="button" class="btn-lc dark" data-bs-toggle="modal" data-bs-target="#registerPatientModal">
    Register Patient <i class="bi bi-plus-lg"></i>
  </button>
</header>

<!-- Duplicate Patient Warning Alert  -->
<?php if (!empty($duplicateMatches) && $pendingNewPatient): ?>
  <div class="alert alert-warning alert-glass mb-3" role="alert">
    <div class="d-flex align-items-start gap-2">
      <i class="bi bi-exclamation-triangle-fill fs-5 mt-1"></i>
      <div class="flex-grow-1">
        <strong>Possible Duplicate Patient Found (FR-10):</strong>
        A patient named <strong><?= e($pendingNewPatient['first_name'] . ' ' . $pendingNewPatient['last_name']) ?></strong>
        born on <strong><?= e(formatDateHuman($pendingNewPatient['birth_date'])) ?></strong> already exists:
        <ul class="mb-2 mt-1 small">
          <?php foreach ($duplicateMatches as $dup): ?>
            <li>
              <strong><?= e($dup->getFullName()) ?></strong> (ID: PT-<?= sprintf('%04d', $dup->getId()) ?> · Phone: <?= e($dup->getContactNo()) ?> · Status: <?= $dup->isActive() ? 'Active' : 'Archived' ?>)
            </li>
          <?php endforeach; ?>
        </ul>
        <form method="post" class="d-inline">
          
          <input type="hidden" name="action" value="register">
          <input type="hidden" name="force_create" value="1">
          <input type="hidden" name="first_name" value="<?= e($pendingNewPatient['first_name']) ?>">
          <input type="hidden" name="last_name" value="<?= e($pendingNewPatient['last_name']) ?>">
          <input type="hidden" name="contact_no" value="<?= e($pendingNewPatient['contact_no']) ?>">
          <input type="hidden" name="birth_date" value="<?= e($pendingNewPatient['birth_date']) ?>">
          <button type="submit" class="btn-lc sm amb">Register Anyway (Different Person)</button>
        </form>
        <a href="<?= e(BASE_URL) ?>/pages/patients.php?q=<?= urlencode($pendingNewPatient['last_name']) ?>" class="btn-lc sm ghost ms-1">View Existing</a>
      </div>
    </div>
  </div>
<?php endif; ?>

<div class="glass pad">
  <form method="get" class="d-flex gap-2 mb-3" style="max-width: 520px;">
    <input class="lc-input" type="search" name="q" value="<?= e($searchQuery) ?>" placeholder="Search by name, phone, birth date, or ID (e.g. PT-0001)...">
    <button type="submit" class="btn-lc ghost">Search</button>
    <?php if ($searchQuery !== ''): ?>
      <a href="<?= e(BASE_URL) ?>/pages/patients.php" class="btn-lc ghost">Clear</a>
    <?php endif; ?>
  </form>

  <div class="tw">
    <table class="tbl">
      <thead>
        <tr>
          <th>ID</th>
          <th>Name</th>
          <th>Phone</th>
          <th>Birth Date</th>
          <th>Last Visit</th>
          <th>Status</th>
          <th class="r">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($patients)): ?>
          <tr>
            <td colspan="7" class="sub text-center py-4">No matching patients found. Click <strong>Register Patient</strong> to add one.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($patients as $pt):
            $pid = (int) $pt->getId();
          ?>
            <tr>
              <td><small>PT-<?= sprintf('%04d', $pid) ?></small></td>
              <td><b><?= e($pt->getFullName()) ?></b></td>
              <td><?= e($pt->getContactNo()) ?></td>
              <td><?= e(formatDateHuman($pt->getBirthDate())) ?></td>
              <td><?= $pt->getLastVisit() ? e(formatDateHuman($pt->getLastVisit())) : '<span class="sub">None yet</span>' ?></td>
              <td><?= renderPill($pt->isActive() ? 'Active' : 'Inactive') ?></td>
              <td class="r">
                <div class="acts">
                  <?php if ($pt->isActive()): ?>
                    <a class="btn-lc sm ghost" href="<?= e(BASE_URL) ?>/pages/book.php?patient_id=<?= $pid ?>">Book</a>
                    <button type="button" class="btn-lc sm ghost"
                            data-bs-toggle="modal" data-bs-target="#editPatientModal"
                            data-id="<?= $pid ?>"
                            data-first="<?= e($pt->getFirstName()) ?>"
                            data-last="<?= e($pt->getLastName()) ?>"
                            data-phone="<?= e($pt->getContactNo()) ?>"
                            data-bday="<?= e($pt->getBirthDate()) ?>">
                      Edit
                    </button>
                    <form method="post" class="d-inline" onsubmit="return confirm('Remove or archive this patient? Patients with visit history are archived safely (BR-38).');">
                      
                      <input type="hidden" name="action" value="delete_or_archive">
                      <input type="hidden" name="patient_id" value="<?= $pid ?>">
                      <button type="submit" class="btn-lc sm red">Archive / Delete</button>
                    </form>
                  <?php else: ?>
                    <form method="post" class="d-inline">
                      
                      <input type="hidden" name="action" value="restore">
                      <input type="hidden" name="patient_id" value="<?= $pid ?>">
                      <button type="submit" class="btn-lc sm grn">Restore</button>
                    </form>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <?php if ($totalPages > 1): ?>
    <?php
      $windowStart = max(1, $currentPage - 2);
      $windowEnd = min($totalPages, $windowStart + 4);
      $windowStart = max(1, $windowEnd - 4);
      $queryParams = $searchQuery !== '' ? ['q' => $searchQuery] : [];
    ?>
    <nav class="pagination-wrap" aria-label="Patient table pagination">
      <p class="sub mb-0">
        Showing <?= $totalPatients === 0 ? 0 : $offset + 1 ?>–<?= min($offset + $perPage, $totalPatients) ?> of <?= $totalPatients ?>
      </p>
      <ul class="pagination mb-0">
        <li class="page-item <?= $currentPage === 1 ? 'disabled' : '' ?>">
          <?php if ($currentPage === 1): ?>
            <span class="page-link" aria-hidden="true"><i class="bi bi-chevron-left"></i></span>
          <?php else:
            $prevParams = $queryParams + ['page' => $currentPage - 1];
          ?>
            <a class="page-link" href="?<?= e(http_build_query($prevParams)) ?>" aria-label="Previous page"><i class="bi bi-chevron-left"></i></a>
          <?php endif; ?>
        </li>
        <?php for ($pageNumber = $windowStart; $pageNumber <= $windowEnd; $pageNumber++):
          $pageParams = $queryParams + ['page' => $pageNumber];
        ?>
          <li class="page-item <?= $pageNumber === $currentPage ? 'active' : '' ?>">
            <?php if ($pageNumber === $currentPage): ?>
              <span class="page-link" aria-current="page"><?= $pageNumber ?></span>
            <?php else: ?>
              <a class="page-link" href="?<?= e(http_build_query($pageParams)) ?>"><?= $pageNumber ?></a>
            <?php endif; ?>
          </li>
        <?php endfor; ?>
        <li class="page-item <?= $currentPage === $totalPages ? 'disabled' : '' ?>">
          <?php if ($currentPage === $totalPages): ?>
            <span class="page-link" aria-hidden="true"><i class="bi bi-chevron-right"></i></span>
          <?php else:
            $nextParams = $queryParams + ['page' => $currentPage + 1];
          ?>
            <a class="page-link" href="?<?= e(http_build_query($nextParams)) ?>" aria-label="Next page"><i class="bi bi-chevron-right"></i></a>
          <?php endif; ?>
        </li>
      </ul>
    </nav>
  <?php endif; ?>
</div>

<!-- Register Patient Modal -->
<div class="modal fade" id="registerPatientModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content glass-modal">
      <form method="post">
        
        <input type="hidden" name="action" value="register">
        <div class="modal-header">
          <h5 class="modal-title"><i class="bi bi-person-plus text-primary me-2"></i>Register Patient</h5>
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
          <button type="submit" class="btn-lc">Save Patient</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Edit Patient Modal -->
<div class="modal fade" id="editPatientModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content glass-modal">
      <form method="post">
        
        <input type="hidden" name="action" value="update">
        <input type="hidden" name="patient_id" id="editPtId">
        <div class="modal-header">
          <h5 class="modal-title"><i class="bi bi-pencil-square text-primary me-2"></i>Edit Patient Details</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <div class="row g-2">
            <div class="col-6">
              <label class="lc-label">First Name</label>
              <input class="lc-input" type="text" name="first_name" id="editPtFirst" maxlength="50"
                     pattern="[\p{L}\p{M}' .-]+" title="Letters, spaces, apostrophes, hyphens, and periods only." required>
            </div>
            <div class="col-6">
              <label class="lc-label">Last Name</label>
              <input class="lc-input" type="text" name="last_name" id="editPtLast" maxlength="50"
                     pattern="[\p{L}\p{M}' .-]+" title="Letters, spaces, apostrophes, hyphens, and periods only." required>
            </div>
          </div>
          <label class="lc-label">Contact Number</label>
          <input class="lc-input" type="text" name="contact_no" id="editPtPhone" required>
          <label class="lc-label">Birth Date</label>
          <input class="lc-input" type="date" name="birth_date" id="editPtBday" max="<?= e($today) ?>" required>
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
document.getElementById('editPatientModal')?.addEventListener('show.bs.modal', function (e) {
  const btn = e.relatedTarget;
  if (!btn) return;
  document.getElementById('editPtId').value    = btn.dataset.id;
  document.getElementById('editPtFirst').value = btn.dataset.first;
  document.getElementById('editPtLast').value  = btn.dataset.last;
  document.getElementById('editPtPhone').value = btn.dataset.phone;
  document.getElementById('editPtBday').value  = btn.dataset.bday;
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
