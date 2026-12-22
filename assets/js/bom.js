/* /bom — Master BOM: fill in empty Locator Moriawase (per part) and qty (per model) */
(function () {
  'use strict';
  const { api, esc, toast, busy, tiles, poll } = App;

  const $ = (id) => document.getElementById(id);
  const LOCATOR_RE = /^[A-Z0-9]+-R\d+\/U\d+\/T\d+\/[A-Z]+$/;
  const ok = (m) => toast(m, 3000, 'ok');

  // Admin PIN: asked once when opening /bom (kept for this browser tab), sent as a header on every call.
  // The server checks it every time; a 403 (wrong or changed PIN) locks the page again.
  let pin = sessionStorage.getItem('bom.pin') || '';
  const headers = () => ({ 'X-Admin-Pin': pin });

  // Gate: 'setup' = no admin PIN yet (set it once, typed twice) · 'locked' = type the PIN to open
  let gateMode = 'locked';
  function showGate(mode, message) {
    gateMode = mode;
    const setup = mode === 'setup';
    $('gate-title').textContent = setup ? 'Set the admin PIN' : 'Master BOM is locked';
    $('gate-text').textContent = setup
      ? 'No admin PIN yet. Choose a PIN of 4 to 8 digits — it can be set only once. It also unlocks the admin switches.'
      : 'Enter the admin PIN to open it.';
    $('gate-pin2').hidden = !setup;
    $('gate-btn').textContent = setup ? 'Set PIN' : 'Open';
    $('gate-err').textContent = message || '';
    $('gate-pin').value = $('gate-pin2').value = '';
    $('content').hidden = true;
    $('gate').hidden = false;
    $('gate-pin').focus();
  }

  async function lock(message) {
    pin = '';
    sessionStorage.removeItem('bom.pin');
    let set = true;
    try { set = (await api('admin_pin.php')).data.pin_set; } catch (e) { /* show the PIN box; the server decides */ }
    showGate(set ? 'locked' : 'setup', set ? message : '');
  }

  async function change(data) {
    try {
      return await api('bom.php', { data, headers: headers() });
    } catch (e) {
      if (e.status === 403) lock(e.message);
      throw e;
    }
  }

  // Filters live in the URL so a link can open e.g. one model straight away
  const qs = new URLSearchParams(location.search);
  const state = {
    view: qs.get('view') === 'model' ? 'model' : 'parts',
    model: (qs.get('model') || '').toUpperCase(),
    q: qs.get('q') || '',
    empty: qs.get('show') !== 'all',
  };
  $('f-q').value = state.q;

  function syncUrl() {
    const u = new URLSearchParams();
    if (state.view === 'model') u.set('view', 'model');
    if (state.view === 'model' && state.model) u.set('model', state.model);
    if (state.q) u.set('q', state.q);
    if (!state.empty) u.set('show', 'all');
    history.replaceState(null, '', location.pathname + (u.toString() ? '?' + u : ''));
  }

  function press(group, attr, value) {
    $(group).querySelectorAll('button').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset[attr] === value)));
  }

  function renderControls() {
    press('view', 'view', state.view);
    press('show', 'show', state.empty ? 'empty' : 'all');
    $('model-field').hidden = state.view !== 'model';
  }

  function renderOverview(d) {
    tiles($('tiles'), [
      { label: 'Models', value: d.summary.models, tone: 'idle', icon: 'list' },
      { label: 'Parts without Locator Moriawase', value: d.summary.parts_no_locator, tone: d.summary.parts_no_locator ? 'warn' : 'ok', icon: 'box' },
      { label: 'Empty qty', value: d.summary.no_qty, tone: d.summary.no_qty ? 'error' : 'ok', icon: 'clipboard' },
    ]);
    const sel = $('f-model');
    sel.innerHTML = '<option value="">Choose a model…</option>' + d.models.map((m) => {
      const blank = m.no_locator + m.no_qty;
      return '<option value="' + esc(m.item_code) + '">' + esc(m.item_code) + ' · ' + m.parts + ' parts' +
        (blank ? ' · ' + blank + ' empty' : '') + '</option>';
    }).join('');
    sel.value = d.models.some((m) => m.item_code === state.model) ? state.model : '';
  }

  const locInput = (v) =>
    '<input class="bom-in bom-loc' + (v ? '' : ' is-empty') + '" data-field="locator_mp" value="' + esc(v || '') + '" ' +
    'data-orig="' + esc(v || '') + '" placeholder="P04-R28/U3/T1/B" spellcheck="false" aria-label="Locator Moriawase">';
  const qtyInput = (v) =>
    '<input class="bom-in bom-qty' + (v == null ? ' is-empty' : '') + '" data-field="qty" value="' + (v == null ? '' : v) + '" ' +
    'data-orig="' + (v == null ? '' : v) + '" inputmode="numeric" placeholder="–" aria-label="Qty">';
  const saveBtn = '<button class="btn btn-primary btn-sm bom-save" type="button" data-act="save" disabled>Save</button>';

  function partsRow(r) {
    return '<tr data-part="' + esc(r.parts_code) + '">' +
      '<td class="mono nowrap">' + esc(r.parts_code) + '</td>' +
      '<td>' + esc(r.description) + '</td>' +
      '<td class="nowrap"><span class="bom-models" title="' + esc(r.model_list) + '">' + r.models + ' ' + (r.models === 1 ? 'model' : 'models') + '</span></td>' +
      '<td class="nowrap">' + locInput(r.locator_mp) + '</td>' +
      '<td class="nowrap">' + saveBtn + '</td>' +
    '</tr>';
  }

  function modelRow(r) {
    return '<tr data-part="' + esc(r.parts_code) + '" data-model="' + esc(r.item_code) + '">' +
      '<td class="mono nowrap">' + esc(r.parts_code) + '</td>' +
      '<td>' + esc(r.description) + '</td>' +
      '<td class="mono nowrap muted">' + esc(r.locator || '–') + '</td>' +
      '<td class="nowrap">' + locInput(r.locator_mp) + '</td>' +
      '<td class="nowrap">' + qtyInput(r.qty) + '</td>' +
      '<td class="muted nowrap bom-when">' + (r.updated ? esc(r.updated) + (r.updated_by ? '<br>' + esc(r.updated_by) : '') : 'Imported') + '</td>' +
      '<td><div class="bom-act">' + saveBtn +
        '<button class="btn btn-secondary btn-sm" type="button" data-act="delete" aria-label="Remove ' + esc(r.parts_code) + '">Remove</button></div></td>' +
    '</tr>';
  }

  function renderRows(d) {
    const parts = state.view === 'parts';
    $('head').innerHTML = parts
      ? '<tr><th>Parts Code</th><th>Description</th><th>Used in</th><th>Locator Moriawase</th><th></th></tr>'
      : '<tr><th>Parts Code</th><th>Description</th><th>Locator</th><th>Locator Moriawase</th><th>Qty</th><th>Last edit</th><th></th></tr>';
    $('note').textContent = parts
      ? 'Locator Moriawase is per part: saving it here fills it in for every model that uses the part.'
      : 'Qty is per model. Locator Moriawase is per part — changing it here also changes it for every other model with this part.';
    $('rows').innerHTML = d.rows.map(parts ? partsRow : modelRow).join('');

    const empty = $('empty');
    empty.hidden = d.rows.length > 0;
    if (!parts && !state.model) empty.textContent = 'Choose a model to see its parts.';
    else if (state.empty) empty.textContent = parts ? 'Every part has a Locator Moriawase.' : 'Nothing empty in ' + state.model + '.';
    else empty.textContent = 'No parts match this search.';

    $('add').hidden = parts || !state.model;
    $('add-model').textContent = state.model;
  }

  // Someone is typing: background refreshes (poll) must not wipe what is not saved yet
  function editing() {
    const a = document.activeElement;
    return [...document.querySelectorAll('#rows tr')].some(dirty) ||
      [...$('add').elements].some((i) => i.name && i.value.trim() !== '') ||
      !!(a && a.closest && a.closest('#rows, #add') && a.matches('input'));
  }

  let forced = true;
  async function fetchData() {
    if (!pin || (!forced && editing())) return;
    forced = false;
    syncUrl();
    renderControls();
    let res;
    try {
      res = await api('bom.php', { headers: headers(), query: {
        view: state.view, model: state.view === 'model' ? state.model : '', q: state.q, incomplete: state.empty ? 1 : '',
      } });
    } catch (e) {
      if (e.status !== 403) throw e;
      lock(e.message);
      return;
    }
    $('gate').hidden = true;
    $('content').hidden = false;
    renderOverview(res.data);
    renderRows(res.data);
  }

  // After a filter change or a save: always reload (also while an input still has focus)
  function load() {
    forced = true;
    renderControls();
    list.refresh();
  }

  // ---------- editing ----------

  function dirty(tr) {
    return [...tr.querySelectorAll('.bom-in')].some((i) => i.value.trim() !== i.dataset.orig);
  }

  function check(input) {
    const v = input.value.trim().toUpperCase().replace(/\s+/g, '');
    if (input.dataset.field === 'locator_mp') {
      return v === '' || LOCATOR_RE.test(v) ? null : 'Use the format P04-R28/U3/T1/B (rack / box / level / position).';
    }
    return /^\d+$/.test(v) && +v >= 1 && +v <= 999 ? null : 'Qty must be a whole number from 1 to 999.';
  }

  async function save(tr) {
    const btn = tr.querySelector('[data-act="save"]');
    const changed = [...tr.querySelectorAll('.bom-in')].filter((i) => i.value.trim() !== i.dataset.orig);
    for (const i of changed) {
      const err = check(i);
      if (err) { i.classList.add('is-bad'); i.focus(); toast(err); return; }
    }
    const loc = changed.find((i) => i.dataset.field === 'locator_mp');
    if (loc && loc.value.trim() === '' && !confirm('Clear the Locator Moriawase of ' + tr.dataset.part + ' for every model?')) return;
    try {
      await busy(btn, (async () => {
        for (const i of changed) {
          const v = i.value.trim().toUpperCase().replace(/\s+/g, '');
          const res = i.dataset.field === 'locator_mp'
            ? await change({ action: 'locator', parts_code: tr.dataset.part, locator_mp: v })
            : await change({ action: 'qty', item_code: tr.dataset.model, parts_code: tr.dataset.part, qty: v });
          ok(res.message);
          i.value = i.dataset.orig = v;   // saved: no longer counts as unsaved
        }
      })());
    } catch (e) {
      // keep what was typed (e.g. wrong PIN): fix it and press Save again
      toast(e.message);
      btn.disabled = !dirty(tr);
      return;
    }
    load();
  }

  async function remove(tr) {
    if (!confirm('Remove ' + tr.dataset.part + ' from the BOM of ' + tr.dataset.model + '?\nPicking Yard will no longer pick this part for this model.')) return;
    try {
      const res = await change({ action: 'delete', item_code: tr.dataset.model, parts_code: tr.dataset.part });
      ok(res.message);
    } catch (e) {
      toast(e.message);
    }
    load();
  }

  $('rows').addEventListener('input', (e) => {
    const tr = e.target.closest('tr');
    if (!tr || !e.target.classList.contains('bom-in')) return;
    e.target.classList.remove('is-bad');
    e.target.classList.toggle('is-empty', e.target.value.trim() === '');
    tr.querySelector('[data-act="save"]').disabled = !dirty(tr);
  });
  $('rows').addEventListener('keydown', (e) => {
    if (e.key !== 'Enter' || !e.target.classList.contains('bom-in')) return;
    e.preventDefault();
    const tr = e.target.closest('tr');
    if (dirty(tr)) save(tr);
  });
  $('rows').addEventListener('click', (e) => {
    const b = e.target.closest('button[data-act]');
    if (!b) return;
    const tr = b.closest('tr');
    if (b.dataset.act === 'save') save(tr);
    else if (b.dataset.act === 'delete') remove(tr);
  });

  $('add').addEventListener('submit', async (e) => {
    e.preventDefault();
    const f = e.target;
    const data = Object.fromEntries(new FormData(f).entries());
    Object.keys(data).forEach((k) => { data[k] = data[k].trim(); });
    ['parts_code', 'locator_mp', 'locator'].forEach((k) => { data[k] = data[k].toUpperCase().replace(/\s+/g, ''); });
    try {
      const res = await busy(f.querySelector('button'), change(Object.assign({ action: 'add', item_code: state.model }, data)));
      ok(res.message);
      f.reset();
      load();
    } catch (err) {
      toast(err.message);
    }
  });

  // ---------- filters ----------

  $('view').addEventListener('click', (e) => {
    const b = e.target.closest('button');
    if (!b || b.dataset.view === state.view) return;
    state.view = b.dataset.view;
    load();
  });
  $('show').addEventListener('click', (e) => {
    const b = e.target.closest('button');
    if (!b) return;
    state.empty = b.dataset.show === 'empty';
    load();
  });
  $('f-model').addEventListener('change', (e) => { state.model = e.target.value; load(); });
  let typing = null;
  $('f-q').addEventListener('input', () => {
    clearTimeout(typing);
    typing = setTimeout(() => { state.q = $('f-q').value.trim(); load(); }, 300);
  });
  $('filters').addEventListener('submit', (e) => e.preventDefault());

  // ---------- PIN gate ----------

  $('gate').addEventListener('submit', async (e) => {
    e.preventDefault();
    const value = $('gate-pin').value.trim();
    if (!value) { $('gate-err').textContent = 'Enter the PIN.'; return; }
    const btn = $('gate-btn');
    try {
      if (gateMode === 'setup') {
        // first time: set the PIN (the server accepts this only while no PIN is set)
        await busy(btn, api('admin_pin.php', { data: { pin: value, pin2: $('gate-pin2').value.trim() } }));
        ok('Admin PIN set.');
      } else {
        // check the PIN first, then open the page
        await busy(btn, api('bom.php', { headers: { 'X-Admin-Pin': value }, query: { view: 'parts', incomplete: 1 } }));
      }
    } catch (err) {
      if (err.status === 403 && gateMode === 'setup') { lock(err.message); return; }   // set meanwhile elsewhere
      if (err.status === 403 && gateMode === 'locked' && /not set/i.test(err.message)) { lock(); return; }   // PIN was cleared
      $('gate-err').textContent = err.message;
      $('gate-pin').select();
      return;
    }
    pin = value;
    sessionStorage.setItem('bom.pin', pin);
    $('gate-err').textContent = '';
    load();
  });

  if (!pin) lock();
  const list = poll(fetchData);
})();
