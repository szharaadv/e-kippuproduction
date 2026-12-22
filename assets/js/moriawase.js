/* /moriawase-pack — two lines:
 *   Leak Test: prepare own parts + receive Picking Yard parts, then Send to Packing
 *   Fabrikasi: receive the request from Fabrikasi, then Send to Fabrikasi */
(function () {
  'use strict';
  const { api, esc, flash, toast, poll, when, act, isBusy, newWork, titleCount, tabTiles, newestBy, icon } = App;
  const watchNew = newWork();

  const $ = (id) => document.getElementById(id);
  let today = '';
  let last = null;

  const EMPTY = {
    in_progress: 'Nothing to prepare, receive or send right now.',
    sent: 'Nothing sent yet today.',
  };

  // Two tabs. "In progress" holds both mp_stage 'in_progress' and 'ready': a card gets its
  // Send button in place as soon as its tasks are done (no separate "Ready to send" tab).
  // "Sent" holds parts sent to Packing (Leak Test) and back to Fabrikasi.
  const tabOf = (r) => (r.mp_stage === 'sent' ? 'sent' : 'in_progress');
  const tabs = tabTiles($('tiles'), [
    { key: 'in_progress', label: 'In progress', tone: 'warn', icon: 'clipboard' },
    { key: 'sent', label: 'Sent', tone: 'ok', icon: 'send' },
  ], { store: 'mp.tab5', initial: 'in_progress', onChange: () => { if (tabs.active !== 'in_progress') stopSelecting(); render(); } });

  // Sent tab search: filter as you type
  $('sent-q').addEventListener('input', () => render());

  // Show all requests, or only Leak Test / only Fabrikasi (remembered per device)
  let srcFilter = ['all', 'leak', 'fab'].includes(App.store.get('mp.src')) ? App.store.get('mp.src') : 'all';
  $('src-filter').addEventListener('click', (e) => {
    const b = e.target.closest('button[data-src]');
    if (!b) return;
    srcFilter = b.dataset.src;
    App.store.set('mp.src', srcFilter);
    render();
  });

  // ---------- multiple select (send up to MAX ready cards with one button) ----------
  const MAX = 8;                 // same limit is enforced by api/mp_send.php
  let selecting = false;
  const selected = new Set();    // request ids, kept across re-renders (polling)

  const btn = (attr, id, label) =>
    '<button type="button" class="btn btn-primary' + (isBusy(id) ? ' is-busy' : '') + '" ' + attr + '="' + id + '">' + esc(label) + '</button>';
  const PY_LABEL = '<span class="task-label">' + icon('box', 16) + 'Picking Yard parts</span>';
  const MP_LABEL = '<span class="task-label">' + icon('tool', 16) + 'Moriawase parts</span>';
  const CHECK = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"></path></svg>';

  // Moriawase's tasks for one request.
  // Leak Test: two parallel tasks — Picking Yard parts (left), own parts (right).
  // Fabrikasi: only its own parts (nothing arrives at Moriawase on this line).
  function tasksHtml(r) {
    const prep = r.mp_prep_status === 'siap'
      ? '<div class="task done">' + MP_LABEL + '<span class="task-state">' + CHECK + ' Prepared · ' + esc(r.mp_prepared_time) + '</span></div>'
      : '<div class="task">' + MP_LABEL + '<span class="task-state">Not prepared</span>' + btn('data-prepare', r.id, 'Mark as Prepared') + '</div>';
    if (r.station === 'fab') return '<div class="tasks one">' + prep + '</div>';

    // Read-only parts list, to check what arrives from Picking Yard
    const parts = selecting ? '' : '<a class="task-link" href="' + esc(App.base) + '/moriawase-pack/parts?id=' + r.id + '">View parts list</a>';
    let py;
    if (r.py_stage === 'delivered') {
      py = '<div class="task done">' + PY_LABEL + '<span class="task-state">' + CHECK + ' Received · ' + esc(r.mp_received_time) + '</span>' + parts + '</div>';
    } else if (r.py_stage === 'delivery') {
      py = '<div class="task delivery">' + PY_LABEL + '<span class="task-state">Delivery · sent ' + esc(r.py_sent_time) + '</span>' + btn('data-receive', r.id, 'Receive') + parts + '</div>';
    } else {
      py = '<div class="task wait">' + PY_LABEL + '<span class="task-state">Waiting for Picking Yard</span>' + parts + '</div>';
    }
    return '<div class="tasks">' + py + prep + '</div>';
  }

  function rowHtml(r) {
    const s = r.mp_stage;
    let action;
    let tone = '';
    let pick = '';               // select-mode extras: checkbox + card classes
    if (selecting && s === 'ready') {
      const on = selected.has(r.id);
      tone = ' selectable' + (on ? ' is-selected' : '');
      pick = '<span class="sel-box" role="checkbox" aria-checked="' + on + '" aria-label="Select ' + esc(r.serial_no) + '">' + CHECK + '</span>';
      action = '<p class="note sel-note">' + (on ? 'Selected' : 'Tap to select') + '</p>';
    } else if (s === 'ready') {
      tone = ' is-ready';
      action = btn('data-send', r.id, 'Send to ' + r.mp_target);
    } else if (s === 'sent') {
      const done = r.dest_stage === 'delivered';
      tone = done ? ' is-delivered' : ' is-delivery';
      action = '<p class="note">' + esc(done
        ? 'Delivered to ' + r.mp_target + ' · ' + r.dest_confirmed_time
        : 'Delivery to ' + r.mp_target + ' · sent ' + r.mp_sent_time) + '</p>';
    } else {
      action = '<p class="note wait">' + (r.station === 'fab' ? 'Prepare the parts to send to Fabrikasi' : 'Finish both tasks to send to Packing') + '</p>';
      if (selecting) tone = ' not-selectable';
    }

    // Source (Leak Test / Fabrikasi): thick coloured left bar on the card + a solid label with where it goes
    return (
      '<article class="mrow src-' + esc(r.station) + tone + '" data-id="' + r.id + '" data-stage="' + s + '">' +
        '<div class="mrow-id">' + pick +
          (r.sebango ? '<span class="pcard-sebango">' + esc(r.sebango) + '</span>' : '') +
          '<div class="kv-big"><span class="src-tag src-' + esc(r.station) + '">' + esc(r.station_label) + ' → ' + esc(r.mp_target) + '</span>' +
          '<span class="mrow-item">' + esc(r.item_code) + '</span>' +
          '<span class="mrow-sub">S/N <span class="mono">' + esc(r.serial_no) + '</span>' +
          (r.plan_date_label ? ' · ' + esc(r.plan_date_label) : '') +
          ' · Request ' + esc(when(r.requested_at, today)) + '</span></div>' +
        '</div>' +
        tasksHtml(r) +
        '<div class="mrow-act">' + action + '</div>' +
      '</article>'
    );
  }

  function render() {
    if (!last) return;
    today = last.server_time.slice(0, 10);
    const s = last.summary;
    tabs.counts({ in_progress: s.in_progress + s.ready, sent: s.sent });
    tabs.sub('in_progress', [
      s.to_receive ? s.to_receive + ' to receive' : '',
      s.to_prepare ? s.to_prepare + ' to prepare' : '',
      s.fab_new ? s.fab_new + ' from Fabrikasi' : '',
      s.ready ? s.ready + ' ready to send' : '',
    ].filter(Boolean).join(' · '));

    // Source filter (All / Leak Test / Fabrikasi) with counts for the current tab
    const inTab = last.rows.filter((r) => tabOf(r) === tabs.active);
    document.querySelectorAll('#src-filter button').forEach((b) => {
      const n = b.dataset.src === 'all' ? inTab.length : inTab.filter((r) => r.station === b.dataset.src).length;
      b.querySelector('.n').textContent = n;
      b.setAttribute('aria-pressed', String(b.dataset.src === srcFilter));
    });

    // In progress: cards ready to send on top, then the rest oldest first. Sent: most recently sent first.
    let rows = inTab.filter((r) => srcFilter === 'all' || r.station === srcFilter);
    const onSent = tabs.active === 'sent';
    $('sent-search').hidden = !onSent;
    const q = onSent ? $('sent-q').value.trim().toUpperCase() : '';
    if (q) rows = rows.filter((r) => [r.serial_no, r.item_code, r.sebango].some((v) => (v || '').toUpperCase().includes(q)));
    if (onSent) rows = rows.sort(newestBy('mp_sent_at'));
    else rows = rows.filter((r) => r.mp_stage === 'ready').concat(rows.filter((r) => r.mp_stage !== 'ready'));

    // Selection only keeps cards that are still ready to send (another tablet may have sent one meanwhile)
    const readyIds = rows.filter((r) => r.mp_stage === 'ready').map((r) => r.id);
    [...selected].forEach((id) => { if (!readyIds.includes(id)) selected.delete(id); });
    readyNow = readyIds;

    $('list').innerHTML = rows.map(rowHtml).join('');
    $('empty').textContent = q ? 'No sent parts match "' + $('sent-q').value.trim() + '".' : EMPTY[tabs.active];
    $('empty').hidden = rows.length > 0;
    renderSelectUi();
  }

  let readyNow = [];   // ready ids in display order (for "Select all ready")

  function renderSelectUi() {
    const toggle = $('select-toggle');
    // The button shows on the In progress tab when there is something to send (or while selecting)
    toggle.hidden = tabs.active !== 'in_progress' || (!selecting && readyNow.length === 0);
    toggle.textContent = selecting ? 'Cancel selection' : 'Select multiple';
    toggle.setAttribute('aria-pressed', String(selecting));

    $('select-bar').hidden = !selecting;
    document.body.classList.toggle('has-select-bar', selecting);
    if (!selecting) return;
    const n = selected.size;
    // "Send 3 to Packing", "Send 2 to Fabrikasi", or "Send 5 (Packing / Fabrikasi)" when mixed
    const targets = [...new Set(last.rows.filter((r) => selected.has(r.id)).map((r) => r.mp_target))];
    const where = targets.length === 1 ? ' to ' + targets[0] : targets.length > 1 ? ' (' + targets.join(' / ') + ')' : '';
    $('select-count').textContent = n + ' selected · max ' + MAX;
    $('select-send').textContent = n ? 'Send ' + n + where : 'Send';
    $('select-send').disabled = n === 0;
    $('select-all').disabled = readyNow.length === 0 || readyNow.slice(0, MAX).every((id) => selected.has(id));
  }

  function startSelecting() { selecting = true; selected.clear(); render(); }
  function stopSelecting() { selecting = false; selected.clear(); }

  function toggleSelect(id) {
    if (selected.has(id)) selected.delete(id);
    else if (selected.size >= MAX) { toast('You can send at most ' + MAX + ' at once.', 2500); return; }
    else selected.add(id);
    render();
  }

  async function sendSelected() {
    const ids = [...selected];
    if (!ids.length) return;
    const button = $('select-send');
    await act('batch', async () => {
      button.classList.add('is-busy');
      try {
        const res = await api('mp_send.php', { data: { ids } });
        flash(res.message);
        stopSelecting();
      } catch (e) {
        toast(e.message);   // all-or-nothing: nothing was sent, selection stays so it can be fixed
      } finally {
        button.classList.remove('is-busy');
      }
      await list.refresh();
    });
  }

  async function load() {
    const res = await api('list.php', { query: { view: 'mp' } });
    const s = res.data.summary;
    // Chime when new work appears: a Leak Test request to prepare, parts arriving from Picking Yard,
    // or a new Fabrikasi request
    const fresh = watchNew(res.data.rows.flatMap((r) => [
      r.station === 'leak' && r.mp_prep_status !== 'siap' && r.mp_stage !== 'sent' ? 'p' + r.id : null,
      r.py_stage === 'delivery' ? 'r' + r.id : null,
      r.station === 'fab' && r.mp_prep_status !== 'siap' && r.mp_stage !== 'sent' ? 'f' + r.id : null,
    ]).filter(Boolean));
    titleCount(s.to_prepare + s.to_receive + s.fab_new + s.ready);
    last = res.data;
    // New work → jump to "In progress" straight away, even if the user is looking at "Sent"
    if (!(fresh && tabs.set('in_progress'))) render();
  }

  async function run(id, button, endpoint) {
    await act(id, async () => {
      button.classList.add('is-busy');
      try {
        const res = await api(endpoint, { data: { id } });
        flash(res.message);
      } catch (e) {
        toast(e.message);
      }
      await list.refresh();
    });
  }

  const ACTIONS = { 'data-prepare': 'mp_prepare.php', 'data-receive': 'mp_receive.php', 'data-send': 'mp_send.php' };
  $('list').addEventListener('click', (e) => {
    for (const [attr, endpoint] of Object.entries(ACTIONS)) {
      const b = e.target.closest('button[' + attr + ']');
      if (b) { run(Number(b.getAttribute(attr)), b, endpoint); return; }
    }
    // Select mode: tapping anywhere on a ready card toggles it
    const card = e.target.closest('.mrow.selectable');
    if (selecting && card) toggleSelect(Number(card.dataset.id));
  });

  $('select-toggle').addEventListener('click', () => { if (selecting) { stopSelecting(); render(); } else startSelecting(); });
  $('select-all').addEventListener('click', () => {
    readyNow.slice(0, MAX).forEach((id) => selected.add(id));
    render();
  });
  $('select-send').addEventListener('click', sendSelected);
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && selecting) { stopSelecting(); render(); } });

  const list = poll(load);
})();
