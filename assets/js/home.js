/* / — location picker: live counts per location + mark the location last used on this device */
(function () {
  'use strict';
  const { api, esc, poll, store } = App;

  // The page this device opened last (saved by common.js on every station page).
  // A card can hold several pages (Picking Yard: Leak Test + OP1 requests).
  const last = store.get('lastRoute', '');
  document.querySelectorAll('.loc[data-routes]').forEach((card) => {
    card.classList.toggle('is-last', card.dataset.routes.split(' ').includes(last));
  });
  document.querySelectorAll('.loc-btn[data-route]').forEach((b) => b.classList.toggle('is-last', b.dataset.route === last));

  async function load() {
    const res = await api('overview.php');
    Object.entries(res.data.stations).forEach(([route, [n, what]]) => {
      document.querySelectorAll('[data-count="' + route + '"]').forEach((el) => {
        el.innerHTML = '<b>' + esc(n) + '</b> ' + esc(what);
        el.classList.toggle('is-zero', n === 0);
        // something to do at this station right now (not for the "N today" counters)
        el.classList.toggle('is-hot', n > 0 && what !== 'today' && what !== 'actions today');
      });
    });
  }

  // ---------- header admin switch: "Leak Test needs OP1 scan first" ----------
  // Locked until a PIN is typed; after every click (OK or wrong PIN) the PIN is cleared and the switch locks again.
  const SETTING = 'leak_requires_op1';
  const pin = document.getElementById('hdr-pin');
  const sw = document.getElementById('hdr-switch');
  let saving = false;

  function showSwitch(on) {
    sw.setAttribute('aria-checked', String(on));
    sw.querySelector('.hdr-switch-text').textContent = on ? 'ON' : 'OFF';
  }
  function lock() {
    pin.value = '';
    sw.disabled = true;
  }
  async function loadSwitch() {
    if (saving) return;
    const s = (await api('settings.php')).data.settings.find((x) => x.name === SETTING);
    if (s) {
      showSwitch(s.on);
      sw.title = (s.on ? 'ON: Leak Test only accepts S/Ns already scanned at OP1' : 'OFF: Leak Test and OP1 scan independently') +
        (s.updated ? ' · changed ' + s.updated + (s.updated_by ? ' by ' + s.updated_by : '') : '');
    }
  }

  if (sw) {
    pin.addEventListener('input', () => { sw.disabled = pin.value.trim() === ''; });
    document.getElementById('hdr-admin').addEventListener('submit', (e) => { e.preventDefault(); if (!sw.disabled) sw.click(); });
    sw.addEventListener('click', async () => {
      const code = pin.value.trim();
      if (!code || saving) return;
      const on = sw.getAttribute('aria-checked') !== 'true';
      saving = true;
      sw.disabled = true;
      try {
        const res = await api('settings.php', { data: { name: SETTING, value: on ? '1' : '0', pin: code } });
        const s = res.data.settings.find((x) => x.name === SETTING);
        showSwitch(s ? s.on : on);
        App.successPop(on ? 'Switched ON' : 'Switched OFF', res.message);
      } catch (err) {
        App.toast(err.message);
      } finally {
        saving = false;
        lock();   // the PIN is needed again for the next change
      }
    });
  }

  poll(async () => { await load(); if (sw) await loadSwitch(); });
})();
