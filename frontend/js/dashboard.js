/**
 * PlantCare – Dashboard JS (js/dashboard.js)
 */
(function () {
  'use strict';

  const API = window.PlantCareAPI;
  const esc = API.escapeHtml;

  function setGreeting() {
    const el   = document.getElementById('welcome-heading');
    const user = API.getUser();
    if (!el) return;
    const h = new Date().getHours();
    const greet = h < 11 ? 'Selamat pagi' : h < 15 ? 'Selamat siang' : h < 18 ? 'Selamat sore' : 'Selamat malam';
    const name  = (user && user.username) ? user.username : 'Plant Lover';
    el.textContent = `${greet}, ${name}! 🌿`;
  }

  function renderStats(stats) {
    document.getElementById('stat-total').textContent       = stats.total_plants ?? 0;
    document.getElementById('stat-watering').textContent    = stats.need_watering ?? 0;
    document.getElementById('stat-fertilizing').textContent = stats.need_fertilizing ?? 0;
    document.getElementById('stat-completed').textContent   = stats.completed_today ?? 0;

    const twp = document.getElementById('welcome-total-plants');
    const wnw = document.getElementById('welcome-need-water');
    if (twp) twp.textContent = `${stats.total_plants ?? 0} tanaman`;
    if (wnw) wnw.textContent = `${stats.need_watering ?? 0} perlu disiram`;
  }

  function renderTodaySchedule(tasks) {
    const el = document.getElementById('today-schedule-list');
    if (!el) return;
    if (!tasks.length) {
      el.innerHTML = `<div class="empty-state" style="padding:28px 16px"><p>Tidak ada jadwal yang perlu dirawat hari ini 🎉</p></div>`;
      return;
    }
    el.innerHTML = tasks.map(t => {
      const isWater = t.mode === 'watering';
      const stCls = t.status === 'overdue' ? 'overdue' : 'due-today';
      const stIcon = t.status === 'overdue' ? 'bi-exclamation-circle' : 'bi-clock';
      return `
        <a href="${API.BASE}/${isWater ? 'watering' : 'fertilizing'}.html" class="schedule-item">
          <img class="schedule-plant-img" src="${esc(API.resolveImg(t.plant_image))}" alt="${esc(t.plant_name)}"
               onerror="this.src='${API.BASE}/assets/images/monstera.jpg'" />
          <div class="schedule-info">
            <div class="schedule-plant-name">${esc(t.plant_name)}</div>
            <div class="schedule-care-type">
              <i class="bi ${isWater ? 'bi-droplet-fill' : 'bi-moisture'}"></i>
              ${isWater ? 'Penyiraman' : 'Pemupukan'}
            </div>
          </div>
          <div class="schedule-time">${esc(t.time_slot || 'Pagi Hari')}</div>
          <span class="badge-status ${stCls}"><i class="bi ${stIcon}"></i> ${esc(t.status_label)}</span>
        </a>`;
    }).join('');
  }

  function renderUpcoming(tasks) {
    const el = document.getElementById('upcoming-list');
    if (!el) return;
    if (!tasks.length) {
      el.innerHTML = `<div class="empty-state" style="padding:28px 16px"><p>Belum ada aktivitas mendatang.</p></div>`;
      return;
    }
    el.innerHTML = tasks.map(t => {
      const isWater = t.mode === 'watering';
      return `
        <div class="upcoming-item">
          <div class="upcoming-dot ${isWater ? 'watering' : 'fertilizing'}"></div>
          <div class="upcoming-info">
            <div class="upcoming-plant">${esc(t.plant_name)}</div>
            <div class="upcoming-care">${isWater ? 'Penyiraman' : 'Pemupukan'}</div>
          </div>
          <div class="upcoming-date">${esc(API.fmtRelativeId(t.next_date))}</div>
        </div>`;
    }).join('');
  }

  function renderPlantsOverview(plants) {
    const grid = document.getElementById('plants-overview-grid');
    if (!grid) return;
    if (!plants.length) {
      grid.innerHTML = `<div class="empty-state"><p>Belum ada tanaman. Yuk tambah tanaman pertamamu!</p></div>`;
      return;
    }
    grid.innerHTML = plants.map(p => {
      const ws = p.watering_schedule;
      const nextText = ws ? API.fmtRelativeId(ws.next_date) : '—';
      return `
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
        </a>`;
    }).join('');
  }

  async function loadDashboard() {
    setGreeting();
    try {
      const json = await API.get('/api/dashboard/summary');
      const d = json.data || {};
      renderStats(d.stats || {});
      renderTodaySchedule(d.today_tasks || []);
      renderUpcoming(d.upcoming_tasks || []);
      renderPlantsOverview(d.plants || []);
    } catch (e) {
      console.error('Gagal memuat dasbor:', e);
    }
  }

  document.addEventListener('DOMContentLoaded', loadDashboard);
})();
