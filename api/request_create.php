<?php
declare(strict_types=1);

/**
 * POST api/request_create.php  station=leak|op1|fab, barcode=...
 * Rule 1: reject unknown barcode, or an S/N already requested from the same station.
 * Leak Test / Fabrikasi requests also appear at Moriawase Packing (mp_status = menunggu).
 * Logic: create_request() in _lib.php.
 */

require __DIR__ . '/_lib.php';
require_method('POST');

$station = param('station');
if (!isset(STATIONS[$station ?? ''])) {
    json_fail('Invalid station. Use leak, op1 or fab.');
}

[$row, $msg] = create_request(db(), $station, param('barcode'));
json_ok($row, $msg);
