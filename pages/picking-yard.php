<?php
declare(strict_types=1);

/**
 * Picking Yard, one page per source station (SPEC §5):
 *   /leaktest/py → Leak Test requests → send to Moriawase Packing
 *   /op1/py      → OP1 requests       → send to Sub Assy
 * The station comes from the rewrite (?station=leak|op1); there is no source filter.
 */

$station = $_GET['station'] ?? '';
if (!in_array($station, ['leak', 'op1'], true)) {
    http_response_code(404);
    exit('Not found. Use /leaktest/py or /op1/py.');
}

require __DIR__ . '/_layout.php';

$cfg = [
    'leak' => ['title' => 'Picking Yard (Leak Test)', 'flow' => [['Leak Test', false], ['Picking Yard', true], ['Moriawase Packing', false], ['Packing', false]]],
    'op1'  => ['title' => 'Picking Yard (OP1)',       'flow' => [['OP1', false], ['Picking Yard', true], ['Sub Assy', false]]],
][$station];

page_start($cfg['title'], $cfg['flow'], $station);
?>

<main class="wrap page-main stack" id="py" data-station="<?= e($station) ?>">
  <div class="toolbar">
    <div class="tiles n3" aria-label="Status" id="tabs"></div>
  </div>

  <div class="pgrid" id="grid"></div>
  <p class="board-empty" id="empty" hidden></p>
</main>

<?php page_end(['assets/js/picking-yard.js']); ?>
