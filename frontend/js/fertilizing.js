/**
 * PlantCare – Fertilizing Schedule JS (js/fertilizing.js)
 */
(function () {
  'use strict';

  const API = window.PlantCareAPI;
  const esc = API.escapeHtml;
  let allItems = [];
  let state = { status: 'all', q: '', fertilizer: 'all', sort: 'next_date_asc' };

  function updateCounts(counts) {
    ['all', 'overdue', 'due-today', 'upcoming', 'completed'].forEach(k => {
      const s = document.getElementById('fs-stat-' + k);
      const p = document.getElementById('fs-pill-' + k);
      if (s) s.textContent = counts[k] ?? 0;
      if (p) p.textContent = counts[k] ?? 0;
    });
    const summary = document.getElementById('fs-banner-summary');
    if (summary) {
      summary.textContent = `${counts.overdue || 0} terlambat, ${counts['due-today'] || 0} jatuh hari ini, dan ${counts.completed || 0} selesai hari ini.`;
    }
  }

  function populateFertilizerTypes(items) {
    const sel = document.getElementById('fs-type-select');
    if (!sel) return;
    const current = sel.value || 'all';
    const isUnfiltered = state.status === 'all' && state.q === '' && state.fertilizer === 'all';
    const incoming = items.map(i => i.fertilizer_type).filter(Boolean);
    const existing = isUnfiltered ? [] : Array.from(sel.options).slice(1).map(o => o.value);
    const types = [...new Set([...existing, ...incoming])].sort();
    sel.innerHTML = '<option value="all">Semua Jenis Pupuk</option>' +
      types.map(t => `<option value="${esc(t)}">${esc(t)}</option>`).join('');
    sel.value = types.includes(current) ? current : 'all';
  }

  function syncActiveControls() {
    document.querySelectorAll('.sc-stat-card[data-stat-filter]').forEach(el => {
      el.classList.toggle('active', el.dataset.statFilter === state.status);
    });
    document.querySelectorAll('#fs-filter-pills .sc-pill').forEach(el => {
      el.classList.toggle('active', el.dataset.status === state.status);
    });
    const sel = document.getElementById('fs-status-select');
    if (sel) sel.value = state.status;
    const resetLink = document.getElementById('fs-reset-filter');
    if (resetLink) {
      resetLink.classList.toggle('visible', state.status !== 'all' || state.q !== '' || state.fertilizer !== 'all' || state.sort !== 'next_date_asc');
    }
  }

  async function loadSchedules() {
    syncActiveControls();
    const params = new URLSearchParams({
      mode: 'fertilizing',
      status: state.status,
      q: state.q,
      fertilizer: state.fertilizer,
      sort: state.sort,
    });
    try {
      const json = await API.get('/api/schedules?' + params.toString());
      allItems = Array.isArray(json.data) ? json.data : [];
      populateFertilizerTypes(allItems);
      updateCounts(json.counts || {});

      const grid  = document.getElementById('fs-schedule-grid');
      const empty = document.getElementById('fs-empty-state');
      const badge = document.getElementById('fs-count-badge');
      if (badge) badge.textContent = `${allItems.length} Jadwal`;

      if (!allItems.length) {
        grid.innerHTML = '';
        empty.style.display = 'block';
      } else {
        empty.style.display = 'none';
        grid.innerHTML = allItems.map(i => window.ScheduleCard.render(i, 'fertilizing')).join('');
      }
    } catch (e) {
      console.error('Gagal memuat jadwal pemupukan:', e);
    }
  }

  function openEditModal(id) {
    const item = allItems.find(x => x.id === id);
    if (!item) return;
    const freqSel = document.getElementById('fs-form-frequency');
    freqSel.querySelectorAll('option[data-custom="1"]').forEach(o => o.remove());
    const freqVal = String(item.frequency_days);
    if (freqVal && !Array.from(freqSel.options).some(o => o.value === freqVal)) {
      const opt = document.createElement('option');
      opt.value = freqVal;
      opt.dataset.custom = '1';
      opt.textContent = `Setiap ${freqVal} hari`;
      freqSel.appendChild(opt);
    }
    document.getElementById('fs-form-schedule-id').value = item.id;
    document.getElementById('fs-form-next-date').value   = item.next_date;
    freqSel.value                                        = freqVal;
    document.getElementById('fs-form-type').value        = item.fertilizer_type || '';
    document.getElementById('fs-form-time').value        = item.time_slot || 'Pagi Hari';
    document.getElementById('fs-form-notes').value       = item.notes || '';
    document.getElementById('fs-modal-plant').innerHTML  = `<strong>${esc(item.plant_name)}</strong> · ${esc(item.plant_location)}`;
    document.getElementById('fs-modal-overlay').classList.add('active');
  }

  function closeModal() {
    document.getElementById('fs-modal-overlay').classList.remove('active');
  }

  document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.sc-stat-card[data-stat-filter]').forEach(el => {
      el.addEventListener('click', () => { state.status = el.dataset.statFilter; loadSchedules(); });
    });
    document.querySelectorAll('#fs-filter-pills .sc-pill').forEach(el => {
      el.addEventListener('click', () => { state.status = el.dataset.status; loadSchedules(); });
    });
    document.getElementById('fs-status-select')?.addEventListener('change', e => { state.status = e.target.value; loadSchedules(); });
    document.getElementById('fs-type-select')?.addEventListener('change', e => { state.fertilizer = e.target.value; loadSchedules(); });
    document.getElementById('fs-sort-select')?.addEventListener('change', e => { state.sort = e.target.value; loadSchedules(); });

    const searchInput = document.getElementById('fs-search-input');
    searchInput?.addEventListener('input', () => { state.q = searchInput.value.trim(); loadSchedules(); });
    document.getElementById('fs-search-clear')?.addEventListener('click', () => {
      if (searchInput) searchInput.value = '';
      state.q = '';
      loadSchedules();
    });

    const reset = () => {
      state = { status: 'all', q: '', fertilizer: 'all', sort: 'next_date_asc' };
      if (searchInput) searchInput.value = '';
      const typeEl = document.getElementById('fs-type-select');
      if (typeEl) typeEl.value = 'all';
      const sortEl = document.getElementById('fs-sort-select');
      if (sortEl) sortEl.value = 'next_date_asc';
      loadSchedules();
    };
    document.getElementById('fs-reset-filter')?.addEventListener('click', reset);
    document.getElementById('fs-empty-reset')?.addEventListener('click', reset);

    document.getElementById('fs-schedule-grid')?.addEventListener('click', async e => {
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

    document.getElementById('fs-modal-close')?.addEventListener('click', closeModal);
    document.getElementById('fs-modal-cancel')?.addEventListener('click', closeModal);
    document.getElementById('fs-edit-form')?.addEventListener('submit', async e => {
      e.preventDefault();
      const id = document.getElementById('fs-form-schedule-id').value;
      try {
        await API.put(`/api/schedules/${id}`, {
          next_date:       document.getElementById('fs-form-next-date').value,
          frequency_days:  Number(document.getElementById('fs-form-frequency').value),
          fertilizer_type: document.getElementById('fs-form-type').value.trim(),
          time_slot:       document.getElementById('fs-form-time').value,
          notes:           document.getElementById('fs-form-notes').value.trim(),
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
