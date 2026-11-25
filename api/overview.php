<?php
declare(strict_types=1);

/**
 * GET api/overview.php
 * Live numbers for the home page (location picker): what is waiting at each station right now.
 * Uses the same stage rules as the screens (py_stage / mp_stage / dest_stage in _lib.php).
 */

require __DIR__ . '/_lib.php';
require_method('GET');

$pdo = db();
$today = date('Y-m-d');

// Everything still open, plus today's requests (for "N today" on the scan stations)
$st = $pdo->prepare("SELECT * FROM requests WHERE dest_status = 'belum' OR requested_at >= ?");
$st->execute([$today]);
$rows = array_map('format_request', $st->fetchAll());

$count = fn(callable $f) => count(array_filter($rows, $f));
$todayFrom = fn(string $station) => $count(fn($r) => $r['station'] === $station && substr($r['requested_at'], 0, 10) === $today);

$logs = $pdo->prepare('SELECT COUNT(*) FROM request_logs WHERE created_at >= ?');
$logs->execute([$today]);

// route => [number, what it means]
json_ok([
    'server_time' => date('Y-m-d H:i:s'),
    'stations'    => [
        'leaktest'          => [$todayFrom('leak'), 'today'],
        'op1'               => [$todayFrom('op1'), 'today'],
        'fabrikasi'         => [$count(fn($r) => $r['station'] === 'fab' && $r['dest_stage'] === 'delivery'), 'to receive'],
        'leaktest/py'       => [$count(fn($r) => $r['station'] === 'leak' && $r['py_stage'] === 'waiting'), 'waiting'],
        'op1/py'            => [$count(fn($r) => $r['station'] === 'op1' && $r['py_stage'] === 'waiting'), 'waiting'],
        'moriawase-pack'    => [$count(fn($r) => in_array($r['mp_stage'], ['in_progress', 'ready'], true)), 'to do'],
        'packing'           => [$count(fn($r) => $r['station'] === 'leak' && $r['dest_stage'] === 'delivery'), 'incoming'],
        'subassy'           => [$count(fn($r) => $r['station'] === 'op1' && $r['dest_stage'] === 'delivery'), 'incoming'],
        'fabrikasi/receive' => [$count(fn($r) => $r['station'] === 'fab' && $r['dest_stage'] === 'delivery'), 'incoming'],
        'log'               => [(int)$logs->fetchColumn(), 'actions today'],
    ],
]);
