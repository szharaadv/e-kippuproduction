<?php
declare(strict_types=1);

/**
 * Shared screen for Sub Assy and Packing: scan to confirm receipt + list of deliveries (SPEC §5).
 * Include-only. The lock rules themselves are enforced in api/confirm.php.
 */

require __DIR__ . '/_layout.php';

const LOCK_ICON = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"></rect><path d="M8 11V8a4 4 0 0 1 8 0v3"></path></svg>';

/**
 * @param string $dest  'sub-assy' | 'packing' | 'fabrikasi'
 */
function render_receive(string $dest): void
{
    $cfg = [
        'sub-assy' => [
            'title' => 'Sub Assy',
            'from'  => 'Picking Yard',
            'flow'  => [['OP1', false], ['Picking Yard', false], ['Sub Assy', true]],
        ],
        'packing' => [
            'title' => 'Packing',
            'from'  => 'Moriawase Packing',
            'flow'  => [['Leak Test', false], ['Picking Yard', false], ['Moriawase Packing', false], ['Packing', true]],
        ],
        'fabrikasi' => [
            'title' => 'Fabrikasi · Receive',
            'from'  => 'Moriawase Packing',
            'flow'  => [['Fabrikasi', false], ['Moriawase Packing', false], ['Fabrikasi (receive)', true]],
        ],
    ][$dest];

    // Header colour = the line this receive screen belongs to
    page_start($cfg['title'], $cfg['flow'], ['sub-assy' => 'op1', 'packing' => 'leak', 'fabrikasi' => 'fab'][$dest]);
    ?>

<main class="wrap page-main stack" id="receive" data-dest="<?= e($dest) ?>" data-from="<?= e($cfg['from']) ?>">
  <div class="card scan-box compact">
    <div class="scan-box-head">
      <label for="scan-input">Scan Assembly Card to confirm</label>
      <span>Model + S/N are checked: can only be confirmed once sent by <?= e($cfg['from']) ?></span>
    </div>
    <?php scanner_chip() ?>
    <form class="scan-row" id="scan-form" autocomplete="off">
      <div class="scan-field">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><path d="M3 7V4h3M21 7V4h-3M3 17v3h3M21 17v3h-3M7 8v8M10 8v8M13 8v8M17 8v8"></path></svg>
        <input id="scan-input" type="text" placeholder="Scan barcode…" autofocus spellcheck="false" autocapitalize="characters" enterkeyhint="done">
      </div>
      <button type="submit" class="btn btn-primary" id="scan-btn">Confirm</button>
    </form>
    <p class="lock-error" id="scan-error" role="alert" hidden><?= LOCK_ICON ?><span></span></p>
  </div>

  <div class="tiles n2" id="tiles" aria-label="Status"></div>

  <div class="mlist" id="list"></div>
  <p class="board-empty" id="empty" hidden>No deliveries yet.</p>
</main>

<?php
    page_end(['assets/js/receive.js']);
}
