<?php
declare(strict_types=1);

/**
 * /tv/rack — 43" TV (1920×1080) in the rack area: the engine being prepared and the parts still to
 * pick in racks 27/28/29 (docs/tv-screens.md §2). Read-only; the picker works on the tablet.
 * ?demo=1 shows the dummy data of the design, clearly marked, for aiming the TV before the line runs.
 *
 * Its own black shell instead of page_start(): these screens are read from metres away and share
 * nothing with the tablet UI. Only $APP_BASE and asset() come from the layout.
 */

require __DIR__ . '/_layout.php';

$demo = in_array($_GET['demo'] ?? '', ['1', 'empty'], true);
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Request from Packing · Rak · E-Moriawase</title>
<meta name="theme-color" content="#000000">
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3E%3Crect x='3' y='3' width='10' height='10' rx='0' fill='%231F4E8C'/%3E%3C/svg%3E">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Noto+Sans:wght@400;500;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(asset('assets/css/tv.css')) ?>">
</head>
<!-- no data-route: a TV is not a station, so it must not become the "last used here" of this device -->
<body data-base="<?= e($APP_BASE) ?>"
      data-app-version="<?= app_version() ?>"
      data-server-ms="<?= (int)round(microtime(true) * 1000) ?>"
      data-server-offset="<?= (new DateTime())->getOffset() / 60 ?>">

<div class="tv-stage" id="stage" data-w="1920" data-h="1080">
  <div class="tv-rack-page">

    <span class="tv-flag tv-demo" id="demo"<?= $demo ? '' : ' hidden' ?>>DATA DUMMY</span>
    <span class="tv-flag tv-offline" id="offline" hidden>TERPUTUS</span>

    <header class="tvh">
      <div class="tvh-cell">
        <span class="tvh-model" id="model">–</span>
        <span class="tvh-serial" id="serial"></span>
      </div>
      <div class="tvh-cell tvh-mid">
        <span class="tvh-title" id="title">REQUEST FROM PACKING</span>
        <span class="tvh-when"><span class="tvh-date" id="date"></span> <span class="tvh-clock" id="clock"></span></span>
      </div>
      <div class="tvh-cell tvh-timer" id="timer" data-status="none">
        <span class="tvh-timer-label">Preparing Time</span>
        <span class="tvh-timer-value" id="timer-value">–</span>
      </div>
    </header>

    <div class="tv-racks" id="racks"></div>

  </div>
</div>

<script src="<?= e(asset('assets/js/common.js')) ?>"></script>
<script src="<?= e(asset('assets/js/tv.js')) ?>"></script>
<script src="<?= e(asset('assets/js/tv-rack.js')) ?>"></script>
</body>
</html>
