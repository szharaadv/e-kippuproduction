/* /leaktest/py and /op1/py — Picking Yard for one source station: send parts to Moriawase Packing / Sub Assy */
(function () {
  'use strict';
  const { api, esc, flash, toast, poll, when, act, isBusy, newWork, titleCount, tabTiles, newestBy } = App;
  const watchNew = newWork();

  const $ = (id) => document.getElementById(id);
  const station = $('py').dataset.station;                          // 'leak' | 'op1'
  let last = null;                                                  // last list response, re-rendered on tab change
  let today = '';

  // Waiting → Delivery (sent, on its way) → Delivered (received by Moriawase Packing / Sub Assy)
  const tabs = tabTiles($('tabs'), [
    { key: 'waiting', label: 'Waiting', tone: 'idle', icon: 'clock' },
    { key: 'delivery', label: 'Delivery', tone: 'warn', icon: 'truck' },
    { key: 'delivered', label: 'Delivered', tone: 'ok', icon: 'check' },
  ], { store: 'py.' + station + '.tab2', initial: 'waiting', onChange: () => render() });

  const PILL = {
    waiting: '<span class="pill"><span class="dot dot-idle"></span>Waiting</span>',
    delivery: '<span class="pill"><span class="dot dot-warn"></span>Delivery</span>',
    delivered: '<span class="pill"><span class="dot dot-ok"></span>Delivered</span>',
  };
  const deliveredTime = (r) => (r.station === 'leak' ? r.mp_received_time : r.dest_confirmed_time);

  function cardHtml(r) {
    let foot;
    if (r.py_stage === 'waiting' && r.station === 'leak') {
      // Leak Test: open the picking list first; Confirm Send is on that page
      foot = '<a class="btn btn-primary" href="' + esc(App.base) + '/leaktest/py/pick?id=' + r.id + '">Send to ' + esc(r.dest_label) + '</a>';
    } else if (r.py_stage === 'waiting') {
      foot = '<button type="button" class="btn btn-primary' + (isBusy(r.id) ? ' is-busy' : '') + '" data-send="' + r.id + '">Send to ' + esc(r.dest_label) + '</button>';
    } else if (r.py_stage === 'delivery') {
      foot = '<p class="note">Delivery to ' + esc(r.dest_label) + ' · sent ' + esc(r.py_sent_time) + '</p>';
    } else {
      foot = '<p class="note">Delivered to ' + esc(r.dest_label) + ' · ' + esc(deliveredTime(r)) + '</p>';
    }
    const status = PILL[r.py_stage];
    return (
      '<article class="pcard' + (r.py_stage === 'waiting' ? '' : ' is-' + r.py_stage) + '">' +
        '<div class="pcard-route"><span>' + esc(r.station_label) + ' → <b>' + esc(r.dest_label) + '</b></span>' + status + '</div>' +
        '<div class="pcard-main">' +
          '<div class="kv-big"><span class="kv-label">Item Code</span><span class="pcard-item">' + esc(r.item_code) + '</span></div>' +
          (r.sebango ? '<div class="kv-big right"><span class="kv-label">Sebango</span><span class="pcard-sebango">' + esc(r.sebango) + '</span></div>' : '') +
        '</div>' +
        '<div class="pcard-meta">' +
          '<span>S/N <span class="v">' + esc(r.serial_no) + '</span></span>' +
          (r.plan_date_label ? '<span>Plan <span class="v">' + esc(r.plan_date_label) + '</span></span>' : '') +
          '<span>Request ' + esc(when(r.requested_at, today)) + '</span>' +
        '</div>' +
        '<div class="pcard-foot">' + foot + '</div>' +
      '</article>'
    );
  }

  function render() {
    if (!last) return;
    today = last.server_time.slice(0, 10);
    tabs.counts(last.summary);

    // Waiting / Delivery: oldest first (server order). Delivered: most recently delivered first.
    let rows = last.rows.filter((r) => r.py_stage === tabs.active);
    if (tabs.active === 'delivered') rows = rows.sort(newestBy(station === 'leak' ? 'mp_received_at' : 'dest_confirmed_at'));

    $('grid').innerHTML = rows.map(cardHtml).join('');
    $('empty').textContent = {
      waiting: 'No waiting requests. Everything has been sent.',
      delivery: 'Nothing on its way right now.',
      delivered: 'Nothing delivered yet today.',
    }[tabs.active];
    $('empty').hidden = rows.length > 0;
  }

  // Only this station's requests
  async function load() {
    const res = await api('list.php', { query: { view: 'py', station } });
    const waiting = res.data.rows.filter((r) => r.py_status === 'menunggu');
    const fresh = watchNew(waiting.map((r) => r.id));
    titleCount(waiting.length);
    last = res.data;
    // New request → jump to "Waiting" straight away, even if the user is looking at Delivery / Delivered
    if (!(fresh && tabs.set('waiting'))) render();
  }

  async function send(id, btn) {
    await act(id, async () => {
      btn.classList.add('is-busy');
      try {
        const res = await api('py_send.php', { data: { id, station } });
        flash(res.message);
      } catch (e) {
        toast(e.message);
      }
      await list.refresh();
    });
  }

  $('grid').addEventListener('click', (e) => {
    const b = e.target.closest('button[data-send]');
    if (b) send(Number(b.dataset.send), b);
  });

  const list = poll(load);
})();
