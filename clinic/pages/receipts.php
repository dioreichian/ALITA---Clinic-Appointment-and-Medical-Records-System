<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

$currentUser = AccessGuard::requireRole(['Staff']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $action    = (string) ($_POST['action'] ?? '');
        $receiptId = (int) ($_POST['receipt_id'] ?? 0);

        if ($action === 'mark_paid') {
            Receipt::markPaid($receiptId, (int) $currentUser->getId());
            flash('success', 'Receipt marked Paid.');
        } elseif ($action === 'change_service') {
            $newServiceId = (int) ($_POST['service_id'] ?? 0);
            Receipt::changeService($receiptId, $newServiceId, (int) $currentUser->getId());
            flash('success', 'Receipt service and snapshot fee updated.');
        }
    } catch (Throwable $e) {
        flash('danger', safeErrorMessage($e));
    }
    header('Location: ' . BASE_URL . '/pages/receipts.php');
    exit;
}

$statusFilter = trim((string) ($_GET['status'] ?? ''));
$receipts = Receipt::findAll($statusFilter !== '' ? $statusFilter : null);
$allDoctors = Doctor::findAll(false);

// Map doctor_id -> offered services for Change Service modal
$docServicesJsonMap = [];
foreach ($allDoctors as $doc) {
    $docServicesJsonMap[(int) $doc->getId()] = array_map(static fn(Service $s): array => [
        'id'    => $s->getId(),
        'name'  => $s->getName(),
        'price' => number_format($s->getPrice(), 2),
    ], $doc->getServices());
}

$pageTitle = 'Receipts';
$activePage = 'receipts';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<header class="ph">
  <div>
    <h1>Receipts</h1>
    <p class="sub mb-0">Paid only after Completed · Cancelled or No-Show receipts become Void (BR-24 to BR-29).</p>
  </div>
  <div class="tabs">
    <a href="?status=" class="<?= $statusFilter === '' ? 'on' : '' ?>">All</a>
    <a href="?status=Unpaid" class="<?= $statusFilter === 'Unpaid' ? 'on' : '' ?>">Unpaid</a>
    <a href="?status=Paid" class="<?= $statusFilter === 'Paid' ? 'on' : '' ?>">Paid</a>
    <a href="?status=Void" class="<?= $statusFilter === 'Void' ? 'on' : '' ?>">Void</a>
  </div>
</header>

<div class="glass pad">
  <div class="tw">
    <table class="tbl">
      <thead>
        <tr>
          <th>Receipt No</th>
          <th>Date</th>
          <th>Patient</th>
          <th>Doctor</th>
          <th>Service</th>
          <th>Fee</th>
          <th>Visit</th>
          <th>Payment</th>
          <th class="r">Action</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($receipts)): ?>
          <tr><td colspan="9" class="sub text-center py-4">No receipts found for this filter.</td></tr>
        <?php else: ?>
          <?php foreach ($receipts as $r):
            $rid = (int) $r['receipt_id'];
            $canPay = ($r['payment_status'] === 'Unpaid' && $r['appointment_status'] === 'Completed');
            $canChangeSrv = ($r['payment_status'] === 'Unpaid');
          ?>
            <tr>
              <td><small><b><?= e($r['receipt_no']) ?></b></small></td>
              <td><?= e(formatDateHuman($r['appt_date'])) ?></td>
              <td><b><?= e($r['patient_name']) ?></b></td>
              <td><?= e($r['doctor_name']) ?></td>
              <td><?= e($r['service_name']) ?></td>
              <td><b>₱<?= number_format((float) $r['fee'], 2) ?></b></td>
              <td><?= renderPill($r['appointment_status']) ?></td>
              <td><?= renderPill($r['payment_status']) ?></td>
              <td class="r">
                <div class="acts">
                  <?php if ($r['payment_status'] === 'Paid'): ?>
                    <a class="btn-lc sm ghost" href="<?= e(BASE_URL) ?>/pages/print_receipt.php?id=<?= $rid ?>" target="_blank" rel="noopener">
                      <i class="bi bi-printer"></i> Print
                    </a>
                  <?php endif; ?>
                  <?php if ($canChangeSrv): ?>
                    <button type="button" class="btn-lc sm ghost"
                            data-bs-toggle="modal" data-bs-target="#changeServiceModal"
                            data-receipt-id="<?= $rid ?>"
                            data-receipt-no="<?= e($r['receipt_no']) ?>"
                            data-doctor-id="<?= (int) $r['doctor_id'] ?>"
                            data-current-service-id="<?= (int) $r['service_id'] ?>">
                      Change Service
                    </button>
                  <?php endif; ?>

                  <?php if ($canPay): ?>
                    <form method="post" class="d-inline">
                      
                      <input type="hidden" name="action" value="mark_paid">
                      <input type="hidden" name="receipt_id" value="<?= $rid ?>">
                      <button type="submit" class="btn-lc sm grn">Mark Paid</button>
                    </form>
                  <?php elseif ($r['payment_status'] === 'Paid'): ?>
                    <span class="sub small">
                      Paid <?= $r['paid_at'] ? e(date('g:i A', strtotime($r['paid_at']))) : '' ?>
                    </span>
                  <?php elseif ($r['payment_status'] === 'Unpaid'): ?>
                    <span class="sub small">Awaiting Completed visit</span>
                  <?php else: ?>
                    <span class="sub small">—</span>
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

<!-- Change Service Modal  -->
<div class="modal fade" id="changeServiceModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content glass-modal">
      <form method="post">
        
        <input type="hidden" name="action" value="change_service">
        <input type="hidden" name="receipt_id" id="chgSrvReceiptId">
        <div class="modal-header">
          <h5 class="modal-title">Change Service · <span id="chgSrvReceiptNo"></span></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <p class="sub small">Only services offered by the assigned doctor are listed (BR-15). The receipt will copy the new service name and current price.</p>
          <label class="lc-label">New Service</label>
          <select class="lc-select" name="service_id" id="chgSrvSelect" required></select>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn-lc ghost" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn-lc">Update Receipt</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
const docServicesMap = <?= json_encode($docServicesJsonMap) ?>;
document.getElementById('changeServiceModal')?.addEventListener('show.bs.modal', function (e) {
  const btn = e.relatedTarget;
  if (!btn) return;
  document.getElementById('chgSrvReceiptId').value = btn.dataset.receiptId;
  document.getElementById('chgSrvReceiptNo').textContent = btn.dataset.receiptNo;
  const did = btn.dataset.doctorId;
  const curSid = parseInt(btn.dataset.currentServiceId || '0', 10);
  const sel = document.getElementById('chgSrvSelect');
  const list = docServicesMap[did] || [];
  sel.innerHTML = list.map(s => `<option value="${s.id}" ${s.id === curSid ? 'selected' : ''}>${s.name} (₱${s.price})</option>`).join('');
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
