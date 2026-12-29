/**
 * PlantCare – Shared Shell JS (js/main.js)
 * Auth guard (Bearer token), sidebar toggle, topbar date,
 * sidebar-only Logout, dan lonceng notifikasi otomatis dari Worker Service.
 */
(function () {
  'use strict';

  const API = window.PlantCareAPI;
  const esc = API.escapeHtml;

  function setTopbarDate() {
    const el = document.getElementById('topbar-date');
    if (!el) return;
    el.textContent = new Date().toLocaleDateString('id-ID', {
      weekday: 'long', year: 'numeric', month: 'long', day: 'numeric'
    });
  }

  function initSidebar() {
    const sidebar   = document.getElementById('sidebar');
    const overlay   = document.getElementById('sidebar-overlay');
    const hamburger = document.getElementById('hamburger-btn');
    if (!sidebar) return;

    const open  = () => { sidebar.classList.add('open'); overlay && overlay.classList.add('open'); };
    const close = () => { sidebar.classList.remove('open'); overlay && overlay.classList.remove('open'); };

    hamburger && hamburger.addEventListener('click', () => sidebar.classList.contains('open') ? close() : open());
    overlay && overlay.addEventListener('click', close);
    sidebar.querySelectorAll('.nav-item').forEach(item => {
      item.addEventListener('click', () => { if (window.innerWidth <= 768) close(); });
    });
    window.addEventListener('resize', () => { if (window.innerWidth > 768) close(); });
  }

  function initUserAndLogout(user) {
    const nameEl = document.getElementById('sidebar-user-name');
    const roleEl = document.getElementById('sidebar-user-role');
    const topEl  = document.getElementById('topbar-user-name');
    if (user) {
      if (nameEl) nameEl.textContent = user.username || 'Plant Lover';
      if (topEl) topEl.textContent = user.username || 'Plant Lover';
      if (roleEl) roleEl.textContent = user.role === 'admin' ? 'Administrator' : 'Pecinta Tanaman';
    }

    const logoutBtn = document.getElementById('btn-logout-sidebar');
    if (logoutBtn) {
      logoutBtn.addEventListener('click', async () => {
        logoutBtn.disabled = true;
        try {
          await API.post('/api/auth/logout', {}, { skipAuthRedirect: true });
        } catch (e) {}
        API.clearSession();
        window.location.replace(API.BASE + '/login.html?logout=1');
      });
    }
  }

  function initNotifications() {
    const topbarRight = document.querySelector('.topbar-right');
    if (!topbarRight || document.getElementById('notif-wrap')) return;

    const wrap = document.createElement('div');
    wrap.id = 'notif-wrap';
    wrap.className = 'notif-wrap';
    wrap.innerHTML = `
      <button type="button" class="notif-bell-btn" id="notif-bell-btn" aria-label="Notifikasi perawatan" title="Notifikasi perawatan">
        <i class="bi bi-bell-fill"></i>
        <span class="notif-badge" id="notif-badge">0</span>
      </button>
      <div class="notif-panel" id="notif-panel" role="dialog" aria-label="Daftar notifikasi">
        <div class="notif-panel-header">
          <div class="notif-panel-title">
            <i class="bi bi-bell-fill" style="color:var(--primary-green)"></i>
            Notifikasi Perawatan
          </div>
          <button type="button" class="notif-read-all-btn" id="notif-read-all-btn">Tandai semua dibaca</button>
        </div>
        <div class="notif-browser-bar" id="notif-browser-bar" style="display:none;">
          <span id="notif-browser-label">Pop-up browser</span>
          <button type="button" class="notif-browser-btn" id="notif-browser-btn">Aktifkan</button>
        </div>
        <div class="notif-list" id="notif-list">
          <div class="notif-empty">Memuat notifikasi…</div>
        </div>
        <div class="notif-panel-footer">
          <a href="${API.BASE}/watering.html"><i class="bi bi-droplet-fill"></i> Jadwal Siram</a>
          <a href="${API.BASE}/fertilizing.html"><i class="bi bi-moisture"></i> Jadwal Pupuk</a>
        </div>
      </div>
    `;

    const topbarUser = topbarRight.querySelector('.topbar-user');
    if (topbarUser) topbarRight.insertBefore(wrap, topbarUser);
    else topbarRight.appendChild(wrap);

    const bellBtn      = document.getElementById('notif-bell-btn');
    const badgeEl      = document.getElementById('notif-badge');
    const panelEl      = document.getElementById('notif-panel');
    const listEl       = document.getElementById('notif-list');
    const readAllBtn   = document.getElementById('notif-read-all-btn');
    const browserBar   = document.getElementById('notif-browser-bar');
    const browserLabel = document.getElementById('notif-browser-label');
    const browserBtn   = document.getElementById('notif-browser-btn');

    let pref = { enable_in_app: true, enable_browser: false };

    function updateBrowserBar() {
      if (!('Notification' in window) || !browserBar) return;
      browserBar.style.display = 'flex';
      if (Notification.permission === 'denied') {
        browserLabel.textContent = 'Izin notifikasi diblokir browser';
        browserBtn.textContent = 'Diblokir';
        browserBtn.disabled = true;
      } else if (pref.enable_browser && Notification.permission === 'granted') {
        browserLabel.textContent = 'Pop-up browser aktif';
        browserBtn.textContent = 'Nonaktifkan';
        browserBtn.classList.add('enabled');
        browserBtn.disabled = false;
      } else {
        browserLabel.textContent = 'Tampilkan pop-up di browser';
        browserBtn.textContent = 'Aktifkan';
        browserBtn.classList.remove('enabled');
        browserBtn.disabled = false;
      }
    }

    function triggerLabel(type) {
      if (type === 'overdue') return { cls: 'overdue', icon: 'bi-exclamation-circle-fill', text: 'Terlambat' };
      if (type === 'due-today') return { cls: 'due-today', icon: 'bi-clock-fill', text: 'Jatuh Hari Ini' };
      if (type === 'care-failed') return { cls: 'care-failed', icon: 'bi-x-circle-fill', text: 'Rollback' };
      return { cls: 'care-confirmed', icon: 'bi-check-circle-fill', text: 'Terkonfirmasi' };
    }

    /** Pop-up browser untuk notifikasi belum dibaca yang belum pernah ditampilkan di perangkat ini. */
    function showBrowserPopups(items) {
      if (!('Notification' in window) || !pref.enable_browser || Notification.permission !== 'granted') return;
      const user = API.getUser();
      const key = 'plantcare_last_popup_' + (user ? user.id : '');
      let last = 0;
      try { last = Number(localStorage.getItem(key)) || 0; } catch (e) {}
      const fresh = items.filter(n => !n.is_read && n.id > last);
      if (!fresh.length) return;
      try { localStorage.setItem(key, String(Math.max(...fresh.map(n => n.id)))); } catch (e) {}
      try {
        fresh.slice(0, 3).forEach(n => new Notification(n.title, { body: n.message, tag: 'plantcare-' + n.id }));
      } catch (e) {} // Chrome Android tidak mengizinkan new Notification() dari halaman
    }

    async function loadNotifications() {
      try {
        const res = await API.get('/api/notifications');
        const items = Array.isArray(res.data) ? res.data : [];
        const unread = Number(res.unread_count || 0);

        badgeEl.textContent = unread > 99 ? '99+' : String(unread);
        badgeEl.classList.toggle('show', unread > 0);
        readAllBtn.style.visibility = unread > 0 ? 'visible' : 'hidden';
        showBrowserPopups(items);

        if (!items.length) {
          listEl.innerHTML = `
            <div class="notif-empty">
              <i class="bi bi-check-circle-fill"></i>
              <strong>Semua perawatan beres!</strong><br>
              Belum ada pengingat atau notifikasi baru.
            </div>`;
          return;
        }

        listEl.innerHTML = items.map(item => {
          const tg = triggerLabel(item.trigger_type);
          const href = item.plant_id ? (API.BASE + '/plant-detail.html?id=' + item.plant_id) : (API.BASE + '/watering.html');
          return `
            <a href="${href}" class="notif-item ${item.is_read ? '' : 'unread'}" data-notif-id="${item.id}">
              <div class="notif-body">
                <div class="notif-title-row">
                  <span class="notif-item-title">${esc(item.title)}</span>
                  ${item.is_read ? '' : '<span class="notif-dot" title="Belum dibaca"></span>'}
                </div>
                <div class="notif-item-msg">${esc(item.message)}</div>
                <div class="notif-meta">
                  <span class="notif-tag ${tg.cls}"><i class="bi ${tg.icon}"></i> ${tg.text}</span>
                </div>
              </div>
            </a>`;
        }).join('');
      } catch (e) {
        listEl.innerHTML = `<div class="notif-empty">Tidak dapat memuat notifikasi saat ini.</div>`;
      }
    }

    async function loadPreferences() {
      try {
        const res = await API.get('/api/notifications/preferences');
        if (res.data) pref = res.data;
      } catch (e) {}
      updateBrowserBar();
    }

    bellBtn.addEventListener('click', e => {
      e.stopPropagation();
      const willOpen = !panelEl.classList.contains('open');
      panelEl.classList.toggle('open', willOpen);
      bellBtn.classList.toggle('active', willOpen);
      if (willOpen) loadNotifications();
    });

    panelEl.addEventListener('click', async e => {
      const itemEl = e.target.closest('.notif-item');
      if (itemEl && itemEl.dataset.notifId) {
        try { await API.patch('/api/notifications/' + itemEl.dataset.notifId + '/read', {}); } catch (err) {}
      }
    });

    readAllBtn.addEventListener('click', async e => {
      e.stopPropagation();
      try {
        await API.post('/api/notifications/read-all', {});
        await loadNotifications();
      } catch (err) {}
    });

    browserBtn.addEventListener('click', async e => {
      e.stopPropagation();
      if (!('Notification' in window)) return;
      if (pref.enable_browser) {
        pref.enable_browser = false;
      } else {
        const perm = Notification.permission === 'granted'
          ? 'granted'
          : await Notification.requestPermission();
        pref.enable_browser = (perm === 'granted');
      }
      try { await API.put('/api/notifications/preferences', pref); } catch (err) {}
      updateBrowserBar();
    });

    document.addEventListener('click', e => {
      if (!wrap.contains(e.target)) {
        panelEl.classList.remove('open');
        bellBtn.classList.remove('active');
      }
    });
    document.addEventListener('keydown', e => {
      if (e.key === 'Escape') {
        panelEl.classList.remove('open');
        bellBtn.classList.remove('active');
      }
    });

    window.PlantCareNotif = { refresh: loadNotifications };
    loadPreferences().then(loadNotifications);
    setInterval(loadNotifications, 30000);
  }

  document.addEventListener('DOMContentLoaded', () => {
    const token = API.getToken();
    const user  = API.getUser();
    if (!token || !user) {
      window.location.replace(API.BASE + '/login.html');
      return;
    }

    setTopbarDate();
    initSidebar();
    initUserAndLogout(user);
    initNotifications();
  });
})();
