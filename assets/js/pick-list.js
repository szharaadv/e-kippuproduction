/* /leaktest/py/pick — tick every BOM part, then Confirm Send. /moriawase-pack/parts — same list, read-only */
(function () {
  'use strict';
  const { api, esc, toast, poll, successPop } = App;

  document.body.classList.add('page-pick');     // fixed layout: only the rack map scrolls (app.css)

  const $ = (id) => document.getElementById(id);
  const page = $('pick');
  const id = Number(page.dataset.id);
  const viewOnly = page.dataset.readonly === '1';
  const CHECK = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"></path></svg>';

  let data = null;
  let sending = false;
  let edits = 0;                    // counts ticks, so a list loaded before a tick never overwrites it
  const saving = new Set();         // parts_code being saved

  const canPick = () => !viewOnly && data.request.py_status === 'menunggu';

  // ---------- Preparing Time ----------
  // Runs from the moment this list was opened from the Picking Yard board, which is also when the
  // 43" TV switched to this engine (api/pick_list.php), so both show the same number. The server
  // sends the seconds left; the tablet counts them down itself, so the value moves every second
  // instead of jumping each time the list reloads.
  let prep = null;                    // { seconds, warn, at }

  const prepLeft   = () => prep.seconds - Math.round((Date.now() - prep.at) / 1000);
  const prepStatus = (l) => (l <= 0 ? 'late' : (l <= prep.warn ? 'warning' : 'normal'));
  const mmss = (s) => (s < 0 ? '-' : '') + Math.floor(Math.abs(s) / 60) + ':' + String(Math.abs(s) % 60).padStart(2, '0');

  function prepHtml() {
    if (!prep) return '';
    const l = prepLeft();
    return '<div class="kv-big pick-prep" id="prep" data-status="' + prepStatus(l) + '">' +
             '<span class="kv-label">Preparing Time</span><b id="prep-value">' + mmss(l) + '</b>' +
           '</div>';
  }

  // Between renders only the two values change, so the rest of the header is left alone
  function paintPrep() {
    const box = $('prep');
    if (!box || !prep) return;
    const l = prepLeft();
    box.dataset.status = prepStatus(l);
    $('prep-value').textContent = mmss(l);
  }
  setInterval(paintPrep, 1000);

  // ---------- rack map ----------
  // Moriawase locator P04-R28/U3/T1/B → rack 28, box U3 (column), level T1 (row), position B.
  // The map is drawn as you see the rack standing in front of it.
  const TOP_LEVEL_FIRST = false;         // false: T4 is the top row, T1 the bottom row (as on the real rack)
  const LEVELS = 4;
  const BOXES = 5;                       // default number of boxes (U) along a rack
  // side = where the rack stands when you walk down the aisle (28 right, the others left; 29 is a single rack, treated as left).
  // Facing a left rack U1 is on your left; facing a right rack you have turned around, so it is drawn U5…U1.
  // boxes = number of boxes when it is not BOXES.
  const RACKS = { 11: { side: 'left' }, 15: { side: 'left' }, 27: { side: 'left' }, 28: { side: 'right' }, 29: { side: 'left' } };
  const SIDE = { left: '← Left side', right: 'Right side →' };

  const NO_RACK = 'none';
  let current = null;                    // rack on screen: number, or NO_RACK

  const rackOf = (p) => (p.place ? p.place.rack : NO_RACK);
  const rackName = (k) => (k === NO_RACK ? 'No rack' : 'Rack ' + k);
  const racks = () => [...new Set(data.parts.map(rackOf))];           // server order: by rack, "No rack" last
  const inRack = (k) => data.parts.filter((p) => rackOf(p) === k);
  const isDone = (k) => inRack(k).every((p) => p.picked);
  const range = (n) => Array.from({ length: n }, (_, i) => i + 1);

  const box = (p) => (viewOnly ? '' : '<span class="sel-box">' + CHECK + '</span>');
  /** Button while it can be ticked, plain box otherwise */
  function tickable(cls, p, body) {
    const c = cls + (p.picked && !viewOnly ? ' is-selected' : '');
    const label = p.parts_code + ' ' + p.description + ', ' + (p.locator_mp || 'no Moriawase locator') + ', qty ' + (p.qty == null ? 'missing' : p.qty);
    return canPick()
      ? '<button type="button" class="' + c + '" role="checkbox" aria-checked="' + p.picked + '" aria-label="' + esc(label) + '" data-part="' + esc(p.parts_code) + '">' + body + '</button>'
      : '<div class="' + c + '">' + body + '</div>';
  }

  const tileHtml = (p) => tickable('rm-part', p,
    '<span class="rm-top"><b class="rm-pos">' + esc(p.place.pos) + '</b>' + box(p) + '</span>' +
    '<b class="rm-code">' + esc(p.parts_code) + '</b><span class="rm-desc">' + esc(p.description) + '</span>' +
    '<span class="rm-qty">Qty <b>' + (p.qty == null ? '?' : p.qty) + '</b></span>');

  // Several parts can share a box + level (positions A, B, …): they stack inside the same cell
  function mapHtml(k) {
    const parts = inRack(k);
    const cfg = RACKS[k] || {};
    const us = range(Math.max(cfg.boxes || BOXES, ...parts.map((p) => p.place.box)));
    const ts = range(Math.max(LEVELS, ...parts.map((p) => p.place.level)));
    if (cfg.side === 'right') us.reverse();
    if (!TOP_LEVEL_FIRST) ts.reverse();
    return '<div class="rack-map" style="--boxes:' + us.length + '">' +
      '<span class="rm-corner"></span>' + us.map((u) => '<span class="rm-axis rm-u">U' + u + '</span>').join('') +
      ts.map((t) => '<span class="rm-axis">T' + t + '</span>' + us.map((u) => {
        const here = parts.filter((p) => p.place.box === u && p.place.level === t);
        return '<div class="rm-cell' + (here.length ? ' has-part' : '') + '"><span class="rm-name">U' + u + 'T' + t + '</span>' + here.map(tileHtml).join('') + '</div>';
      }).join('')).join('') +
      '</div>';
  }

  // Parts without a Moriawase locator: plain list
  const listHtml = (k) => '<div class="pick-list">' + inRack(k).map((p) => tickable('pick-row', p,
    box(p) + '<span class="pick-part"><b>' + esc(p.parts_code) + '</b><span>' + esc(p.description) + '</span>' +
    '<small>' + esc(p.locator_mp || 'No Moriawase locator') + (p.locator ? ' · Locator ' + esc(p.locator) : '') + '</small></span>' +
    '<span class="pick-qty"><span class="kv-label">Qty</span><b>' + (p.qty == null ? '?' : p.qty) + '</b></span>')).join('') + '</div>';

  function renderRack() {
    const all = racks();
    $('rack-nav').hidden = !all.length;
    if (!all.length) { $('parts').innerHTML = ''; return; }
    if (!all.includes(current)) current = all.find((k) => !isDone(k)) ?? all[0];
    const i = all.indexOf(current);
    const here = inRack(current);
    const side = SIDE[(RACKS[current] || {}).side];
    const label = '<span><b>' + rackName(current) + '</b> ' +
      (viewOnly ? here.length + ' parts' : here.filter((p) => p.picked).length + ' / ' + here.length + ' picked') +
      ' <small>(' + (i + 1) + ' of ' + all.length + ')</small>' + (side ? '<em>' + side + '</em>' : '') + '</span>';
    // No prev/next arrows while picking (decision Dec 2026): a rack is emptied before the next one
    // opens, so the button at the bottom is the only way on. Jumping ahead is how a part gets left
    // behind in a rack the picker already walked away from.
    // Moriawase Packing only reads this list — nothing to finish there, so that view keeps them.
    const arrow = (to, aria, d) => '<button type="button" data-rack="' + (all[to] ?? '') + '" aria-label="' + aria + '"' + (all[to] === undefined ? ' disabled' : '') + '>' +
      '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + d + '"/></svg></button>';
    $('rack-nav').innerHTML = viewOnly
      ? arrow(i - 1, 'Previous rack', 'M15 6l-6 6 6 6') + label + arrow(i + 1, 'Next rack', 'M9 6l6 6-6 6')
      : label;
    $('parts').innerHTML = current === NO_RACK ? listHtml(current) : mapHtml(current);
  }

  function showRack(k) {
    current = k;
    render();
    $('scroll').scrollTop = 0;   // start at the top of the new rack
  }

  // Next rack that still has something to pick, looking forward first, then from the start
  function nextRack() {
    const all = racks();
    const i = all.indexOf(current);
    return all.slice(i + 1).concat(all.slice(0, i)).find((k) => !isDone(k));
  }

  function render() {
    const r = data.request;
    const total = data.parts.length;
    const done = data.parts.filter((p) => p.picked).length;
    const sent = r.py_status === 'dikirim';

    $('head').hidden = false;
    $('head').innerHTML =
      '<div class="kv-big"><span class="kv-label">Item Code</span><span class="pcard-item">' + esc(r.item_code) + '</span></div>' +
      '<div class="kv-big"><span class="kv-label">S/N</span><span class="pcard-item">' + esc(r.serial_no) + '</span></div>' +
      '<div class="kv-big"><span class="kv-label">Send to</span><span class="pick-dest">' + esc(r.dest_label) + '</span></div>' +
      prepHtml() +
      '<div class="pick-progress"><span><b>' + (viewOnly ? total : done + ' / ' + total) + '</b> ' + (viewOnly ? 'parts' : 'picked') +
        (sent ? ' · sent ' + esc(r.py_sent_time) : '') + '</span>' +
        (viewOnly ? '' : '<div class="pick-meter"><i style="width:' + (total ? done / total * 100 : 0) + '%"></i></div>') + '</div>';

    // Keep keyboard focus on the same part across re-renders
    const focused = document.activeElement && document.activeElement.dataset ? document.activeElement.dataset.part : null;
    renderRack();
    if (focused) {
      const b = [...document.querySelectorAll('[data-part]')].find((x) => x.dataset.part === focused);
      if (b) b.focus({ preventScroll: true });
    }

    $('empty').hidden = total > 0;
    $('empty').textContent = 'BOM not found for model ' + r.item_code + '.' + (viewOnly ? '' : ' It cannot be sent until the BOM is imported.');

    const btn = $('confirm');
    btn.hidden = !canPick();
    // One button: rack not finished (disabled) → go to the next open rack → Confirm Send when everything is ticked
    const rackDone = total > 0 && isDone(current);
    if (total > 0 && done === total) {
      btn.textContent = 'Confirm Send';
      btn.disabled = sending || saving.size > 0;
    } else if (rackDone) {
      btn.textContent = rackName(current) + ' done — go to ' + rackName(nextRack());
      btn.disabled = false;
    } else {
      const left = total ? inRack(current).filter((p) => !p.picked).length : 0;
      btn.textContent = total ? rackName(current) + ': ' + left + ' left to pick' : 'Confirm Send';
      btn.disabled = true;
    }
  }

  async function load() {
    const before = edits;
    let res;
    try {
      // from=py tells the server this is the Picking Yard, so the 43" TV follows this engine
      res = await api('pick_list.php', { query: { id, from: viewOnly ? 'mp' : 'py' } });
    } catch (e) {
      if (e.status !== 422) throw e;          // connection problem: the poller shows "Offline"
      $('empty').textContent = e.message;
      $('empty').hidden = false;
      return;
    }
    if (before !== edits || saving.size) return;
    data = res.data;
    // null on a list that was already sent, or on a second tablet showing another engine
    prep = res.data.timer ? { seconds: res.data.timer.seconds, warn: res.data.timer.warn, at: Date.now() } : null;
    render();
  }

  async function toggle(code) {
    const p = data.parts.find((x) => x.parts_code === code);
    if (!p || saving.has(code) || sending) return;
    const picked = !p.picked;
    edits++;
    saving.add(code);
    p.picked = picked;
    render();
    let failed = false;
    try {
      await api('pick.php', { data: { id, parts_code: code, picked: picked ? 1 : 0 } });
    } catch (e) {
      failed = true;
      p.picked = !picked;
      toast(e.message);
    }
    edits++;
    saving.delete(code);
    render();
    if (failed) list.refresh();               // e.g. another tablet already sent it
  }

  async function confirmSend() {
    if (sending) return;
    if (!data.parts.every((p) => p.picked)) {
      showRack(nextRack());
      return;
    }
    sending = true;
    render();
    try {
      const res = await api('py_send.php', { data: { id, station: 'leak' } });
      successPop('Sent', res.data.item_code + ' · ' + res.data.serial_no);
      setTimeout(() => location.assign(page.dataset.back), 1200);
    } catch (e) {
      sending = false;
      toast(e.message);
      await list.refresh();
      if (data) render();
    }
  }

  $('parts').addEventListener('click', (e) => {
    const b = e.target.closest('button[data-part]');
    if (b) toggle(b.dataset.part);
  });
  $('rack-nav').addEventListener('click', (e) => {
    const nav = e.target.closest('button[data-rack]');
    if (nav) showRack(nav.dataset.rack === NO_RACK ? NO_RACK : Number(nav.dataset.rack));
  });
  $('confirm').addEventListener('click', confirmSend);

  const list = poll(load);
})();
