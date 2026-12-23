/* E-Moriawase — shared bits of the two TV screens (docs/tv-screens.md):
   scale the fixed layout to the TV, the Indonesian date + running clock, and the polling loop.
   Nothing here reacts to input: the TVs are read-only. */
(function () {
  'use strict';

  const HARI  = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
  const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
                 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
  const pad = (n) => String(n).padStart(2, '0');

  /** "Selasa, 22 Desember 2026" — the TV screens are labelled in Indonesian (spec §1) */
  const dateText = (d) => HARI[d.getDay()] + ', ' + d.getDate() + ' ' + BULAN[d.getMonth()] + ' ' + d.getFullYear();

  /** "09:26:41", 24-hour, from the clock of the device showing the screen (spec §1) */
  // Hours and minutes only: a seconds digit flickering on a wall TV draws the eye away from the work.
  const clockText = (d) => pad(d.getHours()) + ':' + pad(d.getMinutes());

  /** 300 → "5:00", -32 → "-0:32" */
  function mmss(s) {
    const sign = s < 0 ? '-' : '';
    s = Math.abs(s);
    return sign + Math.floor(s / 60) + ':' + pad(s % 60);
  }

  /**
   * The page is laid out in "design pixels" and scaled to the window, so one page serves a 1366×768
   * TV, a Full HD one, and a window on a mini PC — without a second layout and without the text
   * ever being measured in CSS pixels the TV does not have.
   *
   * The stage is NOT a fixed 16:9 box (changed Des 2026). Several windows are tiled on one TV now,
   * so a window can be tall, square or very wide; a fixed box would answer that with black bars and
   * a picture half the size it could be. Instead the stage TAKES THE SHAPE of the window and keeps
   * roughly the same AREA as the design (data-w × data-h) — so the amount that fits on screen stays
   * about the same whatever the shape, and the type never shrinks just because the window is tall.
   * data-shape (tall | normal | wide) lets the stylesheet rearrange the blocks for extreme shapes.
   *
   * Beyond the clamp a window is more slot than screen, and letterboxing it is the honest answer:
   * stretching the layout further would leave a column too narrow to read a part number in.
   */
  const SHAPE_MIN = 0.5;    // taller than 1:2  — letterboxed left and right
  const SHAPE_MAX = 3.4;    // wider than 17:5  — letterboxed top and bottom

  function fitStage(el) {
    const area = Number(el.dataset.w) * Number(el.dataset.h);

    function fit() {
      const vw = Math.max(240, window.innerWidth);
      const vh = Math.max(180, window.innerHeight);
      const aspect = Math.min(Math.max(vw / vh, SHAPE_MIN), SHAPE_MAX);
      const H = Math.round(Math.sqrt(area / aspect));
      const W = Math.round(H * aspect);
      const s = Math.min(vw / W, vh / H);

      el.style.width  = W + 'px';
      el.style.height = H + 'px';
      el.dataset.shape = aspect < 1.15 ? 'tall' : (aspect > 2.05 ? 'wide' : 'normal');
      el.style.transform = 'translate(' + ((vw - W * s) / 2) + 'px,' +
                           ((vh - H * s) / 2) + 'px) scale(' + s + ')';

      // after the browser has laid the new size out, so a listener can measure what now fits
      requestAnimationFrame(() => window.dispatchEvent(new Event('tv:fit')));
    }

    fit();
    window.addEventListener('resize', fit);
    window.addEventListener('orientationchange', fit);
  }

  /**
   * Shrinks one line of text until it fits its box. Engine models run from TF85MLY to
   * TF105WL-PRFMTH2, so a fixed size either overflows the long ones or wastes the short ones.
   */
  /**
   * One off-screen span, reused, that reports how wide a piece of text really is in a given font.
   * It lives outside .tv-stage, so it is measured in the same unscaled pixels as clientWidth.
   */
  let gauge = null;
  function textWidth(el, cs) {
    if (!gauge) {
      gauge = document.createElement('span');
      gauge.style.cssText = 'position:absolute;left:-9999px;top:0;white-space:pre;visibility:hidden';
      document.body.appendChild(gauge);
    }
    const g = gauge.style;
    g.fontFamily    = cs.fontFamily;
    g.fontSize      = cs.fontSize;
    g.fontWeight    = cs.fontWeight;
    g.fontStyle     = cs.fontStyle;
    g.letterSpacing = cs.letterSpacing;
    g.textTransform = cs.textTransform;
    // A column heading carries a <small> SECOND LINE of its own, which must not be added to the
    // width; a date tag sits on the SAME line and must be. So a block child is left out and an
    // inline one counted.
    const kid = el.firstElementChild;
    const stacked = kid && getComputedStyle(kid).display !== 'inline'
      && el.firstChild && el.firstChild.nodeType === 3;
    gauge.textContent = stacked ? el.firstChild.data : el.textContent;
    return gauge.getBoundingClientRect().width;
  }

  /**
   * Does the text need more room than the box gives it? scrollWidth alone is not enough: a cell
   * with `overflow: hidden; text-overflow: ellipsis` reports scrollWidth === clientWidth while the
   * text is being cut to a "...", and a Range over it measures the cut text, not the whole of it.
   * So the text is measured on its own, away from the box that is hiding half of it.
   */
  function tooWide(el) {
    if (el.scrollWidth > el.clientWidth) return true;
    const cs = getComputedStyle(el);
    if (cs.textOverflow !== 'ellipsis') return false;
    const room = el.clientWidth - parseFloat(cs.paddingLeft || 0) - parseFloat(cs.paddingRight || 0);
    // One pixel in hand, the other way round: the browser puts a "..." in as soon as the text is a
    // tenth of a pixel over, and the gauge and the real cell can round sub-pixels differently. A
    // serial cut to "9ZY40..." on a wall screen is worth one step down in size.
    return textWidth(el, cs) > room - 1;
  }

  function fitText(el, max, min) {
    el.style.fontSize = max + 'px';
    let size = max;
    while (size > min && tooWide(el)) {
      size -= 2;
      el.style.fontSize = size + 'px';
    }
  }

  /**
   * Font size taken from the height of the block the text sits in, then shrunk further by fitText
   * if it is still too wide. The big numbers (Preparing Time, the pcs left in a rack) have to grow
   * and shrink with their box now that the box itself changes with the window.
   */
  function fitBig(el, boxH, ratio, max, min) {
    fitText(el, Math.max(min, Math.min(max, Math.round(boxH * ratio))), min);
  }

  /**
   * Puts `rows` into `box`; if they do not all fit, renders them a second time and rolls them so
   * the list loops without a jump. How many fit is MEASURED, not counted: the panels change height
   * with the window, so a hard-coded "five rows" would be wrong on most of the shapes they get.
   */
  function fillRolling(box, rows, cls, secPerRow, emptyHtml) {
    if (!rows.length) {
      box.innerHTML = emptyHtml;
      return;
    }
    const html = rows.join('');
    box.innerHTML = '<div class="' + cls + '">' + html + '</div>';
    const inner = box.firstElementChild;
    if (inner.scrollHeight > box.clientHeight + 1) {
      inner.innerHTML = html + html;
      inner.classList.add('is-rolling');
      inner.style.setProperty('--roll', (rows.length * secPerRow) + 's');
    }
  }

  /** Date + clock, retimed to the next whole second so it never skips a beat */
  function startClock(dateEl, clockEl) {
    (function tick() {
      const d = new Date();
      if (dateEl) dateEl.textContent = dateText(d);
      if (clockEl) clockEl.textContent = clockText(d);
      setTimeout(tick, 1000 - (Date.now() % 1000) + 5);
    })();
  }

  /**
   * Reloads the screen's data every `ms`.
   * Unlike the tablets this does not use api/changes.php: ticking a part off the picking list does
   * not write to request_logs (SPEC §4 rule 2a), so the change token would not move and a part would
   * stay on the TV after the picker had taken it. The payload is small, so polling it directly is fine.
   * Shows the "TERPUTUS" chip while the server cannot be reached; never two requests at once.
   */
  function pollTv(view, ms, render) {
    const chip = document.getElementById('offline');
    const url = 'tv.php';
    let busy = false;

    async function load() {
      if (busy || document.hidden) return;
      busy = true;
      try {
        const res = await App.api(url, { query: { view: view, demo: demoFlag() }, timeout: 8000 });
        if (chip) chip.hidden = true;
        render(res.data);
      } catch (e) {
        console.warn('[tv]', e);
        if (chip) chip.hidden = false;      // keep the last picture on screen, just flag it as stale
      } finally {
        busy = false;
      }
    }

    // ?demo=1 = the dummy data of the design, ?demo=empty = the "nothing requested" screen
    function demoFlag() {
      const d = new URLSearchParams(location.search).get('demo');
      return d === '1' || d === 'empty' ? d : null;
    }

    load();
    setInterval(load, ms);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) load(); });
    window.addEventListener('online', load);
  }

  window.Tv = { dateText, clockText, mmss, fitStage, fitText, fitBig, fillRolling, startClock, pollTv, pad };
})();
