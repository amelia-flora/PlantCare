/**
 * PlantCare – Watering Schedule JS (js/watering.js)
 */
(function () {
  'use strict';

  const API = window.PlantCareAPI;
  const esc = API.escapeHtml;
  let allItems = [];
  let state = { status: 'all', q: '', sort: 'next_date_asc' };

  function updateCounts(counts) {
    ['all', 'overdue', 'due-today', 'upcoming', 'completed'].forEach(k => {
      const s = document.getElementById('ws-stat-' + k);
      const p = document.getElementById('ws-pill-' + k);
      if (s) s.textContent = counts[k] ?? 0;
      if (p) p.textContent = counts[k] ?? 0;
    });
    const summary = document.getElementById('ws-banner-summary');
    if (summary) {
      summary.textContent = `${counts.overdue || 0} terlambat, ${counts['due-today'] || 0} jatuh hari ini, dan ${counts.completed || 0} selesai hari ini.`;
    }
  }

  function syncActiveControls() {
    document.querySelectorAll('.sc-stat-card[data-stat-filter]').forEach(el => {
      el.classList.toggle('active', el.dataset.statFilter === state.status);
    });
    document.querySelectorAll('#ws-filter-pills .sc-pill').forEach(el => {
      el.classList.toggle('active', el.dataset.status === state.status);
    });
    const sel = document.getElementById('ws-status-select');
    if (sel) sel.value = state.status;
    const resetLink = document.getElementById('ws-reset-filter');
    if (resetLink) {
      resetLink.classList.toggle('visible', state.status !== 'all' || state.q !== '' || state.sort !== 'next_date_asc');
    }
  }

  async function loadSchedules() {
    syncActiveControls();
    const params = new URLSearchParams({
      mode: 'watering',
      status: state.status,
      q: state.q,
      sort: state.sort,
    });
    try {
      const json = await API.get('/api/schedules?' + params.toString());
      allItems = Array.isArray(json.data) ? json.data : [];
      updateCounts(json.counts || {});

      const grid  = document.getElementById('ws-schedule-grid');
      const empty = document.getElementById('ws-empty-state');
      const badge = document.getElementById('ws-count-badge');
      if (badge) badge.textContent = `${allItems.length} Jadwal`;

      if (!allItems.length) {
        grid.innerHTML = '';
        empty.style.display = 'block';
      } else {
        empty.style.display = 'none';
        grid.innerHTML = allItems.map(i => window.ScheduleCard.render(i, 'watering')).join('');
      }
    } catch (e) {
      console.error('Gagal memuat jadwal penyiraman:', e);
    }
  }

  function openEditModal(id) {
    const item = allItems.find(x => x.id === id);
    if (!item) return;
    document.getElementById('ws-form-schedule-id').value = item.id;
    document.getElementById('ws-form-next-date').value   = item.next_date;
    document.getElementById('ws-form-frequency').value   = item.frequency_days;
    document.getElementById('ws-form-time').value        = item.time_slot || 'Pagi Hari';
    document.getElementById('ws-form-notes').value       = item.notes || '';
    document.getElementById('ws-modal-plant').innerHTML  = `<strong>${esc(item.plant_name)}</strong> · ${esc(item.plant_location)}`;
    document.getElementById('ws-modal-overlay').classList.add('active');
  }

  function closeModal() {
    document.getElementById('ws-modal-overlay').classList.remove('active');
  }

  document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.sc-stat-card[data-stat-filter]').forEach(el => {
      el.addEventListener('click', () => { state.status = el.dataset.statFilter; loadSchedules(); });
    });
    document.querySelectorAll('#ws-filter-pills .sc-pill').forEach(el => {
      el.addEventListener('click', () => { state.status = el.dataset.status; loadSchedules(); });
    });
    document.getElementById('ws-status-select')?.addEventListener('change', e => { state.status = e.target.value; loadSchedules(); });
    document.getElementById('ws-sort-select')?.addEventListener('change', e => { state.sort = e.target.value; loadSchedules(); });

    const searchInput = document.getElementById('ws-search-input');
    searchInput?.addEventListener('input', () => { state.q = searchInput.value.trim(); loadSchedules(); });
    document.getElementById('ws-search-clear')?.addEventListener('click', () => {
      if (searchInput) searchInput.value = '';
      state.q = '';
      loadSchedules();
    });

    const reset = () => {
      state = { status: 'all', q: '', sort: 'next_date_asc' };
      if (searchInput) searchInput.value = '';
      const sortEl = document.getElementById('ws-sort-select');
      if (sortEl) sortEl.value = 'next_date_asc';
      loadSchedules();
    };
    document.getElementById('ws-reset-filter')?.addEventListener('click', reset);
    document.getElementById('ws-empty-reset')?.addEventListener('click', reset);

    document.getElementById('ws-schedule-grid')?.addEventListener('click', async e => {
      const btn = e.target.closest('button[data-action]');
      if (!btn) return;
      const id = Number(btn.dataset.id);
      if (btn.dataset.action === 'edit') {
        openEditModal(id);
      } else if (btn.dataset.action === 'toggle-complete') {
        btn.disabled = true;
        try {
          if (btn.dataset.done === '1') {
            await API.post(`/api/schedules/${id}/undo`, {});
          } else {
            await API.post(`/api/schedules/${id}/complete`, {}, { idempotent: true });
          }
          await loadSchedules();
          setTimeout(() => window.PlantCareNotif && window.PlantCareNotif.refresh(), 500);
        } catch (err) {
          alert(err.message || 'Gagal memperbarui status jadwal.');
        } finally {
          btn.disabled = false;
        }
      }
    });

    document.getElementById('ws-modal-close')?.addEventListener('click', closeModal);
    document.getElementById('ws-modal-cancel')?.addEventListener('click', closeModal);
    document.getElementById('ws-edit-form')?.addEventListener('submit', async e => {
      e.preventDefault();
      const id = document.getElementById('ws-form-schedule-id').value;
      try {
        await API.put(`/api/schedules/${id}`, {
          next_date:      document.getElementById('ws-form-next-date').value,
          frequency_days: Number(document.getElementById('ws-form-frequency').value),
          time_slot:      document.getElementById('ws-form-time').value,
          notes:          document.getElementById('ws-form-notes').value.trim(),
        });
        closeModal();
        await loadSchedules();
      } catch (err) {
        alert(err.message || 'Gagal menyimpan perubahan jadwal.');
      }
    });

    loadSchedules();
  });
})();
