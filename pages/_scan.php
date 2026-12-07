<?php
declare(strict_types=1);

/**
 * Shared scan screen for one fixed station: /leaktest or /op1 (SPEC §5).
 * Include-only. Each tablet opens its own URL, so there is no station selector.
 * A successful scan sends the request immediately (no Send button).
 */

require __DIR__ . '/_layout.php';

/**
 * @param string $station  'leak' | 'op1' | 'fab'
 */
function render_scan(string $station): void
{
    $cfg = [
        'leak' => [
            'title'  => 'Leak Test',
            'flow'   => [['Leak Test', true], ['Picking Yard + Moriawase Packing', false], ['Packing', false]],
            'sendTo' => 'Picking Yard & Moriawase Packing',
        ],
        'op1' => [
            'title'  => 'OP1',
            'flow'   => [['OP1', true], ['Picking Yard', false], ['Sub Assy', false]],
            'sendTo' => 'Picking Yard',
        ],
        // Fabrikasi uses one scan field for both: 1st scan = request, next scan (after Moriawase sent) = received
        'fab' => [
            'title'  => 'Fabrikasi',
            'flow'   => [['Fabrikasi (request)', true], ['Moriawase Packing', false], ['Fabrikasi (receive)', true]],
            'sendTo' => 'Moriawase Packing',
            'hint'   => 'YTG models only · 1st scan = request to Moriawase · scan again when parts arrive = received',
        ],
    ][$station];
    $hint = $cfg['hint'] ?? 'Sent automatically to ' . $cfg['sendTo'];

    page_start($cfg['title'], $cfg['flow'], $station);
    ?>

<main class="wrap page-main stack" id="scan" data-station="<?= e($station) ?>">
  <div class="scan-top">
    <div class="card scan-box">
      <div class="scan-box-head">
        <label for="scan-input">Scan Assembly Card</label>
        <span><?= e($hint) ?></span>
      </div>
      <!-- Bluetooth scanner status: worked out from how fast the barcode characters arrive (see scan.js) -->
      <div class="scanner-chip" id="scanner-chip" data-state="idle" role="status" aria-live="polite">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 7l10 10-5 5V2l5 5L7 17"/></svg>
        <span class="scanner-text">Scanner: scan a card to test</span>
      </div>
      <!-- Order lock switched on by admin (/admin): only S/Ns already scanned at the previous station -->
      <div class="rule-chip" id="rule-chip" hidden>
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
        <span class="rule-text"></span>
      </div>
      <form class="scan-row" id="scan-form" autocomplete="off">
        <div class="scan-field">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#6E6E76" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><path d="M3 7V4h3M21 7V4h-3M3 17v3h3M21 17v3h-3M7 8v8M10 8v8M13 8v8M17 8v8"></path></svg>
          <input id="scan-input" type="text" placeholder="Scan barcode…" autofocus spellcheck="false" autocapitalize="characters" enterkeyhint="send">
        </div>
        <button type="submit" class="btn btn-primary" id="scan-btn">Send</button>
      </form>
      <p class="field-error" id="scan-error" role="alert" hidden><span class="dot"></span><span></span></p>
    </div>

    <aside class="card last-card" id="last" aria-live="polite">
      <span class="kv-label" id="last-label">Last request</span>
      <div class="last-empty" id="last-empty">No scan yet. Scan the Model + S/N barcode — the request is sent right away.</div>
      <div class="last-body" id="last-body" hidden>
        <div class="last-main">
          <span class="last-item" data-f="item_code"></span>
          <span class="last-sebango" data-f="sebango"></span>
        </div>
        <dl class="last-meta">
          <div><dt>S/N</dt><dd data-f="serial_no"></dd></div>
          <div><dt>Plan</dt><dd data-f="plan_date_label"></dd></div>
          <div><dt>Time</dt><dd data-f="requested_time"></dd></div>
        </dl>
        <span class="pill" id="last-status" data-default="Sent to <?= e($cfg['sendTo']) ?> · waiting at <?= e($station === 'fab' ? 'Moriawase Packing' : 'Picking Yard') ?>"><span class="dot dot-idle"></span><span></span></span>
      </div>
    </aside>
  </div>

  <section class="panel">
    <div class="panel-head">
      <h2>Today's requests</h2>
    </div>
    <ul class="rlist" id="req-list" aria-live="polite">
      <li class="r-empty">Loading…</li>
    </ul>
  </section>
</main>

<?php
    page_end(['assets/js/scan.js']);
}
