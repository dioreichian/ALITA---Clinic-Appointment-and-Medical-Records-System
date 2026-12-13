document.addEventListener('DOMContentLoaded', () => {
  // 1. Light / Dark Mode Switcher
  const themeBtn = document.getElementById('themeToggleBtn');
  const themeIcon = document.getElementById('themeToggleIcon');
  const root = document.documentElement;
  const themeKey = window.ALITA_THEME_KEY || 'alita_theme_guest';
  const sidebarKey = window.ALITA_SIDEBAR_KEY || '';

  function getEffectiveTheme() {
    return root.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
  }

  function applyTheme(theme) {
    root.setAttribute('data-theme', theme);
    root.setAttribute('data-bs-theme', theme);
    try { localStorage.setItem(themeKey, theme); } catch (error) {}
    if (themeIcon) {
      themeIcon.className = theme === 'dark' ? 'bi bi-sun-fill text-warning' : 'bi bi-moon-stars';
    }
    if (themeBtn) {
      const label = theme === 'dark' ? 'Switch to light theme' : 'Switch to dark theme';
      themeBtn.setAttribute('aria-label', label);
      themeBtn.setAttribute('title', label);
    }
  }

  if (themeBtn) {
    applyTheme(getEffectiveTheme());
    themeBtn.addEventListener('click', () => {
      const next = getEffectiveTheme() === 'dark' ? 'light' : 'dark';
      applyTheme(next);
    });
  }

  // 2. Collapsible desktop navigation, stored separately for each account.
  const sidebarBtn = document.getElementById('sidebarCollapseBtn');
  if (sidebarBtn) {
    const syncSidebarButton = () => {
      const collapsed = root.getAttribute('data-sidebar-collapsed') === 'true';
      sidebarBtn.setAttribute('aria-label', collapsed ? 'Expand navigation' : 'Collapse navigation');
      sidebarBtn.setAttribute('title', collapsed ? 'Expand navigation' : 'Collapse navigation');
      sidebarBtn.setAttribute('aria-expanded', String(!collapsed));
      sidebarBtn.innerHTML = `<i class="bi ${collapsed ? 'bi-layout-sidebar' : 'bi-layout-sidebar-inset'}"></i>`;
    };
    syncSidebarButton();
    sidebarBtn.addEventListener('click', () => {
      const collapsed = root.getAttribute('data-sidebar-collapsed') === 'true';
      if (collapsed) {
        root.removeAttribute('data-sidebar-collapsed');
      } else {
        root.setAttribute('data-sidebar-collapsed', 'true');
      }
      try {
        if (sidebarKey) localStorage.setItem(sidebarKey, collapsed ? 'expanded' : 'collapsed');
      } catch (error) {}
      syncSidebarButton();
    });
  }

  // 3. Bootstrap 5 Toast Helper
  window.showClinicToast = function (message, type = 'primary') {
    const toastEl = document.getElementById('liveToast');
    const bodyEl = document.getElementById('liveToastBody');
    if (!toastEl || !bodyEl || typeof bootstrap === 'undefined') return;

    const iconMap = {
      success: 'bi-check-circle-fill text-success',
      danger: 'bi-exclamation-octagon-fill text-danger',
      warning: 'bi-exclamation-triangle-fill text-warning',
      info: 'bi-info-circle-fill text-info',
      primary: 'bi-bell-fill text-primary'
    };
    const iconCls = iconMap[type] || iconMap.primary;
    bodyEl.innerHTML = `<i class="bi ${iconCls} fs-5"></i><span>${escapeHtml(message)}</span>`;
    const toast = bootstrap.Toast.getOrCreateInstance(toastEl, { delay: 3800 });
    toast.show();
  };

  function escapeHtml(str) {
    const div = document.createElement('div');
    div.textContent = str;
    return div.innerHTML;
  }

  // Trigger session flash message in Bootstrap Toast
  if (window.LC_CONFIG && window.LC_CONFIG.flash && window.LC_CONFIG.flash.message) {
    showClinicToast(window.LC_CONFIG.flash.message, window.LC_CONFIG.flash.type || 'primary');
  }

  // 4. Smooth Counter Animation for Bento Dashboard Tiles
  document.querySelectorAll('.num[data-n]').forEach((el) => {
    const target = parseInt(el.dataset.n || '0', 10);
    const t0 = performance.now();
    function step(now) {
      const p = Math.min(1, (now - t0) / 550);
      el.textContent = Math.round(target * (1 - Math.pow(1 - p, 3)));
      if (p < 1) requestAnimationFrame(step);
    }
    requestAnimationFrame(step);
  });

  // 5. Next Available Finder button on Day Schedule
  const nextAvailBtn = document.getElementById('btnNextAvailable');
  if (nextAvailBtn) {
    nextAvailBtn.addEventListener('click', async () => {
      const docId = nextAvailBtn.dataset.doctorId || '0';
      const date = nextAvailBtn.dataset.date || '';
      const resultBox = document.getElementById('nextAvailableResults');
      try {
        const res = await fetch(`${window.LC_CONFIG.baseUrl}/api/next_available.php?doctor_id=${encodeURIComponent(docId)}&date=${encodeURIComponent(date)}`);
        const data = await res.json();
        if (!data.slots || data.slots.length === 0) {
          showClinicToast('No open slots found in the next 14 days.', 'warning');
          return;
        }
        // Highlight first matching slot on current day grid if visible
        document.querySelectorAll('.slot.hl').forEach(s => s.classList.remove('hl'));
        const first = data.slots[0];
        const cell = document.querySelector(`.slot.open[data-doc="${first.doctor_id}"][data-time="${first.start_time}"]`);
        if (cell && first.date === date) {
          cell.classList.add('hl');
          cell.scrollIntoView({ block: 'center', behavior: 'smooth' });
        }
        if (resultBox) {
          resultBox.classList.remove('d-none');
          resultBox.innerHTML = `
            <div class="d-flex justify-content-between align-items-center mb-2">
              <strong><i class="bi bi-lightning-charge-fill text-warning"></i> Earliest Open Slots</strong>
              <button type="button" class="btn-close btn-sm" onclick="this.closest('#nextAvailableResults').classList.add('d-none')"></button>
            </div>
            <div class="d-flex flex-wrap gap-2">
              ${data.slots.map(s => `
                <a class="btn-lc sm ghost" href="${window.LC_CONFIG.baseUrl}/pages/book.php?doctor_id=${s.doctor_id}&date=${s.date}&time=${encodeURIComponent(s.start_time)}">
                  ${escapeHtml(s.doctor_name)} · ${escapeHtml(s.date_label)} at ${escapeHtml(s.time_label)}
                </a>
              `).join('')}
            </div>
          `;
        }
        showClinicToast(`Next available: ${first.doctor_name} on ${first.date_label} at ${first.time_label}`, 'success');
      } catch (err) {
        showClinicToast('Unable to check next available slots.', 'danger');
      }
    });
  }

  // 6. 20-Second Live Polling for Dashboard & Waiting List Sync
  const pollIndicator = document.getElementById('liveSyncBadge');
  if (pollIndicator && window.LC_CONFIG && window.LC_CONFIG.pollInterval > 0) {
    let lastSignature = pollIndicator.dataset.signature || '';
    setInterval(async () => {
      // Avoid interrupting user while typing in a modal or form
      if (document.querySelector('.modal.show') || ['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName)) {
        return;
      }
      try {
        const res = await fetch(`${window.LC_CONFIG.baseUrl}/api/poll_status.php`, { cache: 'no-store' });
        if (!res.ok) return;
        const data = await res.json();
        if (data.signature && lastSignature && data.signature !== lastSignature) {
          window.location.reload();
        }
        lastSignature = data.signature || lastSignature;
      } catch (e) {}
    }, window.LC_CONFIG.pollInterval);
  }
});
