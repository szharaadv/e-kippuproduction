<?php
declare(strict_types=1);

/**
 * GET api/lookup.php?barcode=...&station=leak|op1
 * Reads an Assembly Card barcode → card data.
 * With `station`, also rejects an S/N already requested from that station (rule 1), so the scan screen
 * can show the error before the operator presses Send Request.
 */

require __DIR__ . '/_lib.php';
require_method('GET');

$pdo = db();
$barcode = param('barcode');
$station = param('station');

if ($station !== null && !isset(STATIONS[$station])) {
    json_fail('Invalid station.');
}
if ($barcode === null) {
    json_fail('Scan or type a barcode first.');
}

try {
    $card = lookup_card($pdo, $barcode);
} catch (DomainException $e) {
    $station ? reject($pdo, $station, 'scan', $e->getMessage(), null, $barcode) : json_fail($e->getMessage());
}
if (!$card) {
    $msg = 'Barcode not recognized. Scan the Assembly Card barcode again.';
    $station ? reject($pdo, $station, 'scan', $msg, null, $barcode) : json_fail($msg);
}

$data = format_card($card, $barcode);

if ($station) {
    $st = $pdo->prepare('SELECT id FROM requests WHERE station = ? AND serial_no = ?');
    $st->execute([$station, $card['serial_no']]);
    if ($id = $st->fetchColumn()) {
        reject($pdo, $station, 'scan',
            "S/N {$card['serial_no']} has already been requested from " . STATIONS[$station]['label'] . '.',
            (int)$id, $barcode);
    }
}

json_ok($data);
