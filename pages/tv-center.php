<?php
declare(strict_types=1);

/**
 * /tv/center — 32" TV (1366×768) in the middle of the rack area: how far each rack is with the engine
 * being prepared, the outstanding queue and what went out today (docs/tv-screens.md §3). Read-only.
 * tv.js scales the fixed layout up, so the same page also fills a Full HD screen.
 * ?demo=1 shows the dummy data of the design, clearly marked.
 */

require __DIR__ . '/_layout.php';

$demo = in_array($_GET['demo'] ?? '', ['1', 'empty'], true);
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Request from Packing · Monitor · E-Moriawase</title>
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

<div class="tv-stage" id="stage" data-w="1366" data-h="768">
  <div class="tv-center-page">

    <span class="tv-flag tv-demo" id="demo"<?= $demo ? '' : ' hidden' ?>>DATA DUMMY</span>
    <span class="tv-flag tv-offline" id="offline" hidden>TERPUTUS</span>

    <header class="tvc-head">
      <span class="tvc-title" id="title">REQUEST FROM PACKING</span>
      <span class="tvc-when"><span class="tvh-date" id="date"></span> <span class="tvh-clock" id="clock"></span></span>
    </header>

    <div class="tvc-body">
      <!-- Two states (docs/tv-screens-32-revisi.md): an engine being prepared, or nothing requested.
           tv-center.js shows one of #work / #idle and keeps the footer in both. -->
      <div class="tvc-left">
        <div class="tvc-work" id="work" hidden>
          <div class="tvc-engine">
            <span class="tvc-engine-model" id="engine-model">–</span>
            <span class="tvc-engine-serial" id="engine-serial"></span>
          </div>
          <div class="tvc-racks" id="racks"></div>
        </div>
        <!-- Two readings: nothing requested at all, or requests queued but no picker has
             opened one yet. tv-center.js fills both lines. -->
        <div class="tvc-idle" id="idle" hidden>
          <b id="idle-title">TIDAK ADA PERMINTAAN</b>
          <span id="idle-note">Menunggu request dari packing</span>
        </div>

        <!-- Under the racks, split in two (23 Des 2026): the same six columns twice. Left, the
             engines that left the rack area but are not with everybody yet - a row missing its
             Moriawase or Packing time is what the area still has to chase. Right, the ones every
             station has taken in, so the day's finished work is visible without reading times. -->
        <div class="tvc-sent">
          <section class="tvl tvl-sent" id="sent-panel">
            <div class="tvl-head"><b>Sudah Dikirim</b><span id="sent-count">0 unit outstanding</span></div>
            <div class="tvl-cols">
              <span>No</span><span>Model</span><span>SN</span><span>Dikirim</span>
              <span>Moriawase<small>Jam diterima</small></span>
              <span>Packing<small>Jam diterima</small></span>
            </div>
            <div class="tvl-body" id="sent-body"></div>
          </section>

          <section class="tvl tvl-sent tvl-done" id="done-panel">
            <div class="tvl-head"><b>Selesai</b><span id="done-count">0 unit hari ini</span></div>
            <div class="tvl-cols">
              <span>No</span><span>Model</span><span>SN</span><span>Dikirim</span>
              <span>Moriawase<small>Jam diterima</small></span>
              <span>Packing<small>Jam diterima</small></span>
            </div>
            <div class="tvl-body" id="done-body"></div>
          </section>
        </div>
      </div>

      <!-- The queue has the right column to itself: it is the one list that keeps growing -->
      <div class="tvc-right">
        <section class="tvl tvl-queue" id="queue-panel" data-state="empty">
          <div class="tvl-head"><b>Antrian Outstanding</b><span id="queue-count">0 unit</span></div>
          <div class="tvl-cols"><span>No</span><span>Model</span><span>SN</span><span>Jam</span></div>
          <div class="tvl-body" id="queue-body"></div>
        </section>
      </div>
    </div>

  </div>
</div>

<script src="<?= e(asset('assets/js/common.js')) ?>"></script>
<script src="<?= e(asset('assets/js/tv.js')) ?>"></script>
<script src="<?= e(asset('assets/js/tv-center.js')) ?>"></script>
</body>
</html>
