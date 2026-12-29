/**
 * PlantCare – Reusable ScheduleCard Component (js/schedule-card.js)
 * Menggunakan class asli dari css/schedule.css
 */
(function () {
  'use strict';

  const API = window.PlantCareAPI;
  const esc = API.escapeHtml;

  window.ScheduleCard = {
    render(item, mode) {
      const isWater = mode === 'watering';
      const done = item.status === 'completed';
      const statusIcon = {
        'overdue':   'bi-exclamation-circle-fill',
        'due-today': 'bi-clock-fill',
        'upcoming':  'bi-calendar-event',
        'completed': 'bi-check-circle-fill',
      }[item.status] || 'bi-calendar-event';

      const dateIcon = isWater ? 'bi-droplet-fill' : 'bi-moisture';
      const dateLabel = isWater ? 'Penyiraman Berikutnya' : 'Pemupukan Berikutnya';
      const doneLabel = isWater ? 'Sudah Disiram' : 'Sudah Dipupuk';
      const actionLabel = done ? 'Batalkan Selesai' : (isWater ? 'Tandai Sudah Disiram' : 'Tandai Sudah Dipupuk');

      const fertPill = !isWater && item.fertilizer_type
        ? `<div class="sc-fert-pill"><i class="bi bi-stars"></i><span>${esc(item.fertilizer_type)}</span></div>`
        : '';

      return `
        <article class="sc-card" data-status="${esc(item.status)}" data-schedule-id="${item.id}">
          <div class="sc-card-accent"></div>

          <div class="sc-card-header">
            <a href="${API.BASE}/plant-detail.html?id=${item.plant_id}" class="sc-card-thumb-link">
              <img class="sc-card-thumb" src="${esc(API.resolveImg(item.plant_image))}" alt="${esc(item.plant_name)}"
                   onerror="this.src='${API.BASE}/assets/images/monstera.jpg'" />
            </a>
            <div class="sc-card-heading">
              <div class="sc-card-top-row">
                <a href="${API.BASE}/plant-detail.html?id=${item.plant_id}" class="sc-card-title">${esc(item.plant_name)}</a>
                <span class="badge-status ${esc(item.status)}">
                  <i class="bi ${statusIcon}"></i> ${esc(item.status_label)}
                </span>
              </div>
              <div class="sc-card-sub">
                <span><i class="bi bi-geo-alt"></i> ${esc(item.plant_location)}</span>
                <span><i class="bi bi-tag"></i> ${esc(item.plant_category)}</span>
              </div>
            </div>
          </div>

          <div class="sc-card-body">
            <div class="sc-date-highlight">
              <div class="sc-date-main">
                <div class="sc-date-icon"><i class="bi ${dateIcon}"></i></div>
                <div>
                  <div class="sc-date-label">${dateLabel}</div>
                  <div class="sc-date-value">${esc(API.fmtDateId(item.next_date))}</div>
                </div>
              </div>
              <span class="sc-date-relative">${esc(API.fmtRelativeId(item.next_date))}</span>
            </div>

            <div class="sc-meta-grid">
              <div class="sc-meta-item">
                <span class="sc-meta-label"><i class="bi bi-arrow-repeat"></i> Frekuensi</span>
                <span class="sc-meta-val">Setiap ${esc(item.frequency_days)} hari</span>
              </div>
              <div class="sc-meta-item">
                <span class="sc-meta-label"><i class="bi bi-sun"></i> Waktu Anjuran</span>
                <span class="sc-meta-val">${esc(item.time_slot || 'Pagi Hari')}</span>
              </div>
              <div class="sc-meta-item" style="grid-column: 1 / -1;">
                <span class="sc-meta-label"><i class="bi bi-clock-history"></i> Terakhir Dilakukan</span>
                <span class="sc-meta-val">${item.last_date ? esc(API.fmtDateId(item.last_date)) : 'Belum pernah'}</span>
              </div>
            </div>

            ${fertPill}
            ${item.notes ? `<p class="sc-notes">${esc(item.notes)}</p>` : ''}
          </div>

          <div class="sc-card-footer">
            <button type="button" class="sc-btn-complete ${done ? 'is-done' : ''}" data-action="toggle-complete" data-id="${item.id}" data-done="${done ? '1' : '0'}">
              <i class="bi ${done ? 'bi-arrow-counterclockwise' : 'bi-check2-circle'}"></i>
              ${done ? `${doneLabel} · Batal` : actionLabel}
            </button>
            <div class="sc-footer-icons">
              <button type="button" class="sc-icon-btn" title="Ubah jadwal" data-action="edit" data-id="${item.id}">
                <i class="bi bi-pencil"></i>
              </button>
              <a href="${API.BASE}/plant-detail.html?id=${item.plant_id}" class="sc-icon-btn" title="Lihat detail tanaman">
                <i class="bi bi-box-arrow-up-right"></i>
              </a>
            </div>
          </div>
        </article>`;
    },
  };
})();
