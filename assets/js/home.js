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

  poll(load);
})();
