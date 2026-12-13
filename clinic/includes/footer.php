<?php
declare(strict_types=1);
$flashMsg = consumeFlash();
?>
      </div><!-- /.enter -->
    </main><!-- /.app-content -->
  </div><!-- /.col-main -->
</div><!-- /.app -->

<!-- Bootstrap 5 Toast Container -->
<div class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index: 1090;">
  <div id="liveToast" class="toast glass border-0" role="alert" aria-live="assertive" aria-atomic="true">
    <div class="d-flex align-items-center p-2">
      <div class="toast-body d-flex align-items-center gap-2 fw-medium" id="liveToastBody"></div>
      <button type="button" class="btn-close me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
    </div>
  </div>
</div>

<script>
  window.LC_CONFIG = {
    baseUrl: <?= json_encode(BASE_URL) ?>,
    pollInterval: <?= (int) POLL_INTERVAL_MS ?>,
    flash: <?= json_encode($flashMsg) ?>
  };
  // Keep fixed-position modals outside the app's glass/overflow stacking context.
  document.querySelectorAll('.modal').forEach(modal => document.body.appendChild(modal));
  const mobileNav = document.getElementById('mobileNavDrawer');
  if (mobileNav) document.body.appendChild(mobileNav);
</script>
<script src="<?= e(BASE_URL) ?>/assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
<script src="<?= e(BASE_URL) ?>/assets/js/app.js"></script>
</body>
</html>
