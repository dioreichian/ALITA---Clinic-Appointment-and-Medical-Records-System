<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

AccessGuard::requireRole(['Staff']);

$receiptId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$receipt = $receiptId !== false && $receiptId !== null && $receiptId > 0
    ? Receipt::findById($receiptId)
    : null;

if (!$receipt) {
    http_response_code(404);
} elseif ($receipt['payment_status'] !== 'Paid') {
    http_response_code(403);
}

$canPrint = $receipt !== null && $receipt['payment_status'] === 'Paid';
$pageTitle = 'Print Receipt';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="color-scheme" content="light">
  <title><?= e($pageTitle) ?> · <?= e(APP_NAME) ?></title>
  <link rel="icon" type="image/svg+xml" href="<?= e(BASE_URL) ?>/assets/img/alita-mark.svg">
  <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/receipt-print.css">
</head>
<body>
  <nav class="print-actions" aria-label="Receipt actions">
    <a href="<?= e(BASE_URL) ?>/pages/receipts.php">Back to Receipts</a>
    <?php if ($canPrint): ?>
      <button type="button" onclick="window.print()">Print Receipt</button>
    <?php endif; ?>
  </nav>

  <?php if (!$receipt): ?>
    <main class="receipt error">
      <h1>Receipt not found</h1>
      <p>The requested receipt does not exist or is unavailable.</p>
    </main>
  <?php elseif (!$canPrint): ?>
    <main class="receipt error">
      <h1>Receipt not yet printable</h1>
      <p>Only paid receipts can be printed. Complete the visit and record payment first.</p>
    </main>
  <?php else: ?>
    <main class="receipt">
      <header class="receipt-brand">
        <img src="<?= e(BASE_URL) ?>/assets/img/alita-mark.svg" alt="">
        <div>
          <h1><?= e(APP_NAME) ?></h1>
          <p><?= e(APP_SUBTITLE) ?></p>
        </div>
      </header>

      <div class="receipt-title">
        <h2>Clinic Receipt</h2>
        <span class="status status-<?= e(strtolower($receipt['payment_status'])) ?>">
          <?= e(strtoupper($receipt['payment_status'])) ?>
        </span>
      </div>

      <dl class="receipt-details">
        <div><dt>Receipt No.</dt><dd><?= e($receipt['receipt_no']) ?></dd></div>
        <div><dt>Issued</dt><dd><?= e(date('M j, Y g:i A', strtotime($receipt['created_at']))) ?></dd></div>
        <div><dt>Patient</dt><dd><?= e($receipt['patient_name']) ?></dd></div>
        <?php if (!empty($receipt['patient_contact'])): ?>
          <div><dt>Contact</dt><dd><?= e($receipt['patient_contact']) ?></dd></div>
        <?php endif; ?>
        <div><dt>Visit</dt><dd><?= e(formatDateHuman($receipt['appt_date'])) ?> · <?= e(formatTime12($receipt['start_time'])) ?></dd></div>
        <div><dt>Doctor</dt><dd><?= e($receipt['doctor_name']) ?></dd></div>
        <div><dt>Service</dt><dd><?= e($receipt['service_name']) ?></dd></div>
      </dl>

      <div class="receipt-total">
        <span>Total</span>
        <strong>₱<?= number_format((float) $receipt['fee'], 2) ?></strong>
      </div>

      <?php if ($receipt['payment_status'] === 'Paid'): ?>
        <dl class="receipt-details payment-details">
          <div><dt>Paid</dt><dd><?= $receipt['paid_at'] ? e(date('M j, Y g:i A', strtotime($receipt['paid_at']))) : 'Yes' ?></dd></div>
          <?php if (!empty($receipt['received_by_name'])): ?>
            <div><dt>Received by</dt><dd><?= e($receipt['received_by_name']) ?></dd></div>
          <?php endif; ?>
        </dl>
      <?php endif; ?>

      <footer class="receipt-footer">
        <p>Thank you for choosing <?= e(APP_NAME) ?>.</p>
        <small>Computer-generated clinic receipt · Please keep this copy for your records.</small>
      </footer>
    </main>
  <?php endif; ?>
</body>
</html>
