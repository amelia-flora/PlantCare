/**
 * PlantCare – Care History CRUD JS (js/history.js)
 */
(function () {
  'use strict';

  const API = window.PlantCareAPI;
  const esc = API.escapeHtml;
  let allPlants = [];
  let rows = [];
  let editingId = null;
  let deleteId = null;
  let pendingTimer = null;

  function renderStats(stats) {
    const el = document.getElementById('ch-stats');
    if (!el) return;
    el.innerHTML = `
      <div class="ch-stat"><div class="ch-stat-icon"><i class="bi bi-clock-history"></i></div>
        <div><span>Total Riwayat</span><strong>${stats.total ?? 0}</strong></div></div>
      <div class="ch-stat"><div class="ch-stat-icon"><i class="bi bi-droplet-fill"></i></div>
        <div><span>Penyiraman</span><strong>${stats.watering ?? 0}</strong></div></div>
      <div class="ch-stat"><div class="ch-stat-icon"><i class="bi bi-moisture"></i></div>
        <div><span>Pemupukan</span><strong>${stats.fertilizing ?? 0}</strong></div></div>
      <div class="ch-stat"><div class="ch-stat-icon"><i class="bi bi-calendar-check"></i></div>
        <div><span>Bulan Ini</span><strong>${stats.this_month ?? 0}</strong></div></div>
    `;
  }

  function populatePlantSelects() {
    const filterSel = document.getElementById('ch-plant');
    const formSel   = document.getElementById('ch-f-plant');
    const opts = allPlants.map(p => `<option value="${p.id}">${esc(p.name)}</option>`).join('');
    if (filterSel) filterSel.innerHTML = '<option value="">Semua tanaman</option>' + opts;
    if (formSel) formSel.innerHTML = opts;
  }

  function renderTable() {
    const body  = document.getElementById('ch-body');
    const count = document.getElementById('ch-count');
    if (count) count.textContent = `Menampilkan ${rows.length} catatan riwayat`;
    if (!body) return;

    if (!rows.length) {
      body.innerHTML = `<tr><td colspan="6" style="text-align:center;color:var(--secondary-text);padding:32px">Belum ada catatan riwayat yang sesuai.</td></tr>`;
      return;
    }

    body.innerHTML = rows.map(r => {
      const isWater = r.care_type === 'Penyiraman';
      const st = r.saga_status || 'confirmed';
      const stLabel = st === 'pending' ? 'Menunggu' : st === 'failed' ? 'Gagal (Rollback)' : 'Selesai';
      const stIcon  = st === 'pending' ? 'bi-hourglass-split' : st === 'failed' ? 'bi-x-circle' : 'bi-check-circle';
      return `
        <tr>
          <td>${esc(API.fmtDateId(r.care_date))}</td>
          <td>
            <div class="ch-plant">
              <img src="${esc(API.resolveImg(r.plant_image))}" alt="${esc(r.plant_name)}"
                   onerror="this.src='${API.BASE}/assets/images/monstera.jpg'" />
              <span>${esc(r.plant_name)}</span>
            </div>
          </td>
          <td>
            <span class="ch-type">
              <i class="bi ${isWater ? 'bi-droplet-fill' : 'bi-moisture'}"></i> ${esc(r.care_type)}
            </span>
          </td>
          <td class="ch-notes">${esc(r.notes || '—')}</td>
          <td><span class="saga-badge ${esc(st)}"><i class="bi ${stIcon}"></i> ${stLabel}</span></td>
          <td class="ch-act">
            <button type="button" class="ch-btn ch-btn-sm" title="Ubah" data-edit="${r.id}"><i class="bi bi-pencil"></i></button>
            <button type="button" class="ch-btn ch-btn-sm ch-btn-icon-del" title="Hapus" data-del="${r.id}"><i class="bi bi-trash3"></i></button>
          </td>
        </tr>`;
    }).join('');
  }

  async function loadHistories() {
    const params = new URLSearchParams({
      q:        (document.getElementById('ch-search')?.value || '').trim(),
      type:     document.getElementById('ch-type')?.value || '',
      plant_id: document.getElementById('ch-plant')?.value || '',
      sort:     document.getElementById('ch-sort')?.value || 'desc',
    });
    try {
      const json = await API.get('/api/history?' + params.toString());
      rows = Array.isArray(json.data) ? json.data : [];
      renderStats(json.stats || {});
      renderTable();
      // Status 'Menunggu' berubah setelah worker selesai (Saga), jadi tabel dimuat ulang sampai selesai.
      clearTimeout(pendingTimer);
      if (rows.some(r => r.saga_status === 'pending')) pendingTimer = setTimeout(loadHistories, 3000);
    } catch (e) {
      console.error('Gagal memuat riwayat:', e);
    }
  }

  function openModal(item) {
    const modal = document.getElementById('ch-modal');
    const title = document.getElementById('ch-modal-title');
    const err   = document.getElementById('ch-error');
    const plantSel = document.getElementById('ch-f-plant');
    if (err) err.textContent = '';
    plantSel.querySelectorAll('option[data-deleted="1"]').forEach(o => o.remove());

    if (item) {
      editingId = item.id;
      title.textContent = 'Ubah Riwayat';
      const plantId = String(item.plant_id);
      if (!Array.from(plantSel.options).some(o => o.value === plantId)) {
        const opt = document.createElement('option');
        opt.value = plantId;
        opt.dataset.deleted = '1';
        opt.textContent = (item.plant_name || 'Tanaman') + ' (sudah dihapus)';
        plantSel.appendChild(opt);
      }
      plantSel.value = plantId;
      document.getElementById('ch-f-type').value  = item.care_type;
      document.getElementById('ch-f-date').value  = item.care_date;
      document.getElementById('ch-f-notes').value = item.notes || '';
    } else {
      editingId = null;
      title.textContent = 'Tambah Riwayat';
      if (plantSel.options.length) plantSel.selectedIndex = 0;
      const today = new Date();
      const iso = today.getFullYear() + '-' + String(today.getMonth() + 1).padStart(2, '0') + '-' + String(today.getDate()).padStart(2, '0');
      document.getElementById('ch-f-date').value  = iso;
      document.getElementById('ch-f-type').value  = 'Penyiraman';
      document.getElementById('ch-f-notes').value = '';
    }
    modal.hidden = false;
  }

  function closeModal() {
    document.getElementById('ch-modal').hidden = true;
    editingId = null;
  }

  document.addEventListener('DOMContentLoaded', async () => {
    try {
      const pJson = await API.get('/api/plants');
      allPlants = Array.isArray(pJson.data) ? pJson.data : [];
      populatePlantSelects();
    } catch (e) {}

    document.getElementById('ch-search')?.addEventListener('input', loadHistories);
    document.getElementById('ch-type')?.addEventListener('change', loadHistories);
    document.getElementById('ch-plant')?.addEventListener('change', loadHistories);
    document.getElementById('ch-sort')?.addEventListener('change', loadHistories);

    document.getElementById('ch-add')?.addEventListener('click', () => openModal(null));
    document.getElementById('ch-cancel')?.addEventListener('click', closeModal);

    document.getElementById('ch-save')?.addEventListener('click', async () => {
      const err = document.getElementById('ch-error');
      const payload = {
        plant_id:  Number(document.getElementById('ch-f-plant').value),
        care_type: document.getElementById('ch-f-type').value,
        care_date: document.getElementById('ch-f-date').value,
        notes:     document.getElementById('ch-f-notes').value.trim(),
      };
      if (!payload.plant_id || !payload.care_date) {
        err.textContent = 'Tanaman dan tanggal perawatan wajib diisi.';
        return;
      }
      try {
        if (editingId) await API.put('/api/history/' + editingId, payload);
        else await API.post('/api/history', payload, { idempotent: true });
        closeModal();
        await loadHistories();
      } catch (e) {
        err.textContent = e.message || 'Gagal menyimpan riwayat.';
      }
    });

    document.getElementById('ch-body')?.addEventListener('click', e => {
      const editBtn = e.target.closest('button[data-edit]');
      const delBtn  = e.target.closest('button[data-del]');
      if (editBtn) {
        const item = rows.find(r => r.id === Number(editBtn.dataset.edit));
        if (item) openModal(item);
      } else if (delBtn) {
        const item = rows.find(r => r.id === Number(delBtn.dataset.del));
        if (!item) return;
        deleteId = item.id;
        document.getElementById('ch-del-text').textContent =
          `Hapus catatan ${item.care_type} untuk "${item.plant_name}" pada ${API.fmtDateId(item.care_date)}?`;
        document.getElementById('ch-del-modal').hidden = false;
      }
    });

    document.getElementById('ch-del-no')?.addEventListener('click', () => {
      document.getElementById('ch-del-modal').hidden = true;
      deleteId = null;
    });
    document.getElementById('ch-del-yes')?.addEventListener('click', async () => {
      if (!deleteId) return;
      try {
        await API.del('/api/history/' + deleteId);
        document.getElementById('ch-del-modal').hidden = true;
        deleteId = null;
        await loadHistories();
      } catch (e) {
        alert(e.message || 'Gagal menghapus catatan riwayat.');
      }
    });

    await loadHistories();
  });
})();
