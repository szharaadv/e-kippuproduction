<?php
declare(strict_types=1);

/**
 * /bom — Master BOM: fill in what the Excel import left empty (api/bom.php).
 *   By part:  Locator Moriawase, one per parts code — saved for every model that uses the part
 *   By model: qty per model, add or remove a part
 * Opens only after the admin PIN; the server checks it on every call. No PIN yet → the gate sets it, once (api/admin_pin.php).
 */

require __DIR__ . '/_layout.php';

page_start('Master BOM', [['Picking list per model — fill in empty Locator Moriawase and qty', false]], 'neutral');
?>

<main class="wrap page-main stack bom" id="bom">
  <form class="card bom-gate" id="gate" autocomplete="off" hidden>
    <span class="bom-gate-icon" aria-hidden="true"><svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg></span>
    <h2 id="gate-title">Master BOM is locked</h2>
    <p id="gate-text">Enter the admin PIN to open it.</p>
    <input type="password" id="gate-pin" inputmode="numeric" placeholder="PIN" autocomplete="new-password" aria-label="Admin PIN">
    <input type="password" id="gate-pin2" inputmode="numeric" placeholder="Type it again" autocomplete="new-password" aria-label="Type the PIN again" hidden>
    <p class="bom-gate-err" id="gate-err" role="alert"></p>
    <button class="btn btn-primary" type="submit" id="gate-btn">Open</button>
  </form>

  <div class="stack" id="content" hidden>
  <form class="card log-filters bom-filters" id="filters" autocomplete="off">
    <div class="lf">
      <span>View</span>
      <div class="chips lg" role="group" aria-label="View" id="view">
        <button type="button" data-view="parts" aria-pressed="true">By part</button>
        <button type="button" data-view="model" aria-pressed="false">By model</button>
      </div>
    </div>
    <label class="lf" id="model-field" hidden>
      <span>Model</span>
      <select id="f-model"><option value="">Choose a model…</option></select>
    </label>
    <label class="lf grow">
      <span>Search parts code, description or locator</span>
      <input type="search" id="f-q" placeholder="e.g. 105206 or LABEL" spellcheck="false">
    </label>
    <div class="lf">
      <span>Show</span>
      <div class="chips lg" role="group" aria-label="Show" id="show">
        <button type="button" data-show="empty" aria-pressed="true">Empty only</button>
        <button type="button" data-show="all" aria-pressed="false">All</button>
      </div>
    </div>
  </form>

  <div class="tiles n3" id="tiles"></div>

  <div class="panel log-panel">
    <p class="bom-note" id="note"></p>
    <table class="log-table bom-table">
      <thead id="head"></thead>
      <tbody id="rows"></tbody>
    </table>
    <p class="board-empty log-empty" id="empty" hidden></p>
  </div>

  <form class="card bom-add" id="add" autocomplete="off" hidden>
    <h2>Add a part to <span class="mono" id="add-model"></span></h2>
    <div class="bom-add-grid">
      <label class="lf"><span>Parts Code *</span><input name="parts_code" required spellcheck="false"></label>
      <label class="lf grow"><span>Description *</span><input name="description" required></label>
      <label class="lf"><span>Qty *</span><input name="qty" inputmode="numeric" required></label>
      <label class="lf"><span>Locator Moriawase</span><input name="locator_mp" placeholder="P04-R28/U3/T1/B" spellcheck="false"></label>
      <label class="lf"><span>Locator</span><input name="locator" placeholder="SY1-FA-41" spellcheck="false"></label>
      <label class="lf"><span>PIC</span><input name="pic"></label>
      <label class="lf"><span>OP Assy</span><input name="op_assy"></label>
      <button class="btn btn-primary" type="submit">Add part</button>
    </div>
  </form>
  </div>
</main>

<?php page_end(['assets/js/bom.js']); ?>
