/**
 * PlantCare Distributed API Client (js/api.js)
 * Mengarahkan seluruh permintaan ke Gateway (:8080/api/*)
 * dengan header Authorization, X-Correlation-ID, Idempotency-Key,
 * dan memperbarui badge X-Served-By di topbar.
 */
(function () {
  'use strict';

  const BASE = (window.PLANTCARE_BASE_URL || '').replace(/\/+$/, '');

  function uuid() {
    if (window.crypto && typeof window.crypto.randomUUID === 'function') {
      return window.crypto.randomUUID();
    }
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
      const r = (Math.random() * 16) | 0;
      const v = c === 'x' ? r : (r & 0x3) | 0x8;
      return v.toString(16);
    });
  }

  function escapeHtml(value) {
    return String(value == null ? '' : value)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function getToken() {
    try { return localStorage.getItem('plantcare_token') || ''; } catch (e) { return ''; }
  }

  function getUser() {
    try {
      const raw = localStorage.getItem('plantcare_user');
      return raw ? JSON.parse(raw) : null;
    } catch (e) {
      return null;
    }
  }

  function clearSession() {
    try {
      localStorage.removeItem('plantcare_token');
      localStorage.removeItem('plantcare_user');
    } catch (e) {}
  }

  function updateNodeBadge(nodeName) {
    if (!nodeName) return;
    const el = document.getElementById('served-by-text');
    if (el) el.textContent = nodeName;
  }

  /**
   * Mengulang sekali bila jaringan putus atau node mati. Hanya untuk permintaan yang aman diulang:
   * GET, atau yang membawa Idempotency-Key (kuncinya tetap sama, jadi server tidak memproses dua kali).
   */
  async function fetchWithRetry(url, opts, repeatable) {
    try {
      const res = await fetch(url, opts);
      if (!repeatable || ![502, 503, 504].includes(res.status)) return res;
    } catch (e) {
      if (!repeatable) throw e;
    }
    await new Promise(resolve => setTimeout(resolve, 1000));
    return fetch(url, opts);
  }

  async function request(method, path, body, options) {
    options = options || {};
    const token = getToken();
    const headers = {
      'Accept': 'application/json',
      'X-Correlation-ID': options.correlationId || uuid(),
    };

    if (token) {
      headers['Authorization'] = 'Bearer ' + token;
    }
    if (body !== undefined && body !== null) {
      headers['Content-Type'] = 'application/json';
    }
    if (options.idempotent || (method === 'POST' && (path.startsWith('/api/plants') || path.includes('/complete')))) {
      headers['Idempotency-Key'] = options.idempotencyKey || uuid();
    }

    const fetchOpts = { method, headers };
    if (body !== undefined && body !== null) {
      fetchOpts.body = JSON.stringify(body);
    }

    // Tandai-dibaca dikirim tepat sebelum pindah halaman; keepalive mencegahnya dibatalkan browser.
    if (method === 'PATCH') fetchOpts.keepalive = true;

    const res = await fetchWithRetry(BASE + path, fetchOpts, method === 'GET' || 'Idempotency-Key' in headers);
    const servedBy = res.headers.get('X-Served-By');
    if (servedBy && servedBy.startsWith('node-')) {
      updateNodeBadge(servedBy);
    } else if (servedBy && document.getElementById('served-by-text') && document.getElementById('served-by-text').textContent === 'gateway') {
      updateNodeBadge(servedBy);
    }

    let json = {};
    try {
      json = await res.json();
    } catch (e) {
      json = { success: false, message: 'Respons server bukan JSON yang valid.' };
    }

    if (res.status === 401 && !options.skipAuthRedirect) {
      clearSession();
      window.location.replace(BASE + '/login.html');
      throw new Error(json.message || 'Sesi berakhir. Silakan login kembali.');
    }

    if (!res.ok) {
      const msg = json.message || (json.messages && (json.messages.error || Object.values(json.messages)[0])) || ('Permintaan gagal (' + res.status + ')');
      const err = new Error(msg);
      err.status = res.status;
      err.payload = json;
      throw err;
    }

    json._meta = {
      servedBy: servedBy || '',
      correlationId: res.headers.get('X-Correlation-ID') || '',
      replayed: res.headers.get('X-Idempotent-Replayed') === 'true',
    };
    return json;
  }

  function resolveImg(src) {
    if (!src) return BASE + '/assets/images/monstera.jpg';
    if (/^https?:\/\//i.test(src)) return src;
    return BASE + '/' + String(src).replace(/^\/+/, '');
  }

  function fmtDateId(isoStr) {
    if (!isoStr) return '—';
    const p = String(isoStr).split('-').map(Number);
    if (p.length !== 3 || p.some(isNaN)) return isoStr;
    const d = new Date(p[0], p[1] - 1, p[2]);
    return d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
  }

  function fmtRelativeId(isoStr) {
    if (!isoStr) return '—';
    const p = String(isoStr).split('-').map(Number);
    if (p.length !== 3 || p.some(isNaN)) return isoStr;
    const target = new Date(p[0], p[1] - 1, p[2]);
    const now = new Date();
    const today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
    const diff = Math.round((target - today) / 86400000);
    if (diff === 0) return 'Hari Ini';
    if (diff === 1) return 'Besok';
    if (diff < 0) return Math.abs(diff) + ' hari terlambat';
    return target.toLocaleDateString('id-ID', { day: 'numeric', month: 'short' });
  }

  window.PlantCareAPI = {
    BASE,
    uuid,
    escapeHtml,
    getToken,
    getUser,
    clearSession,
    resolveImg,
    fmtDateId,
    fmtRelativeId,
    get: (path, opts) => request('GET', path, undefined, opts),
    post: (path, body, opts) => request('POST', path, body, opts),
    put: (path, body, opts) => request('PUT', path, body, opts),
    patch: (path, body, opts) => request('PATCH', path, body, opts),
    del: (path, opts) => request('DELETE', path, undefined, opts),
  };
})();
