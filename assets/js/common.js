/* E-Moriawase — shared helpers: fetch, polling + live indicator, banner, toast, sounds */
(function () {
  'use strict';

  const base = document.body.dataset.base || '';

  /** HTML-escape for template strings */
  function esc(v) {
    return String(v == null ? '' : v).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  }

  class ApiError extends Error {
    constructor(message, status) { super(message); this.status = status; }
  }

  /**
   * Calls an API endpoint. Resolves with the full JSON ({ok, data, message}); rejects with ApiError.
   * api('list.php', { query: {view: 'scan'} })
   * api('request_create.php', { data: {station, barcode} })   // POST
   * api('bom.php', { query, headers: {'X-Admin-Pin': pin} })   // extra request headers
   */
  async function api(endpoint, opts = {}) {
    const url = new URL(base + '/api/' + endpoint, location.origin);
    Object.entries(opts.query || {}).forEach(([k, v]) => { if (v != null && v !== '') url.searchParams.set(k, v); });

    const init = { headers: Object.assign({ Accept: 'application/json' }, opts.headers), cache: 'no-store' };
    if (opts.data) {
      init.method = 'POST';
      init.headers['Content-Type'] = 'application/json';
      init.body = JSON.stringify(Object.assign({ operator: App.operator }, opts.data));
    }

    // Don't let a hung request freeze polling forever
    const ctrl = new AbortController();
    const to = setTimeout(() => ctrl.abort(), opts.timeout || 15000);
    init.signal = ctrl.signal;

    let res;
    try {
      res = await fetch(url, init);
    } catch (e) {
      throw new ApiError('No connection to server. Check the network and try again.', 0);
    } finally {
      clearTimeout(to);
    }
    syncClock(res);
    checkVersion(res);
    let json = null;
    try { json = await res.json(); } catch (e) { /* non-JSON response */ }
    if (!res.ok || !json || !json.ok) {
      throw new ApiError((json && json.message) || ('Server error (' + res.status + ').'), res.status);
    }
    return json;
  }

  // ---------- auto-reload after an update ----------
  // Tablets stay open all day. When the server's code version changes, reload the page so the new
  // screen code is used — but never while someone is typing a barcode or an action is in progress.
  const pageVersion = document.body.dataset.appVersion || '';
  let updatePending = false;
  function checkVersion(res) {
    const v = res.headers.get('X-App-Version');
    if (v && pageVersion && v !== pageVersion) updatePending = true;
  }
  function reloadIfUpdated() {
    if (!updatePending) return;
    const typing = [...document.querySelectorAll('input[type=text], input[type=search]')].some((i) => i.value.trim() !== '');
    const busyNow = document.querySelector('.is-busy');
    if (!typing && !busyNow) location.reload();
  }
  setInterval(reloadIfUpdated, 2000);

  // ---------- live indicator + server clock (header) ----------
  // The clock shows the SERVER's date/time (factory time zone) as HH:MM — checked every second so the
  // minute flips exactly on time,
  // so a tablet with a wrong clock or time zone still shows the right time.
  const DAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
  const MON = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  const tzMin = Number(document.body.dataset.serverOffset || 420);        // server UTC offset, minutes
  let skew = Number(document.body.dataset.serverMs || Date.now()) - Date.now(); // server − device, ms

  /** Re-sync with the server's HTTP Date header (1 s resolution) — only when drift is clearly > 1 s. */
  function syncClock(res) {
    const d = Date.parse(res.headers.get('Date') || '');
    if (!isNaN(d) && Math.abs(d + 500 - (Date.now() + skew)) > 1500) skew = d + 500 - Date.now();
  }

  const pad = (n) => (n < 10 ? '0' : '') + n;
  function serverNow() {
    // Shift to the server's zone, then read the UTC fields
    return new Date(Date.now() + skew + tzMin * 60000);
  }

  const live = {
    el: document.getElementById('live'),
    status: document.querySelector('#live .live-status'),
    clock: document.getElementById('live-clock'),
    set(ok, text) {
      if (!this.el) return;
      this.el.classList.toggle('is-offline', !ok);
      if (this.status.textContent !== text) this.status.textContent = text;
    },
    tick() {
      if (!this.clock) return;
      const d = serverNow();
      this.clock.textContent =
        DAYS[d.getUTCDay()] + ', ' + pad(d.getUTCDate()) + '-' + MON[d.getUTCMonth()] + '-' + d.getUTCFullYear() +
        ' · ' + pad(d.getUTCHours()) + ':' + pad(d.getUTCMinutes());
    },
  };
  // Tick exactly on each second boundary
  (function loop() {
    live.tick();
    const ms = 1000 - ((Date.now() + skew) % 1000);
    setTimeout(loop, ms + 5);
  })();

  /**
   * Keeps a screen up to date with ~1 s delay:
   *  - every CHECK_MS it asks api/changes.php for a tiny change token (newest log id + date);
   *  - only when the token changes does it run fn (the screen's full list load);
   *  - fn also runs at start, when the tab becomes visible, on refresh(), and at least every FULL_MS as a safety net.
   * Never overlapping, paused while the tab is hidden. Errors switch the header to "Offline — retrying" and show
   * one toast (not one per check). Returns { refresh() } to force an immediate load (e.g. right after an action).
   */
  const CHECK_MS = 1000;
  const FULL_MS = 30000;
  function poll(fn) {
    let timer = null;
    let token = null;          // last change token seen
    let lastFull = 0;          // when fn last ran
    let running = null;
    let again = false;
    let lastError = '';

    function online() {
      live.set(true, 'Live');
      if (lastError) toastOk('Connection restored.');
      lastError = '';
    }
    function offline(e) {
      console.warn('[poll]', e);
      live.set(false, 'Offline — retrying');
      if (e.message !== lastError) toast(e.message);
      lastError = e.message;
    }

    // Full load, never two at once; a refresh during a load runs once more afterwards with fresh data
    async function load() {
      if (running) { again = true; return running; }
      running = (async () => {
        do {
          again = false;
          try { lastFull = Date.now(); await fn(); online(); } catch (e) { offline(e); }
        } while (again);
      })();
      await running;
      running = null;
    }

    async function check() {
      clearTimeout(timer);
      try {
        const res = await api('changes.php', { timeout: 5000 });
        const changed = token !== null && res.data.token !== token;
        const first = token === null;
        token = res.data.token;           // remember before loading: the load then returns data at least this new
        if (first || changed || Date.now() - lastFull >= FULL_MS) await load();
        else online();
      } catch (e) {
        offline(e);
      }
      if (!document.hidden) timer = setTimeout(check, CHECK_MS);
    }

    document.addEventListener('visibilitychange', () => { if (!document.hidden) { load(); check(); } });
    window.addEventListener('online', () => check());
    check();
    return { refresh: load };
  }

  /** Success banner (white, green dot) in #flash. Auto-hides after `ms`. */
  let flashTimer = null;
  function flash(message, ms = 6000) {
    const slot = document.getElementById('flash');
    if (!slot) return;
    clearTimeout(flashTimer);
    slot.innerHTML = message ? '<div class="banner" role="status"><span class="dot"></span><span>' + esc(message) + '</span></div>' : '';
    if (message && ms) flashTimer = setTimeout(() => { slot.innerHTML = ''; }, ms);
  }

  /** Toast, bottom right (background errors such as polling). */
  function toast(message, ms = 5000, kind = 'error') {
    let stack = document.querySelector('.toast-stack');
    if (!stack) {
      stack = document.createElement('div');
      stack.className = 'toast-stack';
      stack.setAttribute('aria-live', 'assertive');
      document.body.appendChild(stack);
    }
    const el = document.createElement('div');
    el.className = 'toast' + (kind === 'ok' ? ' toast-ok' : '');
    el.textContent = message;
    stack.appendChild(el);
    setTimeout(() => el.remove(), ms);
  }
  const toastOk = (m) => toast(m, 3000, 'ok');

  /**
   * Big green "Successful" popup in the middle of the screen that slowly fades out.
   * Doesn't block input (pointer-events: none), so the next scan can follow straight away.
   */
  let popTimer = null;
  function successPop(title, detail, ms = 1800) {
    let el = document.getElementById('success-pop');
    if (!el) {
      el = document.createElement('div');
      el.id = 'success-pop';
      el.className = 'success-pop';
      el.setAttribute('role', 'status');
      el.setAttribute('aria-live', 'assertive');
      document.body.appendChild(el);
    }
    el.innerHTML =
      '<svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><path d="M7.5 12.5l3 3 6-6.5"></path></svg>' +
      '<strong>' + esc(title) + '</strong>' + (detail ? '<span>' + esc(detail) + '</span>' : '');
    // restart the animation for back-to-back scans
    el.classList.remove('show', 'fade');
    void el.offsetWidth;
    el.classList.add('show');
    clearTimeout(popTimer);
    popTimer = setTimeout(() => el.classList.add('fade'), ms);
  }

  /** Disables a button while the promise runs. */
  async function busy(btn, promise) {
    btn.classList.add('is-busy');
    try { return await promise; } finally { btn.classList.remove('is-busy'); }
  }

  /** Small inline SVG icon set (stroke icons, 24×24, currentColor). icon('truck', 22) */
  const ICONS = {
    clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    truck: '<path d="M2 7h12v9H2z"/><path d="M14 10h4l3 3v3h-7z"/><circle cx="6" cy="17.5" r="1.8"/><circle cx="17" cy="17.5" r="1.8"/>',
    check: '<circle cx="12" cy="12" r="9"/><path d="M8 12.5l2.8 2.8L16 10"/>',
    box: '<path d="M21 8l-9-5-9 5 9 5 9-5z"/><path d="M3 8v8l9 5 9-5V8"/><path d="M12 13v8"/>',
    tool: '<path d="M14.7 6.3a4 4 0 0 0-5.4 5.4L3.6 17.4a1.4 1.4 0 0 0 0 2l1 1a1.4 1.4 0 0 0 2 0l5.7-5.7a4 4 0 0 0 5.4-5.4l-2.5 2.5-2.4-.6-.6-2.4z"/>',
    clipboard: '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V3h6v1"/><path d="M9 10h6M9 14h6M9 18h3"/>',
    send: '<path d="M21 3L10 14"/><path d="M21 3l-7 18-4-8-8-4z"/>',
    list: '<path d="M8 6h13M8 12h13M8 18h13"/><circle cx="4" cy="6" r="1"/><circle cx="4" cy="12" r="1"/><circle cx="4" cy="18" r="1"/>',
    x: '<circle cx="12" cy="12" r="9"/><path d="M9 9l6 6M15 9l-6 6"/>',
    lock: '<rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
  };
  function icon(name, size = 20) {
    return '<svg width="' + size + '" height="' + size + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" ' +
      'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (ICONS[name] || '') + '</svg>';
  }
  const tileIcon = (t) => (t.icon ? '<span class="tile-icon tone-' + t.tone + '">' + icon(t.icon, 22) + '</span>' : '');

  /**
   * Summary tiles: tiles(el, [{label, value, tone, icon}]) — tone = warn|info|ok|idle|error
   */
  function tiles(el, items) {
    el.innerHTML = items.map((t) =>
      '<div class="tile">' + tileIcon(t) + '<span class="tile-label">' + esc(t.label) + '</span>' +
      '<span class="tile-value">' + esc(t.value) + '</span></div>'
    ).join('');
  }

  /**
   * Summary tiles that are also tabs: tabTiles(el, [{key, label, tone}], {store: 'py.tab', initial: 'waiting', onChange})
   * Builds the buttons once; call .counts({key: n}) on every poll. The chosen tab is remembered per device.
   */
  function tabTiles(el, items, opts) {
    const keys = items.map((t) => t.key);
    let active = keys.includes(store.get(opts.store)) ? store.get(opts.store) : opts.initial;
    el.classList.add('tile-tabs');
    el.setAttribute('role', 'tablist');
    el.innerHTML = items.map((t) =>
      '<button type="button" class="tile" role="tab" data-tab="' + t.key + '">' +
        tileIcon(t) + '<span class="tile-label">' + esc(t.label) + '</span>' +
        '<span class="tile-value" data-count="' + t.key + '">0</span>' +
        '<span class="tile-sub" data-sub="' + t.key + '"></span>' +
      '</button>'
    ).join('');
    const mark = () => el.querySelectorAll('[data-tab]').forEach((b) => b.setAttribute('aria-selected', String(b.dataset.tab === active)));
    function select(key) {
      if (!keys.includes(key) || key === active) return false;
      active = key;
      store.set(opts.store, active);
      mark();
      opts.onChange(active);
      return true;
    }
    el.addEventListener('click', (e) => {
      const b = e.target.closest('[data-tab]');
      if (b) select(b.dataset.tab);
    });
    mark();
    return {
      get active() { return active; },
      /** Switch tab from code (e.g. jump to "In progress" when new work arrives). Returns true if it changed. */
      set: select,
      counts(c) { Object.entries(c).forEach(([k, v]) => { const n = el.querySelector('[data-count="' + k + '"]'); if (n) n.textContent = v; }); },
      /** Small line under a tile's number, e.g. "2 to prepare · 1 to receive" ('' hides it) */
      sub(key, text) { const n = el.querySelector('[data-sub="' + key + '"]'); if (n) n.textContent = text; },
    };
  }

  /** Newest first by a full "Y-m-d H:i:s" field (ties: higher id first). */
  const newestBy = (field) => (a, b) => (b[field] || '').localeCompare(a[field] || '') || b.id - a.id;

  /** Request time "08:12", or "28-Oct 08:12" when it's from an earlier day (left over from a previous shift). */
  const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  function when(dateTime, today) {
    if (!dateTime) return '';
    const d = dateTime.slice(0, 10);
    const hm = dateTime.slice(11, 16);
    if (!today || d === today) return hm;
    return d.slice(8, 10) + '-' + MONTHS[+d.slice(5, 7) - 1] + ' ' + hm;
  }

  /**
   * Row action guard: while an action for `id` is in flight, re-renders (polling) keep its button disabled
   * and a double tap does nothing.
   */
  const inFlight = new Set();
  async function act(id, fn) {
    if (inFlight.has(id)) return;
    inFlight.add(id);
    try { return await fn(); } finally { inFlight.delete(id); }
  }
  const isBusy = (id) => inFlight.has(id);

  /** Per-device setting in localStorage (safe if storage is blocked). */
  const store = {
    get(k, d) { try { const v = localStorage.getItem('emw.' + k); return v == null ? d : v; } catch (e) { return d; } },
    set(k, v) { try { localStorage.setItem('emw.' + k, v); } catch (e) { /* ignore */ } },
  };

  /**
   * Short feedback sound for scans: beep('ok') = one high beep, beep('error') = two low beeps.
   * Lets the operator hear the result without looking at the screen. Off with ?sound=0 (remembered).
   */
  const qsSound = new URLSearchParams(location.search).get('sound');
  if (qsSound === '0' || qsSound === '1') store.set('sound', qsSound);
  let audio = null;
  function beep(kind) {
    if (store.get('sound', '1') === '0') return;
    try {
      audio = audio || new (window.AudioContext || window.webkitAudioContext)();
      if (audio.state === 'suspended') audio.resume();
      const tones = {
        ok: [[1320, 0, 0.12]],
        error: [[220, 0, 0.14], [220, 0.2, 0.14]],
        new: [[880, 0, 0.1], [1320, 0.14, 0.14]],    // new work arrived (Picking Yard / Moriawase)
      }[kind] || [];
      tones.forEach(([freq, at, dur]) => {
        const o = audio.createOscillator();
        const g = audio.createGain();
        const t = audio.currentTime + at;
        o.type = kind === 'error' ? 'square' : 'sine';
        o.frequency.value = freq;
        g.gain.setValueAtTime(0.0001, t);
        g.gain.exponentialRampToValueAtTime(0.25, t + 0.01);
        g.gain.exponentialRampToValueAtTime(0.0001, t + dur);
        o.connect(g).connect(audio.destination);
        o.start(t);
        o.stop(t + dur + 0.02);
      });
    } catch (e) { /* no audio on this device */ }
  }

  // Browsers only allow sound after the first touch/click/key on the page: unlock audio then.
  function unlockAudio() {
    try {
      audio = audio || new (window.AudioContext || window.webkitAudioContext)();
      if (audio.state === 'suspended') audio.resume();
    } catch (e) { /* ignore */ }
  }
  ['pointerdown', 'keydown'].forEach((ev) => document.addEventListener(ev, unlockAudio, { once: true, capture: true }));

  /**
   * Chimes when ids appear that weren't in the previous poll (not on the first load).
   * const watch = newWork(); ... watch(rows.filter(actionable).map(r => r.id));
   */
  function newWork() {
    let known = null;
    // Returns true when new work appeared since the last poll (screens use it to jump to the action tab)
    return (ids) => {
      const fresh = !!known && ids.some((id) => !known.has(id));
      if (fresh) beep('new');
      known = new Set(ids);
      return fresh;
    };
  }

  /** Tab title with a pending count, e.g. "(3) Picking Yard · E-Moriawase" — visible even in a background tab. */
  const baseTitle = document.title;
  function titleCount(n) {
    document.title = (n > 0 ? '(' + n + ') ' : '') + baseTitle;
  }

  // ---------- install as a full-screen app + keep the screen awake ----------
  // Needs a secure origin (https:// or localhost). The service worker caches nothing (see sw.js).
  if ('serviceWorker' in navigator && window.isSecureContext) {
    navigator.serviceWorker.register(base + '/sw.js', { scope: base + '/' }).catch((e) => console.warn('[sw]', e));
  }
  const installBtn = document.getElementById('install-btn');
  let installEvent = null;
  window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();                 // show our own "Install app" button instead of the browser banner
    installEvent = e;
    if (installBtn) installBtn.hidden = false;
  });
  if (installBtn) {
    installBtn.addEventListener('click', async () => {
      if (!installEvent) return;
      installEvent.prompt();
      await installEvent.userChoice;
      installEvent = null;
      installBtn.hidden = true;
    });
  }
  window.addEventListener('appinstalled', () => { if (installBtn) installBtn.hidden = true; });

  /**
   * Bluetooth scanner status chip (scan pages + Packing / Sub Assy / Fabrikasi receive).
   * A browser can't see whether a Bluetooth (keyboard-mode) scanner is paired — pairing happens in the tablet's
   * Bluetooth settings. It CAN see how a barcode arrives: a scanner "types" the whole code in a few ms per
   * character, a person needs ~100 ms+. States (kept per page, per day):
   *   waiting — no scan yet today: "Waiting for scanner…" (blinking)
   *   scanner — last scan came from the scanner: "Scanner connected · last scan HH:MM"
   *   stale   — scanner was OK, but nothing scanned for SCANNER_IDLE_MIN: "check the scanner"
   *   manual  — last barcode was typed by hand: "check the scanner is connected"
   * Call note() when a barcode is submitted.
   */
  const SCANNER_MS = 35;          // average gap between characters below this = scanner
  const SCANNER_IDLE_MIN = 10;    // minutes without a scan before the green chip turns into a warning
  function scannerStatus(input, chip) {
    const key = 'scanner.' + (document.body.dataset.route || 'page') + '.';
    let keyTimes = [];

    input.addEventListener('keydown', (e) => {
      if (e.key.length !== 1 && e.key !== 'Enter') return;
      // a new barcode starts when the field is empty or fully selected (after a rejected scan)
      const fresh = input.value === '' || (input.selectionStart === 0 && input.selectionEnd === input.value.length);
      if (fresh && e.key !== 'Enter') keyTimes = [];
      keyTimes.push(performance.now());
    });

    function source() {
      const t = keyTimes;
      keyTimes = [];
      if (t.length < 4) return 'manual';                 // pasted or only a few keys
      return (t[t.length - 1] - t[0]) / (t.length - 1) < SCANNER_MS ? 'scanner' : 'manual';
    }

    function render() {
      if (!chip) return;
      const today = new Date().toDateString();
      let st = store.get(key + 'day') === today ? store.get(key + 'state', 'waiting') : 'waiting';
      const at = store.get(key + 'at', '');
      const mins = Math.floor((Date.now() - store.get(key + 't', 0)) / 60000);
      if (st === 'scanner' && mins >= SCANNER_IDLE_MIN) st = 'stale';
      chip.dataset.state = st;
      chip.querySelector('.scanner-text').textContent =
        st === 'scanner' ? 'Scanner connected · last scan ' + at
        : st === 'stale' ? 'No scan for ' + mins + ' min (last ' + at + ') — check the scanner'
        : st === 'manual' ? 'Typed by hand · ' + at + ' — check the scanner is connected'
        : 'Waiting for scanner… scan any card';
    }

    function note() {
      const clock = document.getElementById('live-clock');
      store.set(key + 'state', source());
      store.set(key + 'at', (clock && clock.textContent.split('· ')[1]) || new Date().toTimeString().slice(0, 5));
      store.set(key + 't', Date.now());
      store.set(key + 'day', new Date().toDateString());
      render();
    }

    render();
    setInterval(render, 30000);
    return { note, render };
  }

  // Remember which station this device uses, so the home page (location picker) can mark it
  if (document.body.dataset.route) store.set('lastRoute', document.body.dataset.route);

  // Tablets at a station should not dim/lock while the screen is open
  let wakeLock = null;
  async function keepAwake() {
    if (!('wakeLock' in navigator) || document.hidden || wakeLock) return;
    try {
      wakeLock = await navigator.wakeLock.request('screen');
      wakeLock.addEventListener('release', () => { wakeLock = null; });
    } catch (e) { /* not allowed (e.g. battery saver) — ignore */ }
  }
  document.addEventListener('visibilitychange', keepAwake);
  keepAwake();

  // ---------- Preparing Time (Leak Test requests at Picking Yard) ----------
  // The server says how many seconds have passed since the request appeared; the screen counts on from there.
  // One request at a time: only the first in the queue runs, the others wait (grey) until it is sent.
  // Green → amber in the last minute → red and counting up when over. Sent: the time it took.
  const PREP_WARN = 60;
  const mmss = (s) => {
    const h = Math.floor(s / 3600);
    const m = Math.floor(s / 60) % 60;
    return (h ? h + ':' + pad(m) : m) + ':' + pad(s % 60);
  };
  function prepState(t, at) {
    if (t.state === 'blocked') return ['idle', 'BOM not complete', '–'];
    if (t.state === 'queued') return ['idle', t.queue === 1 ? 'Next in line' : 'In line · ' + t.queue + ' before', mmss(t.limit)];
    const running = t.state === 'running';
    const used = t.elapsed + (running ? Math.max(0, Math.floor((Date.now() - at) / 1000)) : 0);
    const left = t.limit - used;
    if (!running) return [left < 0 ? 'over' : 'ok', 'Prepared in', mmss(used)];
    if (left < 0) return ['over', 'Over time', '+' + mmss(-left)];
    return [left <= PREP_WARN ? 'warn' : 'ok', 'Preparing Time', mmss(left)];
  }
  /** HTML of the timer block; t = request.prep_timer, at = Date.now() when it was loaded. Keeps itself up to date. */
  function prepTimer(t, at) {
    if (!t) return '';
    const [state, label, text] = prepState(t, at);
    return '<div class="prep-timer" role="timer" data-state="' + state + '"' +
      (t.state === 'running' ? ' data-running data-limit="' + t.limit + '" data-elapsed="' + t.elapsed + '" data-at="' + at + '"' : '') +
      '><span>' + label + '</span><b>' + text + '</b></div>';
  }
  setInterval(() => {
    document.querySelectorAll('.prep-timer[data-running]').forEach((el) => {
      const d = el.dataset;
      const [state, label, text] = prepState({ state: 'running', limit: +d.limit, elapsed: +d.elapsed }, +d.at);
      if (d.state !== state) d.state = state;
      if (el.firstChild.textContent !== label) el.firstChild.textContent = label;
      if (el.lastChild.textContent !== text) el.lastChild.textContent = text;
    });
  }, 250);

  window.App = {
    base, esc, api, ApiError, poll, flash, toast, successPop, busy, icon, store, tiles, tabTiles, newestBy, when, act, isBusy, prepTimer, beep, newWork, titleCount, scannerStatus,
    operator: document.body.dataset.operator || null,
  };
})();
