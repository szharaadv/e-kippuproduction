<?php
declare(strict_types=1);

/**
 * POST api/confirm.php  dest=sub-assy|packing|fabrikasi, barcode=... OR id=...
 * Rule 4: Sub Assy (← OP1) / Packing (← Leak Test) / Fabrikasi (← Fabrikasi) confirm receipt.
 * Logic: confirm_request() in _lib.php.
 */

require __DIR__ . '/_lib.php';
require_method('POST');

$dest = param('dest');
if (!isset(DESTS[$dest ?? ''])) {
    json_fail('Invalid destination. Use sub-assy, packing or fabrikasi.');
}
$barcode = param('barcode');
$id = $barcode === null && param('id') !== null ? param_id() : null;

[$row, $msg] = confirm_request(db(), $dest, $barcode, $id);
json_ok($row, $msg);
