<?php
declare(strict_types=1);

/**
 * POST api/fab_scan.php  barcode=...   (or id=... from the "Confirm Received" button)
 * One scan field for Fabrikasi (/fabrikasi):
 *  - first scan of an S/N  → new request to Moriawase Packing (same rules as request_create)
 *  - next scan of that S/N → confirm the parts sent back by Moriawase were received
 *    (same rules as confirm at /fabrikasi/receive: rejected while still at Moriawase, or if already confirmed)
 * Response data = request row + "action": "request" | "received".
 */

require __DIR__ . '/_lib.php';
require_method('POST');

$pdo = db();
$barcode = param('barcode');

if ($barcode === null && param('id') !== null) {
    [$row, $msg] = confirm_request($pdo, 'fabrikasi', null, param_id());
    json_ok($row + ['action' => 'received'], $msg);
}

// Is there already a Fabrikasi request for this S/N? Errors (format, unknown) are reported by create_request.
$existing = null;
try {
    $card = $barcode === null ? null : lookup_card($pdo, $barcode);
    if ($card) {
        $st = $pdo->prepare("SELECT id FROM requests WHERE station = 'fab' AND serial_no = ?");
        $st->execute([$card['serial_no']]);
        $existing = $st->fetchColumn() ?: null;
    }
} catch (DomainException $e) {
    // fall through: create_request() rejects with the same message and logs it
}

if ($existing) {
    [$row, $msg] = confirm_request($pdo, 'fabrikasi', $barcode, null);
    json_ok($row + ['action' => 'received'], $msg);
}

[$row, $msg] = create_request($pdo, 'fab', $barcode);
json_ok($row + ['action' => 'request'], $msg);
