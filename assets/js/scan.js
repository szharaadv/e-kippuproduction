/* /leaktest, /op1, /fabrikasi — scan Assembly Card → request is sent immediately. Station is fixed per page (data-station).
 * Fabrikasi: the same scan field also confirms receipt — scanning an S/N that was already requested and has been
 * sent back by Moriawase marks it received (api/fab_scan.php decides). */
(function () {
  'use strict';
  const { api, esc, busy, act, isBusy, flash, toast, poll, beep, successPop, store } = App;

  const $ = (id) => document.getElementById(id);
  const input = $('scan-input');
  const errBox = $('scan-error');
  const station = $('scan').dataset.station;   // 'leak' | 'op1' | 'fab'
  const isFab = station === 'fab';
  let sending = false;

  // ---------- last scan card ----------
  function showLast(r, received) {
    $('last-empty').hidden = true;
    $('last-body').hidden = false;
    $('last-label').textContent = received ? 'Last received' : 'Last request';
    const status = $('last-status');
    status.firstElementChild.className = 'dot ' + (received ? 'dot-ok' : 'dot-idle');
    status.lastElementChild.textContent = received ? 'Received from Moriawase Packing · ' + r.dest_confirmed_time : status.dataset.default;
    // Fields with no data (barcode mode has no Sebango / Plan Date) are hidden
    document.querySelectorAll('#last-body [data-f]').forEach((el) => {
      const v = r[el.dataset.f];
      const empty = v == null || v === '';
      el.textContent = empty ? '' : v;
      (el.closest('.last-meta > div') || el).hidden = empty;
    });
  }

  function showError(msg) {
    errBox.hidden = !msg;
    errBox.lastElementChild.textContent = msg || '';
  }

  function focusInput() {
    // Keep the barcode scanner (keyboard wedge) typing into the scan field.
    if (document.activeElement !== input) input.focus({ preventScroll: true });
  }

  // ---------- Bluetooth scanner status ----------
  // A browser can't see whether a Bluetooth (keyboard-mode) scanner is connected, but it can see HOW a barcode
  // arrives: a scanner "types" the whole code in a few milliseconds per character, a person needs ~100 ms+.
  // So each submitted scan is classed as scanner / typed by hand, and the chip shows the last result.
  const SCANNER_MS = 35;        // average gap between characters below this = scanner
  let keyTimes = [];            // keydown timestamps of the current barcode

  input.addEventListener('keydown', (e) => {
    if (e.key.length !== 1 && e.key !== 'Enter') return;
    // a new barcode starts when the field is empty or fully selected (after a rejected scan)
    const fresh = input.value === '' || (input.selectionStart === 0 && input.selectionEnd === input.value.length);
    if (fresh && e.key !== 'Enter') keyTimes = [];
    keyTimes.push(performance.now());
  });

  function inputSource() {
    const t = keyTimes;
    keyTimes = [];
    if (t.length < 4) return 'manual';                 // pasted or only a few keys
    const avg = (t[t.length - 1] - t[0]) / (t.length - 1);
    return avg < SCANNER_MS ? 'scanner' : 'manual';
  }

  function renderScanner() {
    const chip = $('scanner-chip');
    const today = new Date().toDateString();
    const st = store.get('scanner.day') === today ? store.get('scanner.state', 'idle') : 'idle';
    const at = store.get('scanner.at', '');
    chip.dataset.state = st;
    chip.querySelector('.scanner-text').textContent =
      st === 'scanner' ? 'Scanner OK · last scan ' + at
      : st === 'manual' ? 'Typed by hand · ' + at + ' — check the scanner is connected'
      : 'Scanner: scan a card to test';
  }

  function noteScan(source) {
    store.set('scanner.state', source);
    store.set('scanner.at', $('live-clock').textContent.split('· ')[1] || new Date().toTimeString().slice(0, 5));
    store.set('scanner.day', new Date().toDateString());
    renderScanner();
  }

  // Scan (scanner sends Enter) → create the request right away (Fabrikasi: or confirm receipt);
  // the server checks format, duplicates and locks.
  async function send() {
    const barcode = input.value.trim();
    if (!barcode) { showError('Scan or type a barcode first.'); focusInput(); return; }
    if (sending) return;                       // scanner double-Enter: ignore while one is in flight
    sending = true;
    noteScan(inputSource());
    try {
      const res = await busy($('scan-btn'), isFab
        ? api('fab_scan.php', { data: { barcode } })
        : api('request_create.php', { data: { station, barcode } }));
      const received = res.data.action === 'received';
      input.value = '';
      showError('');
      showLast(res.data, received);
      successPop(received ? 'Received' : 'Successful', res.data.item_code + ' · S/N ' + res.data.serial_no);
      beep('ok');
      list.refresh();
    } catch (e) {
      showError(e.message);
      input.select();
      beep('error');
    } finally {
      sending = false;
      focusInput();
    }
  }

  // ---------- today's requests ----------
  const DOT = { warn: 'dot-warn', info: 'dot-info', ok: 'dot-ok', idle: 'dot-idle' };
  const pill = (text, tone) => '<span class="pill"><span class="dot ' + DOT[tone] + '"></span>' + esc(text) + '</span>';

  // One pill per hand-over: Waiting → Delivery → Delivered (stages computed by the server)
  const STAGE = { waiting: ['Waiting', 'idle'], delivery: ['Delivery', 'warn'], delivered: ['Delivered', 'ok'] };
  const stagePill = (label, s) => pill(label + ': ' + STAGE[s][0], STAGE[s][1]);

  function pillsFor(r) {
    if (r.station === 'fab') {
      // Fabrikasi: no Picking Yard — Moriawase prepares the parts, then sends them
      const out = [r.mp_prep_status === 'siap' ? pill('Moriawase parts: Prepared', 'ok') : pill('Moriawase parts: Preparing', 'idle')];
      if (r.mp_stage === 'ready') out.push(pill('Moriawase → Fabrikasi: Ready to send', 'info'));
      if (r.mp_stage === 'sent') out.push(stagePill('Moriawase → Fabrikasi', r.dest_stage));
      return out.join('');
    }
    const dest = r.station === 'leak' ? 'Moriawase' : 'Sub Assy';
    const out = [stagePill('Picking Yard → ' + dest, r.py_stage)];
    if (r.station === 'leak') {
      out.push(r.mp_prep_status === 'siap' ? pill('Moriawase parts: Prepared', 'ok') : pill('Moriawase parts: Preparing', 'idle'));
      if (r.mp_stage === 'ready') out.push(pill('Moriawase → Packing: Ready to send', 'info'));
      if (r.mp_stage === 'sent') out.push(stagePill('Moriawase → Packing', r.dest_stage));
    }
    return out.join('');
  }

  function renderList(rows) {
    const ul = $('req-list');
    if (!rows.length) {
      ul.innerHTML = '<li class="r-empty">No requests yet.</li>';
      return;
    }
    // Fabrikasi: parts on their way back from Moriawase (Delivery) go on top, with a Confirm Received button
    const incoming = (r) => isFab && r.dest_stage === 'delivery';
    rows = rows.filter(incoming).concat(rows.filter((r) => !incoming(r)));
    ul.innerHTML = rows.map((r) =>
      '<li' + (incoming(r) ? ' class="r-incoming"' : '') + '>' +
        '<div class="r-top">' +
          (r.sebango ? '<span class="r-sebango">' + esc(r.sebango) + '</span>' : '') +
          '<span class="r-item">' + esc(r.item_code) + '</span>' +
          '<span class="r-sn">' + esc(r.serial_no) + '</span>' +
          '<span class="r-meta">' + esc(r.requested_time) + '</span>' +
        '</div>' +
        '<div class="r-bottom"><div class="pills">' + pillsFor(r) + '</div>' +
        (incoming(r)
          ? '<button type="button" class="btn btn-primary r-btn' + (isBusy(r.id) ? ' is-busy' : '') + '" data-receive="' + r.id + '">Confirm Received</button>'
          : '') +
        '</div>' +
      '</li>'
    ).join('');
  }

  // Fabrikasi: button on an incoming row (same as scanning it again)
  async function confirmRow(id, button) {
    await act(id, async () => {
      button.classList.add('is-busy');
      try {
        const res = await api('fab_scan.php', { data: { id } });
        showError('');
        showLast(res.data, true);
        successPop('Received', res.data.item_code + ' · S/N ' + res.data.serial_no);
        beep('ok');
      } catch (e) {
        toast(e.message);
        beep('error');
      }
      await list.refresh();
    });
    focusInput();
  }

  // Only this station's requests
  async function loadList() {
    const res = await api('list.php', { query: { view: 'scan', station } });
    renderList(res.data.rows);
    // Admin order lock (Leak Test: "scan at OP1 first") — shown only while it is on
    const lock = res.data.order_lock;
    $('rule-chip').hidden = !(lock && lock.on);
    if (lock && lock.on) $('rule-chip').querySelector('.rule-text').textContent = 'Only S/Ns already scanned at ' + lock.after;
  }

  // ---------- events ----------
  $('scan-form').addEventListener('submit', (e) => { e.preventDefault(); send(); });
  $('req-list').addEventListener('click', (e) => {
    const b = e.target.closest('button[data-receive]');
    if (b) confirmRow(Number(b.dataset.receive), b);
  });
  // Clicking empty space returns focus to the scan field
  document.addEventListener('click', (e) => {
    if (!e.target.closest('button, input, a, select, textarea')) focusInput();
  });

  focusInput();
  renderScanner();
  const list = poll(loadList);
})();
