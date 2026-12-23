<?php
declare(strict_types=1);

/**
 * Shared page shell: <head>, header (logo + live status with server clock), page title + flow breadcrumb.
 * Include-only (see pages/.htaccess).
 */

// App root URL path: "" on emoriawase.yadin.com, "/e-kippuproduction" on local XAMPP.
$APP_BASE = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'], 2)), '/');

// Needed for the server time sent to the page clock
require_once __DIR__ . '/../config/db.php';
app_config();

function e($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

/** Cache-busting asset URL */
function asset(string $path): string
{
    global $APP_BASE;
    $file = __DIR__ . '/../' . $path;
    $v = is_file($file) ? filemtime($file) : 0;
    return $APP_BASE . '/' . $path . '?v=' . $v;
}

// Colour of each production line: the header bar, current flow step and accents use it (SPEC §7).
const LINE_COLORS = [
    'leak'    => '#C8102E',   // Leak Test line: Leak Test, Picking Yard (Leak Test), Packing
    'op1'     => '#1D4ED8',   // OP1 line: OP1, Picking Yard (OP1), Sub Assy
    'fab'     => '#6D28D9',   // Fabrikasi line
    'mp'      => '#0F766E',   // Moriawase Packing (serves Leak Test + Fabrikasi)
    'neutral' => '#18181B',   // Activity Log
];

/**
 * @param string $title  Station name (shown large in the coloured header bar)
 * @param array  $flow   [['Leak Test', false], ['Picking Yard', true], ...]  true = current station
 * @param string $line   leak | op1 | fab | mp | neutral — colour of the header bar
 * @param ?string $station  route of the station a sub-page belongs to (picking list → "leaktest/py"); null = this URL
 */
function page_start(string $title, array $flow, string $line = 'neutral', ?string $station = null): void
{
    global $APP_BASE;
    $line = isset(LINE_COLORS[$line]) ? $line : 'neutral';
    // Route of this page ("leaktest/py") → its own install manifest (manifest.php validates it)
    $path = (string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    $route = $station ?? trim(substr($path, strlen($APP_BASE)), '/');
    ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · E-Moriawase</title>
<script>
/* Theme before the first paint, so the page never flashes white on a dark tablet.
   emw.theme = auto (default, follows the tablet) | light | dark; the header button sets it. */
(function () {
  try {
    var p = localStorage.getItem('emw.theme') || 'auto';
    var dark = p === 'dark' || (p === 'auto' && window.matchMedia('(prefers-color-scheme: dark)').matches);
    document.documentElement.dataset.theme = dark ? 'dark' : 'light';
    document.documentElement.dataset.themePref = p;
  } catch (e) { document.documentElement.dataset.theme = 'light'; }
})();
</script>
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3E%3Crect x='3' y='3' width='10' height='10' rx='3' fill='%23C8102E'/%3E%3C/svg%3E">
<meta name="theme-color" content="<?= LINE_COLORS[$line] ?>">
<!-- Installable as a full-screen app on the tablet home screen (one app per station) -->
<link rel="manifest" href="<?= e($APP_BASE . '/manifest.php?p=' . rawurlencode($route)) ?>">
<link rel="apple-touch-icon" href="<?= e($APP_BASE . '/assets/icons/' . $line . '-180.png') ?>">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="<?= e($title) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(asset('assets/css/app.css')) ?>">
</head>
<body class="line-<?= e($line) ?><?= $route === '' ? ' page-home' : '' ?>"
      data-route="<?= e($route) ?>"
      data-base="<?= e($APP_BASE) ?>"
      data-app-version="<?= app_version() ?>"
      data-server-ms="<?= (int)round(microtime(true) * 1000) ?>"
      data-server-offset="<?= (new DateTime())->getOffset() / 60 ?>">
<header class="app-header">
  <div class="wrap header-row">
    <div class="header-left">
      <a class="brand" href="<?= e($APP_BASE) ?>/" title="All stations"><span class="brand-mark"></span>E-Moriawase</a>
      <h1 class="station-title"><?= e($title) ?></h1>
    </div>
    <div class="header-right">
      <?php if ($route === ''): ?>
      <!-- Home only: admin switch "Leak Test needs OP1 scan first". Locked until the PIN is typed;
           the PIN is cleared after every click, so each change needs the PIN again (home.js). -->
      <form class="hdr-admin" id="hdr-admin" autocomplete="off" title="Leak Test needs OP1 scan first">
        <span class="hdr-admin-label">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
          OP1 → Leak Test
        </span>
        <input type="password" id="hdr-pin" placeholder="PIN" inputmode="numeric" autocomplete="new-password" aria-label="Admin PIN">
        <button type="button" class="hdr-switch" id="hdr-switch" role="switch" aria-checked="false" disabled>
          <span class="hdr-knob"></span><span class="hdr-switch-text">OFF</span>
        </button>
      </form>
      <?php endif ?>
      <!-- Light / dark. The icon shows the theme that is on now; tapping switches to the other
           one and remembers it on this tablet (common.js). -->
      <button type="button" class="theme-btn" id="theme-btn" aria-pressed="false" title="Dark mode">
        <span class="sr-only">Dark mode</span>
        <svg class="ico-light" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="4.4"/><path d="M12 2.2v2.2M12 19.6v2.2M2.2 12h2.2M19.6 12h2.2M5.1 5.1l1.6 1.6M17.3 17.3l1.6 1.6M18.9 5.1l-1.6 1.6M6.7 17.3l-1.6 1.6"/></svg>
        <svg class="ico-dark" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 14.6A8.6 8.6 0 1 1 9.4 4a7 7 0 0 0 10.6 10.6z"/></svg>
      </button>
      <button type="button" class="install-btn" id="install-btn" hidden>
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12"/><path d="M7 10l5 5 5-5"/><path d="M5 21h14"/></svg>
        Install app
      </button>
      <span class="live" id="live"><span class="dot"></span><span class="live-status" role="status" aria-live="polite">Connecting…</span><span class="live-clock" id="live-clock"></span></span>
    </div>
  </div>
</header>

<?php if ($flow): ?>
<nav class="flow-strip" aria-label="Process flow">
  <div class="wrap">
    <ol class="flow" id="flow">
      <?php foreach ($flow as $i => [$label, $on]): ?>
        <?php if ($i > 0): ?><li class="arrow" aria-hidden="true"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"/></svg></li><?php endif ?>
        <li class="step<?= $on ? ' on' : '' ?>"><?= e($label) ?></li>
      <?php endforeach ?>
    </ol>
  </div>
</nav>
<?php endif ?>

<div class="wrap flash-slot" id="flash"></div>
<?php
}

/** Bluetooth scanner status chip (state + text set by App.scannerStatus in common.js). */
function scanner_chip(): void
{
    ?>
      <div class="scanner-chip" id="scanner-chip" data-state="waiting" role="status" aria-live="polite">
        <span class="scanner-dot" aria-hidden="true"></span>
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 7l10 10-5 5V2l5 5L7 17"/></svg>
        <span class="scanner-text">Waiting for scanner… scan any card</span>
      </div>
<?php
}

/** @param string[] $scripts  paths relative to app root */
function page_end(array $scripts = []): void
{
    ?>
<script src="<?= e(asset('assets/js/common.js')) ?>"></script>
<?php foreach ($scripts as $s): ?>
<script src="<?= e(asset($s)) ?>"></script>
<?php endforeach ?>
</body>
</html>
<?php
}
