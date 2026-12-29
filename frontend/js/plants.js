/**
 * PlantCare – Plants CRUD JS (js/plants.js)
 */
(function () {
  'use strict';

  const API = window.PlantCareAPI;
  const esc = API.escapeHtml;
  let allPlants = [];
  let deleteTargetId = null;

  function populateCategories() {
    const sel = document.getElementById('category-filter');
    if (!sel) return;
    const current = sel.value || 'all';
    const cats = [...new Set(allPlants.map(p => p.category).filter(Boolean))].sort();
    sel.innerHTML = '<option value="all">Semua Kategori</option>' +
      cats.map(c => `<option value="${esc(c)}">${esc(c)}</option>`).join('');
    sel.value = cats.includes(current) ? current : 'all';
  }

  function renderPlants(list) {
    const grid  = document.getElementById('plants-grid');
    const empty = document.getElementById('plants-empty');
    const count = document.getElementById('plants-count');
    if (!grid) return;

    if (count) count.textContent = `${list.length} Tanaman`;

    if (!list.length) {
      grid.innerHTML = '';
      if (empty) empty.style.display = 'block';
      return;
    }
    if (empty) empty.style.display = 'none';

    grid.innerHTML = list.map(p => {
      const ws = p.watering_schedule;
      const nextText = ws ? API.fmtRelativeId(ws.next_date) : '—';
      return `
        <div class="plant-card-wrapper">
          <div class="plant-card-actions">
            <button type="button" class="card-action-btn edit-btn" title="Ubah tanaman" onclick="openPlantModal(${p.id})">
              <i class="bi bi-pencil-fill"></i>
            </button>
            <button type="button" class="card-action-btn delete-btn" title="Hapus tanaman" onclick="openDeleteModal(${p.id})">
              <i class="bi bi-trash3-fill"></i>
            </button>
          </div>
          <a href="${API.BASE}/plant-detail.html?id=${p.id}" class="plant-card">
            <div class="plant-card-img-wrap">
              <div class="plant-card-bg-fallback"><i class="bi bi-flower2"></i></div>
              <img class="plant-card-img" src="${esc(API.resolveImg(p.image_url))}" alt="${esc(p.name)}"
                   onerror="this.src='${API.BASE}/assets/images/monstera.jpg'" />
              <span class="plant-card-category">${esc(p.category)}</span>
            </div>
            <div class="plant-card-body">
              <div class="plant-card-name">${esc(p.name)}</div>
              <div class="plant-card-meta"><i class="bi bi-geo-alt"></i> ${esc(p.location)}</div>
              <div class="plant-card-meta"><i class="bi bi-arrow-repeat"></i> Setiap ${esc(p.watering_frequency)} hari</div>
            </div>
            <div class="plant-card-footer">
              <span class="plant-card-water"><i class="bi bi-droplet-fill"></i> ${esc(nextText)}</span>
              <span class="plant-card-btn">Lihat Detail <i class="bi bi-arrow-right"></i></span>
            </div>
          </a>
        </div>`;
    }).join('');
  }

  function applyFilters() {
    const q   = (document.getElementById('search-input')?.value || '').trim().toLowerCase();
    const cat = document.getElementById('category-filter')?.value || 'all';
    const filtered = allPlants.filter(p => {
      if (cat !== 'all' && p.category !== cat) return false;
      if (q) {
        const hay = `${p.name} ${p.category} ${p.location}`.toLowerCase();
        if (!hay.includes(q)) return false;
      }
      return true;
    });
    renderPlants(filtered);
  }

  async function loadPlants() {
    try {
      const json = await API.get('/api/plants');
      allPlants = Array.isArray(json.data) ? json.data : [];
      populateCategories();
      applyFilters();
    } catch (e) {
      console.error('Gagal memuat daftar tanaman:', e);
    }
  }

  function setFreqSelect(sel, value) {
    sel.querySelectorAll('option[data-custom="1"]').forEach(o => o.remove());
    const v = String(value);
    if (v && !Array.from(sel.options).some(o => o.value === v)) {
      const opt = document.createElement('option');
      opt.value = v;
      opt.dataset.custom = '1';
      opt.textContent = `Setiap ${v} hari`;
      sel.appendChild(opt);
    }
    sel.value = v;
  }

  window.openPlantModal = function (plantId) {
    const overlay = document.getElementById('crud-modal-overlay');
    const title   = document.getElementById('modal-title');
    const form    = document.getElementById('plant-form');
    const fertSel = document.getElementById('form-fertilizing-freq');
    form.reset();

    if (plantId) {
      const p = allPlants.find(x => x.id === plantId);
      if (!p) return;
      title.textContent = 'Ubah Tanaman';
      document.getElementById('form-plant-id').value         = p.id;
      document.getElementById('form-name').value             = p.name;
      document.getElementById('form-category').value         = p.category;
      document.getElementById('form-location').value         = p.location;
      document.getElementById('form-acquired').value         = p.acquired_date || '';
      document.getElementById('form-description').value      = p.description || '';
      document.getElementById('form-watering-freq').value    = p.watering_frequency;
      setFreqSelect(fertSel, p.fertilizing_frequency);
      document.getElementById('form-fertilizer-type').value  = p.fertilizer_type || '';
      document.getElementById('form-image').value            = p.image_url || '';
    } else {
      title.textContent = 'Tambah Tanaman';
      document.getElementById('form-plant-id').value         = '';
      document.getElementById('form-watering-freq').value    = '7';
      setFreqSelect(fertSel, '30');
    }
    overlay.classList.add('active');
  };

  window.closePlantModal = function (e, force) {
    const overlay = document.getElementById('crud-modal-overlay');
    if (force || (e && e.target === overlay)) {
      overlay.classList.remove('active');
    }
  };

  window.savePlant = async function (e) {
    e.preventDefault();
    const id = document.getElementById('form-plant-id').value;
    const payload = {
      name:                  document.getElementById('form-name').value.trim(),
      category:              document.getElementById('form-category').value,
      location:              document.getElementById('form-location').value.trim(),
      acquired_date:         document.getElementById('form-acquired').value,
      description:           document.getElementById('form-description').value.trim(),
      watering_frequency:    Number(document.getElementById('form-watering-freq').value),
      fertilizing_frequency: Number(document.getElementById('form-fertilizing-freq').value),
      fertilizer_type:       document.getElementById('form-fertilizer-type').value.trim() || 'Pupuk Cair Organik',
      image_url:             document.getElementById('form-image').value.trim() || 'assets/images/monstera.jpg',
    };

    const btn = document.getElementById('btn-simpan');
    btn.disabled = true;
    try {
      if (id) {
        await API.put('/api/plants/' + id, payload);
      } else {
        await API.post('/api/plants', payload, { idempotent: true });
      }
      window.closePlantModal(null, true);
      await loadPlants();
      window.PlantCareNotif && window.PlantCareNotif.refresh();
    } catch (err) {
      alert(err.message || 'Gagal menyimpan data tanaman.');
    } finally {
      btn.disabled = false;
    }
  };

  window.openDeleteModal = function (plantId) {
    const p = allPlants.find(x => x.id === plantId);
    if (!p) return;
    deleteTargetId = plantId;
    document.getElementById('delete-modal-msg').textContent =
      `Apakah kamu yakin ingin menghapus "${p.name}"? Semua jadwal terkait juga akan dihapus.`;
    document.getElementById('delete-modal-overlay').classList.add('active');
  };

  window.closeDeleteModal = function (e, force) {
    const overlay = document.getElementById('delete-modal-overlay');
    if (force || (e && e.target === overlay)) {
      overlay.classList.remove('active');
      deleteTargetId = null;
    }
  };

  window.confirmDelete = async function () {
    if (!deleteTargetId) return;
    const btn = document.getElementById('btn-hapus-confirm');
    btn.disabled = true;
    try {
      await API.del('/api/plants/' + deleteTargetId);
      window.closeDeleteModal(null, true);
      await loadPlants();
      window.PlantCareNotif && window.PlantCareNotif.refresh();
    } catch (err) {
      alert(err.message || 'Gagal menghapus tanaman.');
    } finally {
      btn.disabled = false;
    }
  };

  document.addEventListener('DOMContentLoaded', () => {
    document.getElementById('search-input')?.addEventListener('input', applyFilters);
    document.getElementById('category-filter')?.addEventListener('change', applyFilters);
    loadPlants();
  });
})();
