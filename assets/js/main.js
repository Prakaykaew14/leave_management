// Leave Management System — Main JS

// ── Sidebar toggle (mobile) ────────────────────────────────


// ปิด sidebar เมื่อคลิกนอก
document.addEventListener('click', function(e) {
  const sidebar = document.getElementById('sidebar');
  const toggle = document.querySelector('.navbar-toggle');
  if (sidebar && toggle && !sidebar.contains(e.target) && !toggle.contains(e.target)) {
    sidebar.classList.remove('open');
  }
});

// ── Modal ──────────────────────────────────────────────────
function openModal(id) {
  const el = document.getElementById(id);
  if (el) el.classList.add('open');
}
function closeModal(id) {
  const el = document.getElementById(id);
  if (el) el.classList.remove('open');
}
// ปิด modal เมื่อคลิก overlay
document.addEventListener('click', function(e) {
  if (e.target.classList.contains('modal-overlay')) {
    e.target.classList.remove('open');
  }
});

// ── Alert auto dismiss ─────────────────────────────────────
document.addEventListener('DOMContentLoaded', function() {
  const alerts = document.querySelectorAll('.alert[data-auto-dismiss]');
  alerts.forEach(alert => {
    const ms = parseInt(alert.dataset.autoDismiss) || 4000;
    setTimeout(() => {
      alert.style.opacity = '0';
      alert.style.transition = 'opacity 0.4s';
      setTimeout(() => alert.remove(), 400);
    }, ms);
  });
});

// ── Confirm delete ─────────────────────────────────────────
function confirmDelete(msg) {
  return confirm(msg || 'ยืนยันการลบข้อมูลนี้?');
}

// ── Date helpers ───────────────────────────────────────────
function calculateDays(startId, endId, resultId) {
  const start = document.getElementById(startId);
  const end   = document.getElementById(endId);
  const result = document.getElementById(resultId);
  if (!start || !end || !result) return;

  function update() {
    if (start.value && end.value) {
      const s = new Date(start.value);
      const e = new Date(end.value);
      if (e >= s) {
        const diff = Math.ceil((e - s) / (1000*60*60*24)) + 1;
        result.value = diff;
      } else {
        result.value = 0;
      }
    }
  }
  start.addEventListener('change', update);
  end.addEventListener('change', update);
}

// ── Table search ───────────────────────────────────────────
function tableSearch(inputId, tableId) {
  const input = document.getElementById(inputId);
  const table = document.getElementById(tableId);
  if (!input || !table) return;
  input.addEventListener('keyup', function() {
    const q = this.value.toLowerCase();
    const rows = table.querySelectorAll('tbody tr');
    rows.forEach(row => {
      row.style.display = row.textContent.toLowerCase().includes(q) ? '' : 'none';
    });
  });
}

// ── Loading button ─────────────────────────────────────────
function setLoading(btn, loading) {
  if (loading) {
    btn.disabled = true;
    btn.dataset.original = btn.innerHTML;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> กำลังดำเนินการ...';
  } else {
    btn.disabled = false;
    btn.innerHTML = btn.dataset.original || btn.innerHTML;
  }
}

// ── Touch swipe to close sidebar ──────────────────────────
let touchStartX = 0;
document.addEventListener('touchstart', e => {
  touchStartX = e.touches[0].clientX;
}, { passive: true });
document.addEventListener('touchend', e => {
  const dx = e.changedTouches[0].clientX - touchStartX;
  const sidebar = document.getElementById('sidebar');
  if (sidebar && dx < -60 && sidebar.classList.contains('open')) {
    sidebar.classList.remove('open');
  }
}, { passive: true });

// ── Overlay for mobile sidebar ─────────────────────────────
function toggleSidebar() {
  const sidebar = document.getElementById('sidebar');
  const overlay = document.getElementById('sidebar-overlay');
  sidebar.classList.toggle('open');
  if (overlay) overlay.classList.toggle('open');
}