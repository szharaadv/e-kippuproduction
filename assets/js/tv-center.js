/* /tv/center — 32" monitor in the middle of the area: how far each rack is with the engine being
   prepared, what is still queued, and what went out today. Read-only (docs/tv-screens.md §3). */
(function () {
  'use strict';
  const { esc } = App;
  const { fitStage, fitText, fitBig, fillRolling, startClock, pollTv } = Tv;

  const $ = (id) => document.getElementById(id);

  const POLL_MS = 2000;
  const ROLL_S  = 4;        // seconds per row when a list is longer than the panel it is in

  const STATE = { ok: 'OK', proses: 'PROSES', belum: 'BELUM', kosong: '–' };

  fitStage($('stage'));
  startClock($('date'), $('clock'));

  // ---------- the three racks ----------

  // The big number is what is STILL TO PICK in this rack (revisi 23 Des 2026): it counts down with
  // every tick on the tablet, so from across the area the card answers "how much is left in there".
  // What it started from stays underneath, and the footer keeps the part count and the status.
  const rackHtml = (r) =>
    '<section class="crack crack-' + esc(r.status) + '">' +
      '<h2 class="crack-title">RAK ' + esc(r.no) + '</h2>' +
      '<div class="crack-left">' +
        (r.parts
          ? '<span class="crack-left-label">Sisa harus di-pick</span>' +
            '<span class="crack-pcs' + (r.left ? '' : ' is-done') + '">' + r.left + '<small>pcs</small></span>' +
            '<span class="crack-from">dari ' + r.pcs + ' pcs</span>'
          : '<span class="crack-pcs crack-pcs-none">&ndash;</span>') +
      '</div>' +
      '<div class="crack-foot">' +
        '<span class="crack-taken">' +
          (r.parts ? 'Diambil ' + r.picked + '/' + r.parts + ' part' : 'Tidak dipakai') +
        '</span>' +
        '<span class="crack-state" data-state="' + esc(r.status) + '">' + STATE[r.status] + '</span>' +
      '</div>' +
    '</section>';

  // ---------- the three lists ----------

  // Engines requested and still waiting for the rack area, the one waiting longest first. One that
  // has been waiting since an earlier day carries its date under the hour, in amber.
  const queueRow = (q, i) =>
    '<div class="tvl-row' + (q.day ? ' is-old' : '') + '">' +
      '<span class="tvl-no">' + (i + 1) + '</span>' +
      '<span class="tvl-model">' + esc(q.model) + '</span>' +
      '<span class="tvl-serial">' + esc(q.serial) + '</span>' +
      '<span class="tvl-time">' + esc(q.time) +
        (q.day ? '<small>' + esc(q.day) + '</small>' : '') +
      '</span>' +
    '</div>';

  // A time the engine has not reached yet is a dash, not a gap: an empty cell on a TV reads as a
  // screen that is broken, a dash reads as "not there yet". A time from a day other than the day
  // the engine was sent carries that date, so "06:30" cannot be read as the same afternoon.
  const gotCell = (t, day) =>
    '<span class="tvl-got' + (t ? '' : ' is-waiting') + '">' +
      (t ? esc(t) + (day ? '<small>' + esc(day) + '</small>' : '') : '\u2013') +
    '</span>';

  // One engine's journey after it left the rack area. The same row serves both shipment cards:
  // which card it sits in is what says whether every station has taken it in. A shipment that went
  // out on an earlier day and is still waiting carries its date next to the hour, in the colour
  // used for a number that wants attention — a row with no date is from today.
  const sentRow = (s, i) =>
    '<div class="tvl-row' + (s.sentDay ? ' is-old' : '') + '">' +
      '<span class="tvl-no">' + (i + 1) + '</span>' +
      '<span class="tvl-model">' + esc(s.model) + '</span>' +
      '<span class="tvl-serial">' + esc(s.serial) + '</span>' +
      '<span class="tvl-sent-at">' + esc(s.sentAt) +
        (s.sentDay ? '<small>' + esc(s.sentDay) + '</small>' : '') +
      '</span>' +
      gotCell(s.moriawase, s.moriawaseDay) +
      gotCell(s.packing, s.packingDay) +
    '</div>';

  // ---------- render ----------
  // Redraw only what changed: re-rendering a rolling list would snap it back to the top.
  // The height of the panel is part of what "changed" means now — the window can be resized, and
  // a list that fitted in the old height may have to roll in the new one.
  const drawn = {};

  function paintList(key, box, rows, empty) {
    const sig = rows.join('') + '@' + box.clientHeight;
    if (drawn[key] === sig) return;
    drawn[key] = sig;
    fillRolling(box, rows, 'tvl-rows tvl-roll', ROLL_S, '<p class="tvl-empty">' + empty + '</p>');
  }

  /**
   * Model and serial never get cut off: they shrink until they fit their column. The starting size
   * is whatever the stylesheet gives the row at this panel width (the inline size is cleared first,
   * or each pass would shrink from the previous pass's result).
   */
  function fitCells(el) {
    if (!el) return;
    el.querySelectorAll('.tvl-model, .tvl-serial, .tvl-sent-at, .tvl-got, .tvl-time').forEach((x) => {
      x.style.fontSize = '';
      const max = parseFloat(getComputedStyle(x).fontSize) || 20;
      fitText(x, max, Math.max(9, Math.round(max * 0.55)));
    });
  }

  /**
   * The same for the column headings of the two shipment cards. Six columns in half the width of
   * the area means "Moriawase" is the widest thing in its column, wider than the times under it,
   * so the heading decides the size and a station name must never be cut to "Moriaw...".
   */
  function fitHeads() {
    document.querySelectorAll('.tvl-sent .tvl-cols > span').forEach((x) => {
      x.style.fontSize = '';
      const max = parseFloat(getComputedStyle(x).fontSize) || 17;
      fitText(x, max, Math.max(8, Math.round(max * 0.55)));
    });
  }

  function put(key, html, el) {
    if (drawn[key] === html) return;
    drawn[key] = html;
    el.innerHTML = html;
    return true;
  }

  /** The number of pcs left is the biggest thing on a rack card, so it follows the card's height */
  function sizeRacks() {
    document.querySelectorAll('.crack-pcs:not(.crack-pcs-none)').forEach((el) => {
      fitBig(el, el.parentElement.clientHeight, 0.5, 72, 26);
    });
  }

  let last = null;

  function render(d) {
    last = d;
    $('demo').hidden = !d.demo;
    fitText($('title'), 46, 18);   // the header is narrower in a tall window than on a 32" TV
    fitHeads();                    // both shipment cards, before anything is measured under them

    // The racks only mean something once a picker has opened an engine at /leaktest/py.
    // Until then the left side says why it is quiet: nothing requested, or nobody started yet.
    const working = !!d.engine;
    $('work').hidden = !working;
    $('idle').hidden = working;
    if (!working) {
      const n = d.queue.length;
      $('idle-title').textContent = n ? 'BELUM DIKERJAKAN' : 'TIDAK ADA PERMINTAAN';
      $('idle-note').textContent  = n
        ? n + ' engine menunggu, picker belum memilih'
        : 'Menunggu request dari packing';
    }

    if (working) {
      const e = d.engine || { model: '–', serial: '' };
      $('engine-model').textContent  = e.model;
      $('engine-serial').textContent = e.serial;
      fitText($('engine-model'), 52, 30);    // TF85MLY stays big, TF105WL-PRFMTH2 shrinks to fit
      fitText($('engine-serial'), 34, 22);
      put('racks', d.racks.map(rackHtml).join(''), $('racks'));
      sizeRacks();   // every time: the cards keep their markup when the window is resized
    }

    $('queue-panel').dataset.state = d.queue.length ? 'has' : 'empty';   // yellow header vs grey
    $('queue-count').textContent = d.queue.length + ' unit';
    paintList('queue', $('queue-body'), d.queue.map(queueRow), 'Tidak ada antrian');

    // Left card: everything still waiting to be taken in, from any day — it is a list of work,
    // not a list of today. Right card: what went all the way through today.
    $('sent-count').textContent = d.sentCount + ' unit outstanding';
    paintList('sent', $('sent-body'), d.sentToday.map(sentRow), 'Semua sudah diterima');

    $('done-count').textContent = d.doneCount + ' unit hari ini';
    paintList('done', $('done-body'), d.doneToday.map(sentRow), 'Belum ada yang selesai');

    // Every poll, not only when a list changed: the first pass can measure the fallback font and
    // come up short once Noto Sans lands, so each tick checks the cells again and the screens put
    // themselves right within two seconds instead of leaving a model cut to "TF75M...".
    ['queue-body', 'sent-body', 'done-body'].forEach((id) => fitCells($(id)));
  }

  // The window changed shape: lay the same data out again, so the text and the number of rows
  // that fit follow the new size instead of waiting for the next poll.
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

  pollTv('center', POLL_MS, render);
})();
