/**
 * Mwangi Wangondu & Associates — Portal Vanilla JS Behaviors
 */
(function () {
  'use strict';

  // Mobile sidebar drawer toggle
  const menuBtn = document.getElementById('mobileMenuBtn');
  const sidebar = document.getElementById('portalSidebar');
  const backdrop = document.getElementById('sidebarBackdrop');

  function toggleSidebar(forceState) {
    if (!sidebar || !backdrop) return;
    const isOpen = typeof forceState === 'boolean' ? forceState : !sidebar.classList.contains('open');
    sidebar.classList.toggle('open', isOpen);
    backdrop.classList.toggle('open', isOpen);
    if (menuBtn) {
      menuBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    }
  }

  if (menuBtn) {
    menuBtn.addEventListener('click', function () {
      toggleSidebar();
    });
  }
  if (backdrop) {
    backdrop.addEventListener('click', function () {
      toggleSidebar(false);
    });
  }

  // Notification popover toggle
  const notifBtn = document.getElementById('notifToggleBtn');
  const notifPopover = document.getElementById('notifPopover');

  if (notifBtn && notifPopover) {
    notifBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      const willOpen = !notifPopover.classList.contains('open');
      notifPopover.classList.toggle('open', willOpen);
      notifBtn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
    });

    document.addEventListener('click', function (e) {
      if (!notifPopover.contains(e.target) && e.target !== notifBtn) {
        notifPopover.classList.remove('open');
        notifBtn.setAttribute('aria-expanded', 'false');
      }
    });
  }

  // Password visibility toggle
  document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const targetId = btn.getAttribute('data-toggle-password');
      const input = document.getElementById(targetId);
      if (!input) return;
      const isPassword = input.type === 'password';
      input.type = isPassword ? 'text' : 'password';
      btn.textContent = isPassword ? 'Hide' : 'Show';
    });
  });

  // Live table client-side search filter
  document.querySelectorAll('[data-table-filter]').forEach(function (input) {
    const tableId = input.getAttribute('data-table-filter');
    const table = document.getElementById(tableId);
    if (!table) return;

    input.addEventListener('input', function () {
      const query = input.value.trim().toLowerCase();
      const rows = table.querySelectorAll('tbody tr[data-search]');
      rows.forEach(function (row) {
        const hay = (row.getAttribute('data-search') || row.textContent || '').toLowerCase();
        row.style.display = query === '' || hay.indexOf(query) !== -1 ? '' : 'none';
      });
    });
  });

  // Confirm destructive or status-changing actions declaratively
  document.querySelectorAll('[data-confirm]').forEach(function (el) {
    el.addEventListener('submit', function (e) {
      const msg = el.getAttribute('data-confirm') || 'Confirm this action?';
      if (!window.confirm(msg)) {
        e.preventDefault();
      }
    });
  });

  // Dismissible flash alerts
  document.querySelectorAll('[data-dismiss-alert]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const box = btn.closest('.alert');
      if (box) box.remove();
    });
  });

  // Login form client validation and loading state
  document.querySelectorAll('form[data-auth-form]').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      const emailInput = form.querySelector('#email');
      const passInput = form.querySelector('#login_password');
      const errBox = document.getElementById('authClientError');
      const errMsg = document.getElementById('authClientErrorMsg');
      const btn = form.querySelector('[data-submit-btn]');
      const label = form.querySelector('[data-submit-label]');

      const emailVal = emailInput ? emailInput.value.trim() : '';
      const passVal = passInput ? passInput.value : '';

      if (!emailVal || emailVal.indexOf('@') === -1 || !passVal) {
        e.preventDefault();
        if (errBox && errMsg) {
          errMsg.textContent = !emailVal || emailVal.indexOf('@') === -1
            ? 'Please enter a valid company email address.'
            : 'Please enter your portal password.';
          errBox.style.display = 'flex';
        }
        if ((!emailVal || emailVal.indexOf('@') === -1) && emailInput) {
          emailInput.focus();
        } else if (passInput) {
          passInput.focus();
        }
        return;
      }

      if (errBox) {
        errBox.style.display = 'none';
      }
      if (btn && !btn.disabled) {
        btn.disabled = true;
        if (label) {
          label.textContent = 'Signing in...';
        }
      }
    });
  });
})();
