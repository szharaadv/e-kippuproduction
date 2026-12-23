<?php
declare(strict_types=1);

/**
 * GET api/pick_list.php?id=...
 * Parts to pick for one Leak Test request: {request, parts: [{parts_code, description, locator, qty, picked, ...}]}.
 * parts is empty when the model has no BOM.
 */

require __DIR__ . '/_lib.php';
require_method('GET');

$pdo = db();
$r = fetch_request($pdo, param_id());
if (!$r || !needs_picking($r)) {
    json_fail('Picking list not found for this request.');
}

json_ok(['request' => format_request($r) + ['prep_timer' => prep_timer($pdo, $r)], 'parts' => pick_parts($pdo, $r)]);
