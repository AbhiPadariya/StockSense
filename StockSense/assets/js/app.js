// StockSense - Client JavaScript

document.addEventListener('DOMContentLoaded', function () {
  // 1. Mobile Sidebar Toggle
  const hamburgerBtn = document.getElementById('hamburgerBtn');
  const sidebar = document.getElementById('appSidebar');
  const sidebarOverlay = document.getElementById('sidebarOverlay');

  if (hamburgerBtn && sidebar && sidebarOverlay) {
    hamburgerBtn.addEventListener('click', function () {
      sidebar.classList.toggle('show');
      sidebarOverlay.classList.toggle('show');
    });

    sidebarOverlay.addEventListener('click', function () {
      sidebar.classList.remove('show');
      sidebarOverlay.classList.remove('show');
    });
  }

  // 2. Alert Dismissal
  document.querySelectorAll('.alert-close').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const alert = this.closest('.alert');
      if (alert) {
        alert.style.transition = 'opacity 0.2s ease, transform 0.2s ease';
        alert.style.opacity = '0';
        alert.style.transform = 'translateY(-10px)';
        setTimeout(() => alert.remove(), 200);
      }
    });
  });

  // 3. Simple Client Search / Table Filter
  const tableSearchInput = document.getElementById('tableSearchInput');
  if (tableSearchInput) {
    tableSearchInput.addEventListener('input', function () {
      const query = this.value.toLowerCase().trim();
      const targetTable = document.querySelector(this.getAttribute('data-table') || '.filterable-table');
      if (!targetTable) return;

      const rows = targetTable.querySelectorAll('tbody tr');
      rows.forEach(function (row) {
        const text = row.textContent.toLowerCase();
        row.style.display = text.includes(query) ? '' : 'none';
      });
    });
  }

  // 4. Modal Helpers
  window.openModal = function (modalId) {
    const modal = document.getElementById(modalId);
    if (modal) modal.classList.add('show');
  };

  window.closeModal = function (modalId) {
    const modal = document.getElementById(modalId);
    if (modal) modal.classList.remove('show');
  };

  // Close modals when clicking backdrop
  document.querySelectorAll('.modal-backdrop').forEach(function (modal) {
    modal.addEventListener('click', function (e) {
      if (e.target === this) {
        this.classList.remove('show');
      }
    });
  });

  // 5. Danger Zone Confirmation Check
  const dangerZoneForm = document.getElementById('dangerZoneForm');
  const deleteConfirmInput = document.getElementById('deleteConfirmInput');
  if (dangerZoneForm && deleteConfirmInput) {
    dangerZoneForm.addEventListener('submit', function (e) {
      if (deleteConfirmInput.value.trim() !== 'DELETE') {
        e.preventDefault();
        alert('Please type DELETE in capital letters to confirm this irreversible action.');
        deleteConfirmInput.focus();
      }
    });
  }
});

