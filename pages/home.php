<?php
declare(strict_types=1);

/**
 * / (app root) — location picker: one card per location, each location once.
 * Picking Yard serves both Leak Test and OP1 requests, so its card has a button for each.
 * Every card shows a live count (api/overview.php); the location last opened on this device is marked.
 */

require __DIR__ . '/_layout.php';

const HOME_ICONS = [
    'scan'  => '<path d="M3 7V4h3M21 7V4h-3M3 17v3h3M21 17v3h-3M7 8v8M10 8v8M13 8v8M17 8v8"/>',
    'box'   => '<path d="M21 8l-9-5-9 5 9 5 9-5z"/><path d="M3 8v8l9 5 9-5V8"/><path d="M12 13v8"/>',
    'tool'  => '<path d="M14.7 6.3a4 4 0 0 0-5.4 5.4L3.6 17.4a1.4 1.4 0 0 0 0 2l1 1a1.4 1.4 0 0 0 2 0l5.7-5.7a4 4 0 0 0 5.4-5.4l-2.5 2.5-2.4-.6-.6-2.4z"/>',
    'check' => '<circle cx="12" cy="12" r="9"/><path d="M8 12.5l2.8 2.8L16 10"/>',
    'list'  => '<path d="M8 6h13M8 12h13M8 18h13"/><circle cx="4" cy="6" r="1"/><circle cx="4" cy="12" r="1"/><circle cx="4" cy="18" r="1"/>',
    'arrow' => '<path d="M5 12h14"/><path d="M13 6l6 6-6 6"/>',
];

function home_icon(string $name, int $size = 26): string
{
    return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" '
        . 'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . HOME_ICONS[$name] . '</svg>';
}

// Locations in the order of the shop floor.
// [name, what happens there, icon, colour, links: [[route, button label]]]
// One link → the whole card is the link. Several links → one button per link (Picking Yard).
// Only the line colour is given: the soft tint behind the icon is mixed from it in app.css, so
// the same card works on a light and on a dark page.
$locations = [
    ['Leak Test',         'Scan to request parts',                  'scan',  '#C8102E', [['leaktest', '']]],
    ['Picking Yard',      'Send parts to Moriawase & Sub Assy',     'box',   '#B45309', [['leaktest/py', 'Leak Test requests'], ['op1/py', 'OP1 requests']]],
    ['Moriawase Packing', 'Prepare & send to Packing / Fabrikasi',  'tool',  '#0F766E', [['moriawase-pack', '']]],
    ['Packing',           'Scan to receive from Moriawase',         'check', '#C8102E', [['packing', '']]],
    ['OP1',               'Scan to request parts',                  'scan',  '#1D4ED8', [['op1', '']]],
    ['Sub Assy',          'Scan to receive from Picking Yard',      'check', '#1D4ED8', [['subassy', '']]],
    ['Fabrikasi',         'Scan to request & receive · YTG only',   'scan',  '#6D28D9', [['fabrikasi', '']]],
];

page_start('Choose location', [], 'neutral');
?>

<main class="wrap page-main stack home" id="home">
  <section class="home-hero">
    <div>
      <p class="home-kicker">PT Yanmar Diesel Indonesia</p>
      <h2 class="home-title">Where are you working?</h2>
      <p class="home-text">Choose your location. Each tablet keeps one location open — or install it as a full-screen app.</p>
    </div>
    <div class="home-side home-links">
      <a class="home-log" href="<?= e($APP_BASE) ?>/log">
        <?= home_icon('list') ?>
        <span><b>Activity Log</b><small data-count="log">–</small></span>
      </a>
      <a class="home-log" href="<?= e($APP_BASE) ?>/bom">
        <?= home_icon('box') ?>
        <span><b>Master BOM</b><small>Picking list per model</small></span>
      </a>
    </div>
  </section>

  <div class="loc-grid">
    <?php foreach ($locations as [$name, $what, $icon, $color, $links]): ?>
      <?php $routes = implode(' ', array_column($links, 0)); ?>
      <?php if (count($links) === 1): ?>
        <a class="loc" href="<?= e($APP_BASE . '/' . $links[0][0]) ?>" data-routes="<?= e($routes) ?>"
           style="--lc: <?= $color ?>;">
          <span class="loc-last">Last used here</span>
          <span class="loc-icon"><?= home_icon($icon) ?></span>
          <span class="loc-name"><?= e($name) ?></span>
          <span class="loc-what"><?= e($what) ?></span>
          <span class="loc-foot">
            <span class="loc-count" data-count="<?= e($links[0][0]) ?>"><b>–</b></span>
            <span class="loc-go"><?= home_icon('arrow', 20) ?></span>
          </span>
        </a>
      <?php else: ?>
        <div class="loc loc-multi" data-routes="<?= e($routes) ?>" style="--lc: <?= $color ?>;">
          <span class="loc-last">Last used here</span>
          <span class="loc-icon"><?= home_icon($icon) ?></span>
          <span class="loc-name"><?= e($name) ?></span>
          <span class="loc-what"><?= e($what) ?></span>
          <span class="loc-buttons">
            <?php foreach ($links as [$route, $label]): ?>
              <a class="loc-btn" href="<?= e($APP_BASE . '/' . $route) ?>" data-route="<?= e($route) ?>">
                <span class="loc-btn-label"><?= e($label) ?></span>
                <span class="loc-count" data-count="<?= e($route) ?>"><b>–</b></span>
                <?= home_icon('arrow', 18) ?>
              </a>
            <?php endforeach ?>
          </span>
        </div>
      <?php endif ?>
    <?php endforeach ?>
  </div>
</main>

<?php page_end(['assets/js/home.js']); ?>
