<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

/** @var AdminUser $currentUser */
$currentUser = AccessGuard::requireRole(['Admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $action = (string) ($_POST['action'] ?? '');

        switch ($action) {
            case 'add_account':
                $username = trim((string) ($_POST['username'] ?? ''));
                $role     = trim((string) ($_POST['role'] ?? 'Staff'));
                $dispName = trim((string) ($_POST['display_name'] ?? ''));
                $docId    = isset($_POST['doctor_id']) && (int) $_POST['doctor_id'] > 0 ? (int) $_POST['doctor_id'] : null;
                $tempPwd  = (string) ($_POST['temp_password'] ?? '');

                $newUid = UserManager::createAccount($username, $role, $dispName, $docId, $tempPwd);
                AuditLog::record($currentUser->getId(), 'ACCOUNT_CREATED', 'User', $newUid, "Created {$role} account '{$username}'");
                flash('success', "Account '{$username}' created. User must change temporary password at first login (BR-46).");
                break;

            case 'edit_account':
                $uid = (int) ($_POST['user_id'] ?? 0);
                $username = trim((string) ($_POST['username'] ?? ''));
                $dispName = trim((string) ($_POST['display_name'] ?? ''));
                UserManager::updateAccount($uid, $username, $dispName, (int) $currentUser->getId());
                AuditLog::record($currentUser->getId(), 'ACCOUNT_UPDATED', 'User', $uid, "Updated account '{$username}'");
                flash('success', 'Account details updated.');
                break;

            case 'reset_password':
                $uid = (int) ($_POST['user_id'] ?? 0);
                $tempPwd = (string) ($_POST['temp_password'] ?? '');
                $currentUser->resetPassword($uid, $tempPwd);
                AuditLog::record($currentUser->getId(), 'PASSWORD_RESET', 'User', $uid, 'Admin issued temporary password reset');
                flash('success', 'Temporary password set. User will be forced to change it on next sign-in.');
                break;

            case 'unlock_account':
                $uid = (int) ($_POST['user_id'] ?? 0);
                $currentUser->unlockAccount($uid);
                AuditLog::record($currentUser->getId(), 'ACCOUNT_UNLOCKED', 'User', $uid, 'Admin unlocked account');
                flash('success', 'Account unlocked.');
                break;

            case 'toggle_active':
                $uid = (int) ($_POST['user_id'] ?? 0);
                $nowActive = UserManager::toggleActive($uid, (int) $currentUser->getId());
                AuditLog::record($currentUser->getId(), $nowActive ? 'ACCOUNT_REACTIVATED' : 'ACCOUNT_DEACTIVATED', 'User', $uid, 'Toggled account active state');
                flash('info', $nowActive ? 'Account reactivated.' : 'Account deactivated.');
                break;

            case 'set_staff_record_access':
                $uid = (int) ($_POST['user_id'] ?? 0);
                $accessValue = (string) ($_POST['enabled'] ?? '');
                if (!in_array($accessValue, ['0', '1'], true)) {
                    throw new InvalidArgumentException('Invalid medical-record access setting.');
                }
                $enabled = $accessValue === '1';
                UserManager::setStaffMedicalRecordAccess($uid, $enabled);
                AuditLog::record(
                    $currentUser->getId(),
                    'STAFF_RECORD_ACCESS_UPDATED',
                    'User',
                    $uid,
                    'Set all-patient medical-record access to ' . ($enabled ? 'enabled' : 'disabled')
                );
                flash('info', $enabled ? 'Full medical-record access granted to Staff account.' : 'Medical-record access revoked from Staff account.');
                break;

            case 'delete_account':
                $uid = (int) ($_POST['user_id'] ?? 0);
                $outcome = UserManager::deleteOrDeactivate($uid, (int) $currentUser->getId());
                AuditLog::record($currentUser->getId(), 'ACCOUNT_' . strtoupper($outcome), 'User', $uid, 'Account ' . $outcome . ' (BR-39)');
                flash('info', $outcome === 'deleted' ? 'Unused account deleted.' : 'Account deactivated because history exists (BR-39).');
                break;
        }
    } catch (Throwable $e) {
        flash('danger', safeErrorMessage($e));
    }
    header('Location: ' . BASE_URL . '/pages/accounts.php');
    exit;
}

$users = UserManager::findAll();
$db = Database::getInstance();
// Doctors without a user account yet (one-to-one rule)
$unlinkedDoctors = $db->fetchAll(
    'SELECT d.* FROM doctors d
     LEFT JOIN users u ON u.doctor_id = d.doctor_id
     WHERE d.is_active = 1 AND u.user_id IS NULL
     ORDER BY d.last_name ASC'
);

