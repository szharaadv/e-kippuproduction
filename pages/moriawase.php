<?php
declare(strict_types=1);

/** /moriawase — Moriawase Packing: receive Leak Test parts from Picking Yard (SPEC §5) */

require __DIR__ . '/_layout.php';

page_start('Moriawase Packing', [['Leak Test · Picking Yard · Fabrikasi', false], ['Moriawase Packing', true], ['Packing · Fabrikasi', false]], 'mp');
?>

<main class="wrap page-main stack">
  <div class="toolbar">
    <div class="tiles n2" id="tiles" aria-label="Status"></div>
    <div class="toolbar-right">
      <!-- Which requests to show: all, only Leak Test, only Fabrikasi -->
      <div class="src-filter" role="group" aria-label="Show requests from" id="src-filter">
        <button type="button" data-src="all" aria-pressed="true">All <span class="n">0</span></button>
        <button type="button" data-src="leak" aria-pressed="false"><span class="sw"></span>Leak Test <span class="n">0</span></button>
        <button type="button" data-src="fab" aria-pressed="false"><span class="sw"></span>Fabrikasi <span class="n">0</span></button>
      </div>
      <!-- Multiple select: send up to 8 ready cards with one button -->
      <button type="button" class="btn btn-secondary select-toggle" id="select-toggle" aria-pressed="false" hidden>Select multiple</button>
    </div>
  </div>

  <!-- Sent tab only: find a part by S/N, model or Sebango -->
  <label class="list-search" id="sent-search" hidden>
    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
    <span class="sr-only">Search sent parts</span>
    <input type="search" id="sent-q" placeholder="Search sent parts by S/N, model or Sebango…" autocomplete="off" spellcheck="false">
  </label>

  <div class="mlist" id="list"></div>
  <p class="board-empty" id="empty" hidden>No requests from Leak Test yet.</p>
</main>

<div class="select-bar" id="select-bar" role="region" aria-label="Selected requests" hidden>
  <span class="select-count" id="select-count">0 selected</span>
  <button type="button" class="btn select-all" id="select-all">Select all ready</button>
  <button type="button" class="btn btn-light" id="select-send" disabled>Send</button>
</div>

<?php page_end(['assets/js/moriawase.js']); ?>
