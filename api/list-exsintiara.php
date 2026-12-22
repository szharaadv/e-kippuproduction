<?php
declare(strict_types=1);

/**
 * GET api/list.php?view=scan|py|mp|sa|pk|fr&station=all|leak|op1|fab&date=YYYY-MM-DD
 * Rows + summary counts for each screen (SPEC §5). Reloaded when api/changes.php reports a change.
 * mp = Moriawase Packing (Leak Test + Fabrikasi requests); fr = Fabrikasi receive screen.
 *
 * `date` (default today) selects requests made that day. On py/mp/sa/pk, requests from earlier days are
 * included too while still open, or when this screen's step was completed on `date`.
 */

require __DIR__ . '/_lib.php';
require_method('GET');

$pdo = db();
$view = param('view', 'scan');
$station = param('station', 'all');
$date = param('date', date('Y-m-d'));

if (!in_array($view, ['scan', 'py', 'mp', 'sa', 'pk', 'fr'], true)) {
    json_fail('Invalid view.');
}
if ($station !== 'all' && !isset(STATIONS[$station])) {
    json_fail('Invalid station.');
}
$d = DateTime::createFromFormat('!Y-m-d', $date);
if (!$d || $d->format('Y-m-d') !== $date) {
    json_fail('Invalid date. Use YYYY-MM-DD.');
}

// Fixed station(s) per view; the filter only applies to scan and py.
$fixed = ['mp' => ['leak', 'fab'], 'pk' => ['leak'], 'sa' => ['op1'], 'fr' => ['fab']];
$stations = $fixed[$view] ?? ($station === 'all' ? null : [$station]);
if ($view === 'py' && $stations === null) {
    $stations = ['leak', 'op1'];   // Fabrikasi requests never go through Picking Yard
}

// Kept even if requested on an earlier day: still open for this screen, or one of this screen's steps happened
// on `date` (so a previous-shift request that gets finished today stays visible and is counted).
$pyOpen = "py_status = 'menunggu' OR (py_status = 'dikirim' AND ((station = 'leak' AND mp_status = 'menunggu')"
        . " OR (station = 'op1' AND dest_status = 'belum')))";
[$open, $doneAt] = [
    'scan' => ['0', []],
    'py'   => [$pyOpen, ['py_sent_at', 'mp_received_at', 'dest_confirmed_at']],
    'mp'   => ["mp_status IN ('menunggu','diterima') OR mp_prep_status = 'belum' OR (mp_status = 'dikirim' AND dest_status = 'belum')",
               ['mp_prepared_at', 'mp_received_at', 'mp_sent_at', 'dest_confirmed_at']],
    'sa'   => ["dest_status = 'belum'", ['dest_confirmed_at']],
    'pk'   => ["dest_status = 'belum'", ['dest_confirmed_at']],
    'fr'   => ["dest_status = 'belum'", ['dest_confirmed_at']],
][$view];

$sql = "SELECT * FROM requests
        WHERE ((requested_at >= ? AND requested_at < ? + INTERVAL 1 DAY) OR ($open)";
$args = [$date, $date];
foreach ($doneAt as $col) {
    $sql .= " OR ($col >= ? AND $col < ? + INTERVAL 1 DAY)";
    array_push($args, $date, $date);
}
$sql .= ')';
if ($stations !== null) {
    $sql .= ' AND station IN (' . implode(',', array_fill(0, count($stations), '?')) . ')';
    array_push($args, ...$stations);
}
$st = $pdo->prepare($sql);
$st->execute($args);
$rows = array_map('format_request', $st->fetchAll());

$count = fn(callable $f) => count(array_filter($rows, $f));
$oldestFirst = fn($a, $b) => strcmp($a['requested_at'], $b['requested_at']) ?: $a['id'] <=> $b['id'];

switch ($view) {
    case 'scan':
        usort($rows, fn($a, $b) => -$oldestFirst($a, $b));
        $summary = [
            'total'    => count($rows),
            'waiting'  => $count(fn($r) => $r['py_status'] === 'menunggu'),
            'sent'     => $count(fn($r) => $r['py_status'] === 'dikirim' && $r['dest_status'] === 'belum'),
            'received' => $count(fn($r) => $r['dest_status'] === 'diterima'),
        ];
        break;

    case 'py':
        // waiting → delivery → delivered, oldest request first
        $stages = ['waiting', 'delivery', 'delivered'];
        usort($rows, fn($a, $b) => (array_search($a['py_stage'], $stages) <=> array_search($b['py_stage'], $stages)) ?: $oldestFirst($a, $b));
        $summary = array_combine($stages, array_map(fn($s) => $count(fn($r) => $r['py_stage'] === $s), $stages));
        break;

    case 'mp':
        // in_progress (prepare / receive) → ready (Send to …) → sent, oldest request first
        $stages = ['in_progress', 'ready', 'sent'];
        usort($rows, fn($a, $b) => (array_search($a['mp_stage'], $stages) <=> array_search($b['mp_stage'], $stages)) ?: $oldestFirst($a, $b));
        $summary = array_combine($stages, array_map(fn($s) => $count(fn($r) => $r['mp_stage'] === $s), $stages));
        // Open tasks inside "in progress"
        $open = fn($r) => $r['mp_stage'] === 'in_progress';
        $summary['to_prepare'] = $count(fn($r) => $open($r) && $r['station'] === 'leak' && $r['mp_prep_status'] !== 'siap');
        $summary['to_receive'] = $count(fn($r) => $open($r) && $r['station'] === 'leak' && $r['py_stage'] === 'delivery');
        $summary['fab_new']    = $count(fn($r) => $open($r) && $r['station'] === 'fab');
        break;

    default: // sa, pk, fr
        // delivery (can confirm) → delivered; "upstream" rows are counted but not shown on these screens
        $stages = ['delivery', 'delivered', 'upstream'];
        usort($rows, fn($a, $b) => (array_search($a['dest_stage'], $stages) <=> array_search($b['dest_stage'], $stages)) ?: $oldestFirst($a, $b));
        $summary = array_combine($stages, array_map(fn($s) => $count(fn($r) => $r['dest_stage'] === $s), $stages));
}

// Scan page of a station with an order lock (Leak Test): tell it whether the admin switch is on
$orderLock = null;
if ($view === 'scan' && isset(STATION_REQUIRES[$station])) {
    [$before, $switch] = STATION_REQUIRES[$station];
    $orderLock = ['on' => setting_on($pdo, $switch), 'after' => STATIONS[$before]['label']];
}

json_ok([
    'order_lock'  => $orderLock,
    'view'        => $view,
    'station'     => $station,
    'date'        => $date,
    'server_time' => date('Y-m-d H:i:s'),
    'summary'     => $summary,
    'rows'        => $rows,
]);