$pageTitle = 'Manage Accounts';
$activePage = 'accounts';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<header class="ph">
  <div>
    <h1>Manage Accounts</h1>
    <p class="sub mb-0">Admin creates accounts and grants full patient-record access to individual Staff accounts.</p>
  </div>
  <button type="button" class="btn-lc dark" data-bs-toggle="modal" data-bs-target="#addAccountModal">
    Add Account <i class="bi bi-plus-lg"></i>
  </button>
</header>

<div class="glass pad">
  <div class="tw">
    <table class="tbl">
      <thead>
        <tr>
          <th>Name</th>
          <th>Username</th>
          <th>Role</th>
          <th>Medical Records</th>
          <th>Last Login</th>
          <th>Status</th>
          <th class="r">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($users as $u):
          $uid = (int) $u->getId();
          $isSelf = ($uid === (int) $currentUser->getId());
        ?>
          <tr>
            <td>
              <b><?= e($u->getDisplayName()) ?></b>
              <?php if ($u->mustChangePassword()): ?>
                <span class="badge text-bg-warning ms-1" title="Must change temporary password">Temp Pwd</span>
              <?php endif; ?>
              <?php if ($u->isLocked()): ?>
                <span class="badge text-bg-danger ms-1">Locked</span>
              <?php endif; ?>
            </td>
            <td><?= e($u->getUsername()) ?></td>
            <td><?= e($u->getRole()) ?></td>
            <td>
              <?php if ($u instanceof StaffUser): ?>
                <?= renderPill($u->canViewAllMedicalRecords() ? 'Enabled' : 'Restricted') ?>
              <?php else: ?>
                <span class="sub">—</span>
              <?php endif; ?>
            </td>
            <td><?= $u->getLastLogin() ? e(date('M j, Y g:i A', strtotime($u->getLastLogin()))) : '<span class="sub">Never</span>' ?></td>
            <td><?= renderPill($u->isActive() ? 'Active' : 'Inactive') ?></td>
            <td class="r">
              <div class="acts">
              <?php if ($u instanceof StaffUser && $u->isActive()): ?>
                  <form method="post" class="d-inline">
                    
                    <input type="hidden" name="action" value="set_staff_record_access">
                    <input type="hidden" name="user_id" value="<?= $uid ?>">
                    <input type="hidden" name="enabled" value="<?= $u->canViewAllMedicalRecords() ? '0' : '1' ?>">
                    <button type="submit"
                            class="btn-lc sm <?= $u->canViewAllMedicalRecords() ? 'red' : 'grn' ?>"
                            onclick="return confirm('<?= $u->canViewAllMedicalRecords()
                                ? 'Revoke this Staff account’s access to all patient medical records?'
                                : 'Grant this Staff account access to all patients’ medical records, including consultations and diagnoses?' ?>')">
                      <?= $u->canViewAllMedicalRecords() ? 'Revoke Records' : 'Grant Records' ?>
                    </button>
                  </form>
                <?php elseif ($u instanceof StaffUser): ?>
                  <span class="sub small" title="Activate the account before changing medical-record access">Inactive</span>
                <?php endif; ?>

                <button type="button" class="btn-lc sm ghost"
                        data-bs-toggle="modal" data-bs-target="#editAccountModal"
                        data-id="<?= $uid ?>"
                        data-username="<?= e($u->getUsername()) ?>"
                        data-role="<?= e($u->getRole()) ?>"
                        data-display="<?= e($u->getDisplayName()) ?>">
                  Edit
                </button>

                <button type="button" class="btn-lc sm ghost"
                        data-bs-toggle="modal" data-bs-target="#resetPwdModal"
                        data-id="<?= $uid ?>"
                        data-username="<?= e($u->getUsername()) ?>">
                  Reset Password
                </button>

                <?php if ($u->isLocked()): ?>
                  <form method="post" class="d-inline">
                    
                    <input type="hidden" name="action" value="unlock_account">
                    <input type="hidden" name="user_id" value="<?= $uid ?>">
                    <button type="submit" class="btn-lc sm grn">Unlock</button>
                  </form>
                <?php endif; ?>

                <?php if (!$isSelf): ?>
                  <form method="post" class="d-inline">
                    
                    <input type="hidden" name="action" value="toggle_active">
                    <input type="hidden" name="user_id" value="<?= $uid ?>">
                    <button type="submit" class="btn-lc sm <?= $u->isActive() ? 'red' : 'grn' ?>">
                      <?= $u->isActive() ? 'Deactivate' : 'Reactivate' ?>
                    </button>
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

