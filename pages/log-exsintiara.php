<?php
declare(strict_types=1);

/** /log — read-only activity log for supervisors (request_logs) */

require __DIR__ . '/_layout.php';

page_start('Activity Log', [['Every scan, send, receive and confirm — including rejected ones', false]], 'neutral');
?>

<main class="wrap page-main stack">
  <form class="card log-filters" id="filters" autocomplete="off">
    <label class="lf">
      <span>Date</span>
      <input type="date" name="date" id="f-date" required>
    </label>
    <label class="lf">
      <span>Location</span>
      <select name="location" id="f-location">
        <option value="all">All locations</option>
        <option value="leak">Leak Test</option>
        <option value="op1">OP1</option>
        <option value="picking-yard">Picking Yard</option>
        <option value="moriawase">Moriawase Packing</option>
        <option value="sub-assy">Sub Assy</option>
        <option value="packing">Packing</option>
        <option value="fab">Fabrikasi</option>
        <option value="fabrikasi">Fabrikasi (receive)</option>
        <option value="admin">Admin</option>
      </select>
    </label>
    <label class="lf grow">
      <span>Search S/N, barcode or message</span>
      <input type="search" name="q" id="f-q" placeholder="e.g. G1422G" spellcheck="false">
    </label>
  </form>

  <div class="toolbar">
    <div class="tiles n3" id="tiles"></div>
    <div class="chips lg" role="group" aria-label="Filter result" id="result">
      <button type="button" data-result="all" aria-pressed="true">All</button>
      <button type="button" data-result="ok" aria-pressed="false">OK</button>
      <button type="button" data-result="rejected" aria-pressed="false">Rejected</button>
    </div>
  </div>

  <div class="panel log-panel">
    <table class="log-table">
      <thead>
        <tr><th>Time</th><th>Location</th><th>Action</th><th>Result</th><th>Part</th><th>Message</th><th>Operator</th></tr>
      </thead>
      <tbody id="rows"></tbody>
    </table>
    <p class="board-empty log-empty" id="empty" hidden>No activity for this filter.</p>
    <p class="log-more" id="more" hidden>Showing the latest 500 entries. Narrow the filter to see older ones.</p>
  </div>
</main>

<?php page_end(['assets/js/log.js']); ?>
