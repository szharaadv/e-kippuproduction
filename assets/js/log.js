/* /log — activity log (read-only) */
(function () {
  'use strict';
  const { api, esc, poll, tiles } = App;

  const $ = (id) => document.getElementById(id);
  const LOCATIONS = {
    leak: 'Leak Test', op1: 'OP1', fab: 'Fabrikasi', 'picking-yard': 'Picking Yard',
    moriawase: 'Moriawase Packing', 'sub-assy': 'Sub Assy', packing: 'Packing', fabrikasi: 'Fabrikasi (receive)',
    admin: 'Admin',
  };
  const ACTIONS = { scan: 'Scan', create: 'Request', prepare: 'Prepare', send: 'Send', receive: 'Receive', confirm: 'Confirm', setting: 'Setting' };

  // Filters live in the URL so a supervisor can share a link to a specific view
  const qs = new URLSearchParams(location.search);
  const today = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
  $('f-date').value = qs.get('date') || today;
  $('f-location').value = LOCATIONS[qs.get('location')] ? qs.get('location') : 'all';
  $('f-q').value = qs.get('q') || '';
  let result = ['ok', 'rejected'].includes(qs.get('result')) ? qs.get('result') : 'all';

  function params() {
    return { date: $('f-date').value, location: $('f-location').value, q: $('f-q').value.trim(), result };
  }

  function syncUrl() {
    const p = params();
    const u = new URLSearchParams();
    if (p.date !== today) u.set('date', p.date);
    if (p.location !== 'all') u.set('location', p.location);
    if (p.q) u.set('q', p.q);
    if (p.result !== 'all') u.set('result', p.result);
    history.replaceState(null, '', location.pathname + (u.toString() ? '?' + u : ''));
  }

  function rowHtml(l) {
    const part = l.serial_no
      ? (l.sebango ? '<span class="r-sebango">' + esc(l.sebango) + '</span> ' : '<span class="mono">' + esc(l.item_code) + '</span> ') +
        '<span class="mono">' + esc(l.serial_no) + '</span>'
      : (l.barcode ? '<span class="mono muted">' + esc(l.barcode) + '</span>' : '<span class="muted">–</span>');
    const res = l.result === 'ok'
      ? '<span class="pill"><span class="dot dot-ok"></span>OK</span>'
      : '<span class="pill rejected"><span class="dot"></span>Rejected</span>';
    return (
      '<tr class="' + (l.result === 'rejected' ? 'is-rejected' : '') + '">' +
        '<td class="mono">' + esc(l.time) + '</td>' +
        '<td>' + esc(LOCATIONS[l.location] || l.location) + '</td>' +
        '<td>' + esc(ACTIONS[l.action] || l.action) + '</td>' +
        '<td>' + res + '</td>' +
        '<td class="nowrap">' + part + '</td>' +
        '<td class="msg">' + esc(l.message || '') + '</td>' +
        '<td class="muted">' + esc(l.operator || '–') + '</td>' +
      '</tr>'
    );
  }

  async function load() {
    const res = await api('logs.php', { query: params() });
    const d = res.data;
    tiles($('tiles'), [
      { label: 'Total', value: d.summary.total, tone: 'idle', icon: 'list' },
      { label: 'OK', value: d.summary.ok, tone: 'ok', icon: 'check' },
      { label: 'Rejected', value: d.summary.rejected, tone: 'error', icon: 'x' },
    ]);
    $('rows').innerHTML = d.rows.map(rowHtml).join('');
    $('empty').hidden = d.rows.length > 0;
    $('more').hidden = !d.more;
  }

  function setResult(r) {
    result = r;
    document.querySelectorAll('#result button').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.result === r)));
  }

  let typing = null;
  function changed() { syncUrl(); list.refresh(); }
  $('filters').addEventListener('submit', (e) => { e.preventDefault(); changed(); });
  $('f-date').addEventListener('change', changed);
  $('f-location').addEventListener('change', changed);
  $('f-q').addEventListener('input', () => { clearTimeout(typing); typing = setTimeout(changed, 300); });
  $('result').addEventListener('click', (e) => {
    const b = e.target.closest('button[data-result]');
    if (b) { setResult(b.dataset.result); changed(); }
  });

  setResult(result);
  // Reloads within ~1 s of any new activity (only matters when viewing today)
  const list = poll(load);
})();
