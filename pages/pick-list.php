<?php
declare(strict_types=1);

/**
 * Picking list of one Leak Test request (SPEC §5):
 *   /leaktest/py/pick?id=…       → Picking Yard: tick every part, then Confirm Send
 *   /moriawase-pack/parts?id=…   → Moriawase Packing: same list, read-only, to check what arrives
 * ?from=py|mp comes from the rewrite. The rules are enforced by api/pick.php and api/py_send.php.
 */

require __DIR__ . '/_layout.php';

$mp = ($_GET['from'] ?? '') === 'mp';
$back = $mp ? 'moriawase-pack' : 'leaktest/py';

page_start(
    $mp ? 'Parts List' : 'Picking List',
    [['Leak Test', false], ['Picking Yard', !$mp], ['Moriawase Packing', $mp], ['Packing', false]],
    $mp ? 'mp' : 'leak',
    $back
);
?>

<main class="wrap page-main stack" id="pick"
      data-id="<?= e((int)($_GET['id'] ?? 0)) ?>" data-back="<?= e($APP_BASE . '/' . $back) ?>" data-readonly="<?= $mp ? '1' : '0' ?>">
  <section class="card pick-head" id="head" hidden></section>
  <div class="rack-nav" id="rack-nav" hidden></div>
  <!-- only this part scrolls; everything above and the buttons below stay in place -->
  <div class="pick-scroll" id="scroll" tabindex="-1">
    <div id="parts"></div>
    <p class="board-empty" id="empty" hidden></p>
  </div>
  <div class="pick-bar">
    <a class="btn btn-secondary" href="<?= e($APP_BASE . '/' . $back) ?>">Back</a>
    <button type="button" class="btn btn-primary" id="confirm" hidden disabled>Confirm Send</button>
  </div>
</main>

<?php page_end(['assets/js/pick-list.js']); ?>
