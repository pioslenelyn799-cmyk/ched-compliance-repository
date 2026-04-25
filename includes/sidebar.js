// sidebar.js - Enhanced with accessibility and smooth toggling

document.addEventListener('DOMContentLoaded', function () {
  'use strict';

  const STORAGE_KEY = 'sidebarCollapsed';

  // Elements
  const sidebar = document.getElementById('mainSidebar');
  const toggleBtn = document.getElementById('sidebarToggleBtn');

  // Helper: set sidebar state
  function setSidebarState(collapsed) {
    if (!sidebar) return;

    document.body.classList.toggle('sidebar-collapsed', collapsed);
    sidebar.classList.toggle('collapsed', collapsed);

    // Update ARIA attribute for accessibility
    if (toggleBtn) {
      toggleBtn.setAttribute('aria-expanded', (!collapsed).toString());
    }

    try {
      localStorage.setItem(STORAGE_KEY, collapsed ? '1' : '0');
    } catch (e) {
      console.warn('localStorage not available', e);
    }
  }

  // Restore state
  try {
    const savedState = localStorage.getItem(STORAGE_KEY);
    setSidebarState(savedState === '1');
  } catch (e) {
    setSidebarState(false);
  }

  // Toggle button click
  if (toggleBtn && sidebar) {
    toggleBtn.addEventListener('click', function () {
      setSidebarState(!sidebar.classList.contains('collapsed'));
    });
  }

  // --- Notification dropdown ---
  const notifBtn = document.getElementById('notifBtn');
  const notifDropdown = document.getElementById('notifDropdown');

  if (notifBtn && notifDropdown) {
    notifBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      notifDropdown.classList.toggle('show');
      if (notifDropdown.classList.contains('show')) {
        // Mark as read
        fetch('mark_notifications_read.php', { method: 'POST' })
          .then(() => {
            const badge = document.getElementById('notifCountBadge');
            if (badge) badge.style.display = 'none';
          })
          .catch(() => {});
      }
    });

    document.addEventListener('click', function (e) {
      if (!notifDropdown.contains(e.target) && e.target !== notifBtn) {
        notifDropdown.classList.remove('show');
      }
    });
  }

  // --- Data-confirm links ---
  document.querySelectorAll('[data-confirm]').forEach(function (el) {
    el.addEventListener('click', function (e) {
      const msg = this.getAttribute('data-confirm') || 'Are you sure?';
      if (!confirm(msg)) e.preventDefault();
    });
  });

  // --- Auto-dismiss alerts ---
  document.querySelectorAll('.alert').forEach(function (alert) {
    setTimeout(function () {
      alert.style.transition = 'opacity 0.5s';
      alert.style.opacity = '0';
      setTimeout(function () { alert.remove(); }, 500);
    }, 5000);
  });
});