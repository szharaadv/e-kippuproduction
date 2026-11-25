<?php
declare(strict_types=1);

/**
 * GET api/logs.php?date=YYYY-MM-DD&location=...&result=ok|rejected&q=...
 * Read-only view of request_logs (SPEC §4 rule 5), newest first, max 500 rows.
 * `q` searches S/N, barcode and message.
 */

require __DIR__ . '/_lib.php';
require_method('GET');

const LOG_LOCATIONS = ['leak', 'op1', 'fab', 'picking-yard', 'moriawase', 'sub-assy', 'packing', 'fabrikasi'];
const LOG_LIMIT = 500;

$pdo = db();
$date = param('date', date('Y-m-d'));
$location = param('location', 'all');
$result = param('result', 'all');
$q = param('q');

$d = DateTime::createFromFormat('!Y-m-d', $date);
if (!$d || $d->format('Y-m-d') !== $date) {
    json_fail('Invalid date. Use YYYY-MM-DD.');
}
if ($location !== 'all' && !in_array($location, LOG_LOCATIONS, true)) {
    json_fail('Invalid location.');
}
if (!in_array($result, ['all', 'ok', 'rejected'], true)) {
    json_fail('Invalid result.');
}

$where = ['l.created_at >= ? AND l.created_at < ? + INTERVAL 1 DAY'];
$args = [$date, $date];
if ($location !== 'all') {
    $where[] = 'l.location = ?';
    $args[] = $location;
}
if ($q !== null) {
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_substr($q, 0, 50)) . '%';
    $where[] = '(r.serial_no LIKE ? OR l.barcode_raw LIKE ? OR l.message LIKE ?)';
    array_push($args, $like, $like, $like);
}
$whereSql = implode(' AND ', $where);

// Counts ignore the result filter, so the chips always show both numbers
$st = $pdo->prepare("SELECT l.result, COUNT(*) n FROM request_logs l LEFT JOIN requests r ON r.id = l.request_id
                     WHERE $whereSql GROUP BY l.result");
$st->execute($args);
$counts = ['ok' => 0, 'rejected' => 0];
foreach ($st->fetchAll() as $c) {
    $counts[$c['result']] = (int)$c['n'];
}

if ($result !== 'all') {
    $whereSql .= ' AND l.result = ?';
    $args[] = $result;
}
$st = $pdo->prepare("SELECT l.*, r.serial_no, r.item_code, r.sebango, r.station
                     FROM request_logs l LEFT JOIN requests r ON r.id = l.request_id
                     WHERE $whereSql
                     ORDER BY l.id DESC
                     LIMIT " . (LOG_LIMIT + 1));
$st->execute($args);
$rows = $st->fetchAll();
$more = count($rows) > LOG_LIMIT;

json_ok([
    'date'    => $date,
    'summary' => ['total' => $counts['ok'] + $counts['rejected'], 'ok' => $counts['ok'], 'rejected' => $counts['rejected']],
    'more'    => $more,
    'rows'    => array_map(fn($l) => [
        'id'         => (int)$l['id'],
        'time'       => substr($l['created_at'], 11, 8),
        'location'   => $l['location'],
        'action'     => $l['action'],
        'result'     => $l['result'],
        'message'    => $l['message'],
        'barcode'    => $l['barcode_raw'],
        'operator'   => $l['operator'],
        'request_id' => $l['request_id'] === null ? null : (int)$l['request_id'],
        'serial_no'  => $l['serial_no'],
        'item_code'  => $l['item_code'],
        'sebango'    => $l['sebango'],
    ], array_slice($rows, 0, LOG_LIMIT)),
]);
