/* /tv/rack — 43" screen in the rack area: the engine being prepared and the parts still to pick
   in racks 27, 28 and 29. Read-only, no interaction (docs/tv-screens.md §2). */
(function () {
  'use strict';
  const { esc } = App;
  const { fitStage, fitText, fitBig, fillRolling, startClock, pollTv, mmss } = Tv;

  const $ = (id) => document.getElementById(id);

  const POLL_MS = 2000;
  const ROLL_S  = 3;        // seconds per row when a rack holds more parts than its box shows

  fitStage($('stage'));
  startClock($('date'), $('clock'));

  // ---------- Preparing Time ----------
  // The server sends how many seconds are left; the screen counts down on its own between polls,
  // so the number moves every second instead of jumping every two.
  let timer = null;         // { seconds, warn, at }

  function paintTimer() {
    const box = $('timer');
    if (!timer) {
      box.dataset.status = 'none';
      $('timer-value').textContent = '–';
      return;
    }
    const left = timer.seconds - Math.round((Date.now() - timer.at) / 1000);
    box.dataset.status = left <= 0 ? 'late' : (left <= timer.warn ? 'warning' : 'normal');
    $('timer-value').textContent = mmss(left);
  }
  setInterval(paintTimer, 1000);

  // ---------- rack boxes ----------

  const rowHtml = (it) =>
    '<div class="rack-row">' +
      '<span class="rc-loc">' + esc(it.loc) + '</span>' +
      '<span class="rc-no' + (it.partNo.length > 12 ? ' is-long' : '') + '">' + esc(it.partNo) + '</span>' +
      '<span class="rc-name">' + esc(it.partName) + '</span>' +
      '<span class="rc-qty">' + (it.qty == null ? '?' : it.qty) + '</span>' +
    '</div>';

  // How many rows fit is measured, not counted: the box is a different height in every window
  // shape, so fillRolling fills it and starts the roll only when the parts really overflow.
  function fillBody(box, items) {
    fillRolling(box, items.map(rowHtml), 'rack-rows', ROLL_S, '<div class="rack-none">—</div>');
  }

  const rackHtml = (r) =>
    '<section class="rack" data-rack="' + esc(r.no) + '">' +
      '<h2 class="rack-title">RAK ' + esc(r.no) + '</h2>' +
      '<div class="rack-cols"><span>Lokasi</span><span>Part Number</span><span>Part Name</span><span>Qty</span></div>' +
      '<div class="rack-body"></div>' +
    '</section>';

  // Redraw a rack only when its parts really changed: re-rendering would restart the rolling
  // animation. The box's height counts as a change — resizing the window changes how many fit.
  const drawn = {};
  let last = null;

  /** Header text follows the height of the header, which is a share of the window */
  function sizeHeader() {
    const h = $('timer').clientHeight || 190;
    fitText($('title'), Math.max(22, Math.min(68, Math.round(h * 0.38))), 18);
    fitBig($('timer-value'), h, 0.56, 104, 28);
    $('timer').querySelector('.tvh-timer-label').style.fontSize =
      Math.max(12, Math.min(30, Math.round(h * 0.17))) + 'px';
    const cell = $('model').parentElement.clientHeight || 190;
    fitText($('model'), Math.max(24, Math.min(64, Math.round(cell * 0.36))), 20);
    fitText($('serial'), Math.max(16, Math.min(36, Math.round(cell * 0.2))), 14);
  }

  function render(d) {
    last = d;
    $('demo').hidden = !d.demo;

    const e = d.engine;
    $('model').textContent  = e ? e.model : '–';
    $('serial').textContent = e ? e.serial : '';
    sizeHeader();   // TF85MLY stays big, TF105WL-PRFMTH2 shrinks to fit

    timer = d.timer ? { seconds: d.timer.seconds, warn: d.timer.warn, at: Date.now() } : null;
    paintTimer();

    const wrap = $('racks');
    if (!e) {
      // No picker has opened an engine at /leaktest/py, so there is nothing to lay out yet.
      // Say which of the two it is: no request at all, or requests waiting for someone to start.
      const n = d.waiting || 0;
      const text = n
        ? 'BELUM DIKERJAKAN<small>' + n + ' engine menunggu, picker belum memilih</small>'
        : 'BELUM ADA REQUEST';
      if (wrap.dataset.state !== 'idle:' + n) {
        wrap.dataset.state = 'idle:' + n;
        wrap.innerHTML = '<div class="rack-idle">' + text + '</div>';
        Object.keys(drawn).forEach((k) => delete drawn[k]);
      }
      return;
    }

    if (wrap.dataset.state !== 'racks') {
      wrap.dataset.state = 'racks';
      wrap.innerHTML = d.racks.map(rackHtml).join('');
      Object.keys(drawn).forEach((k) => delete drawn[k]);
    }

    d.racks.forEach((r) => {
      const box = wrap.querySelector('[data-rack="' + r.no + '"] .rack-body');
      if (!box) return;
      const sig = JSON.stringify(r.items) + '@' + box.clientHeight;
      if (drawn[r.no] === sig) return;
      drawn[r.no] = sig;
      fillBody(box, r.items);
    });
  }

  // The window changed shape: lay the same data out again, so the header text and the number of
  // rows a rack box shows follow the new size instead of waiting for the next poll.
  window.addEventListener('tv:fit', () => { if (last) render(last); });

  /**
   * Noto Sans arrives after the first paint, and the shrink-to-fit passes above measure text: a
   * cell that fitted in the fallback font can come up one character short once the real one lands.
   * So when the fonts are in, forget what was drawn and lay the same data out again.
   */
  if (document.fonts && document.fonts.ready) {
    document.fonts.ready.then(() => {
      Object.keys(drawn).forEach((k) => delete drawn[k]);
      if (last) render(last);
    });
  }

  pollTv('rack', POLL_MS, render);
})();
