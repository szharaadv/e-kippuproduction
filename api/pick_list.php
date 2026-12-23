<?php
declare(strict_types=1);

/**
 * GET api/pick_list.php?id=...
 * Parts to pick for one Leak Test request: {request, parts: [{parts_code, description, locator, qty, picked, ...}],
 * timer: the Preparing Time left, or null when this engine is not the one being prepared}.
 * parts is empty when the model has no BOM.
 */

require __DIR__ . '/_lib.php';
require_method('GET');

$pdo = db();
$r = fetch_request($pdo, param_id());
if (!$r || !needs_picking($r)) {
    json_fail('Picking list not found for this request.');
}

// Opening this list at the Picking Yard — the "Send to …" button on the queue card — is how the
// picker says which engine is being worked on and when work on it started: the TV screens follow
// that choice and the Preparing Time starts from zero (docs/tv-screens.md §5.1b). The last one
// opened wins, so a picker who switches engines takes the screens along. Two things must not move
// it: Moriawase Packing looking at the same list (from=mp), and anyone reopening a list that has
// already been sent, which stays readable — hence the py_status check.
if (param('from') === 'py' && $r['station'] === 'leak' && $r['py_status'] === 'menunggu') {
    tv_engine_set($pdo, (int)$r['id']);
}

// The same countdown as the 43" TV, so the picker does not have to look up to know the time left.
// Only for the engine actually being prepared: a list that is already sent, or a second tablet on
// another engine, gets null and shows no timer rather than a number that means nothing.
$since = $r['py_status'] === 'menunggu' ? tv_engine_since($pdo, (int)$r['id']) : null;

json_ok([
    'request' => format_request($r),
    'parts'   => pick_parts($pdo, $r),
    'timer'   => $since ? prep_timer($pdo, $since) : null,
]);