<!-- Add Account Modal -->
<div class="modal fade" id="addAccountModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content glass-modal">
      <form method="post">
        
        <input type="hidden" name="action" value="add_account">
        <div class="modal-header">
          <h5 class="modal-title">Create User Account</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <label class="lc-label">Role</label>
          <select class="lc-select" name="role" id="newAccRole" onchange="toggleRoleFields(this.value)">
            <option value="Staff">Staff (Receptionist)</option>
            <option value="Doctor">Doctor (Linked to Doctor Record)</option>
            <option value="Admin">Admin (ALITA Administrator)</option>
          </select>

          <div id="accDisplayNameWrap">
            <label class="lc-label">Full Name</label>
            <input class="lc-input" type="text" name="display_name" id="newAccDisplay"
                   placeholder="e.g., Carla Mendoza" maxlength="100"
                   pattern="[\p{L}\p{M}' .-]+" title="Letters, spaces, apostrophes, hyphens, and periods only." required>
          </div>

          <div id="accDoctorLinkWrap" class="d-none">
            <label class="lc-label">Link to Doctor Record (1-to-1, BR-42)</label>
            <?php if (empty($unlinkedDoctors)): ?>
              <div class="alert alert-warning py-2 small">All active doctors already have login accounts. Ask Staff to add a new Doctor first.</div>
            <?php else: ?>
              <select class="lc-select" name="doctor_id">
                <?php foreach ($unlinkedDoctors as $ud): ?>
                  <option value="<?= (int) $ud['doctor_id'] ?>">Dr. <?= e($ud['first_name'] . ' ' . $ud['last_name']) ?> (<?= e($ud['specialty'] ?? 'General') ?>)</option>
                <?php endforeach; ?>
              </select>
            <?php endif; ?>
          </div>

          <label class="lc-label">Username</label>
          <input class="lc-input" type="text" name="username" placeholder="e.g., cmendoza" required>

          <label class="lc-label">Temporary Password (min <?= MIN_PASSWORD_LENGTH ?> chars)</label>
          <input class="lc-input" type="text" name="temp_password" value="ClinicTemp2026" minlength="<?= MIN_PASSWORD_LENGTH ?>" required>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn-lc ghost" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn-lc">Create Account</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Edit Account Modal -->
<div class="modal fade" id="editAccountModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content glass-modal">
      <form method="post">
        
        <input type="hidden" name="action" value="edit_account">
        <input type="hidden" name="user_id" id="editAccId">
        <div class="modal-header">
          <h5 class="modal-title">Edit Account</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <label class="lc-label">Username</label>
          <input class="lc-input" type="text" name="username" id="editAccUser" required>
          <div id="editAccDisplayWrap">
            <label class="lc-label">Display Name</label>
            <input class="lc-input" type="text" name="display_name" id="editAccDisplay"
                   maxlength="100" pattern="[\p{L}\p{M}' .-]+"
                   title="Letters, spaces, apostrophes, hyphens, and periods only." required>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn-lc ghost" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn-lc">Save Changes</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Reset Password Modal -->
<div class="modal fade" id="resetPwdModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content glass-modal">
      <form method="post">
        
        <input type="hidden" name="action" value="reset_password">
        <input type="hidden" name="user_id" id="rstPwdUserId">
        <div class="modal-header">
          <h5 class="modal-title">Reset Password · <span id="rstPwdUsername"></span></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <p class="sub small">Sets a new temporary password and requires the user to change it upon next login (BR-46).</p>
          <label class="lc-label">New Temporary Password (min <?= MIN_PASSWORD_LENGTH ?> chars)</label>
          <input class="lc-input" type="text" name="temp_password" value="ResetPass2026" minlength="<?= MIN_PASSWORD_LENGTH ?>" required>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn-lc ghost" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn-lc">Reset Password</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
function toggleRoleFields(role) {
  const isDoc = (role === 'Doctor');
  document.getElementById('accDisplayNameWrap').classList.toggle('d-none', isDoc);
  document.getElementById('accDoctorLinkWrap').classList.toggle('d-none', !isDoc);
}
document.getElementById('editAccountModal')?.addEventListener('show.bs.modal', function (e) {
  const btn = e.relatedTarget;
  if (!btn) return;
  document.getElementById('editAccId').value      = btn.dataset.id;
  document.getElementById('editAccUser').value    = btn.dataset.username;
  document.getElementById('editAccDisplay').value = btn.dataset.display;
  document.getElementById('editAccDisplayWrap').classList.toggle('d-none', btn.dataset.role === 'Doctor');
});
document.getElementById('resetPwdModal')?.addEventListener('show.bs.modal', function (e) {
  const btn = e.relatedTarget;
  if (!btn) return;
  document.getElementById('rstPwdUserId').value = btn.dataset.id;
  document.getElementById('rstPwdUsername').textContent = btn.dataset.username;
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
