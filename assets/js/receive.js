/* /sub-assy and /packing — confirm receipt (scan or button). Locks are enforced by api/confirm.php. */
(function () {
  'use strict';
  const { api, esc, flash, busy, poll, when, act, isBusy, beep, titleCount, tabTiles, newestBy, newWork } = App;
  const watchNew = newWork();

  const $ = (id) => document.getElementById(id);
  const root = $('receive');
  const dest = root.dataset.dest;              // 'sub-assy' | 'packing'
  const from = root.dataset.from;              // 'Picking Yard' | 'Moriawase Packing'
  const view = { 'sub-assy': 'sa', packing: 'pk', fabrikasi: 'fr' }[dest];
  const input = $('scan-input');
  const scanner = App.scannerStatus(input, $('scanner-chip'));   // Bluetooth scanner status chip
  const errBox = $('scan-error');
  let today = '';
  let last = null;
  let lastHit = null;                          // id of the row just confirmed, briefly highlighted

  // When it was sent to this screen: Sub Assy ← Picking Yard; Packing ← Moriawase Packing (Send to Packing)
  // (Packing and Fabrikasi both receive from Moriawase Packing)
  const sentTime = (r) => (dest === 'sub-assy' ? r.py_sent_time : r.mp_sent_time);

  // Tab = dest_stage from the server. "upstream" (not sent here yet) is not shown at all:
  // the destination only sees parts that are on their way (Delivery) or received (Delivered).
  const EMPTY = {
    delivery: 'Nothing on its way right now.',
    delivered: 'Nothing delivered yet today.',
  };

  const tabs = tabTiles($('tiles'), [
    { key: 'delivery', label: 'Delivery', tone: 'warn', icon: 'truck' },
    { key: 'delivered', label: 'Delivered', tone: 'ok', icon: 'check' },
  ], { store: view + '.tab2', initial: 'delivery', onChange: () => render() });

  function rowHtml(r) {
    const got = r.dest_stage === 'delivered';

    const pill = got
      ? '<span class="pill"><span class="dot dot-ok"></span>Delivered</span>'
      : '<span class="pill"><span class="dot dot-warn"></span>Delivery</span>';
    const sub = 'From ' + from + ' · sent ' + sentTime(r);

    const action = got
      ? '<p class="note">Delivered · ' + esc(r.dest_confirmed_time) + '</p>'
      : '<button type="button" class="btn btn-primary' + (isBusy(r.id) ? ' is-busy' : '') + '" data-confirm="' + r.id + '">Confirm Received</button>';

    const cls = 'mrow is-' + r.dest_stage + (r.id === lastHit ? ' flash-hit' : '');
    return (
      '<article class="' + cls + '">' +
        '<div class="mrow-id rrow-id">' +
          (r.sebango ? '<span class="pcard-sebango">' + esc(r.sebango) + '</span>' : '') +
          '<div class="kv-big"><span class="mrow-item">' + esc(r.item_code) + '</span>' +
          '<span class="mrow-sub">S/N <span class="mono">' + esc(r.serial_no) + '</span>' +
          (r.plan_date_label ? ' · ' + esc(r.plan_date_label) : '') +
          ' · Request ' + esc(when(r.requested_at, today)) + '</span></div>' +
        '</div>' +
        '<div class="rrow-status">' + pill + '<span class="sub">' + esc(sub) + '</span></div>' +
        '<div class="mrow-act">' + action + '</div>' +
      '</article>'
    );
  }

  function render() {
    if (!last) return;
    today = last.server_time.slice(0, 10);
    tabs.counts(last.summary);

    // Delivery: oldest request first (server order). Delivered: most recently confirmed first.
    let rows = last.rows.filter((r) => r.dest_stage === tabs.active);
    if (tabs.active === 'delivered') rows = rows.sort(newestBy('dest_confirmed_at'));

    $('list').innerHTML = rows.map(rowHtml).join('');
    $('empty').textContent = EMPTY[tabs.active];
    $('empty').hidden = rows.length > 0;
  }

  async function load() {
    const res = await api('list.php', { query: { view } });
    titleCount(res.data.summary.delivery);
    // Parts newly on their way here → chime and jump to "Delivery", even if the user is looking at "Delivered"
    const fresh = watchNew(res.data.rows.filter((r) => r.dest_stage === 'delivery').map((r) => r.id));
    last = res.data;
    if (!(fresh && tabs.set('delivery'))) render();
  }

  function showError(msg) {
    errBox.hidden = !msg;
    errBox.lastElementChild.textContent = msg || '';
  }

  function focusInput() {
    if (document.activeElement !== input) input.focus({ preventScroll: true });
  }

  function confirmed(res) {
    beep('ok');
    input.value = '';
    showError('');
    flash(res.message);
    lastHit = res.data.id;
    setTimeout(() => { if (lastHit === res.data.id) { lastHit = null; list.refresh(); } }, 4000);
  }

  // Scan the Assembly Card → server finds the request by Item Code + S/N and checks the lock
  async function confirmScan() {
    const barcode = input.value.trim();
    if (!barcode) { showError('Scan the Assembly Card barcode first.'); focusInput(); return; }
    scanner.note();
    flash('');
    try {
      confirmed(await busy($('scan-btn'), api('confirm.php', { data: { dest, barcode } })));
    } catch (e) {
      showError(e.message);
      beep('error');
      input.select();
    }
    await list.refresh();
    focusInput();
  }

  // Button on a delivery row
  async function confirmId(id, btn) {
    await act(id, async () => {
      btn.classList.add('is-busy');
      flash('');
      try {
        confirmed(await api('confirm.php', { data: { dest, id } }));
      } catch (e) {
        showError(e.message);
        beep('error');
      }
      await list.refresh();
    });
    focusInput();
  }

  $('scan-form').addEventListener('submit', (e) => { e.preventDefault(); confirmScan(); });
  $('list').addEventListener('click', (e) => {
    const b = e.target.closest('button[data-confirm]');
    if (b) confirmId(Number(b.dataset.confirm), b);
  });
  document.addEventListener('click', (e) => {
    if (!e.target.closest('button, input, a, select, textarea')) focusInput();
  });

  const list = poll(load);
})();
