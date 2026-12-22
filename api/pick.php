<?php
declare(strict_types=1);

/**
 * POST api/pick.php  id=..., parts_code=..., picked=1|0
 * Ticks / unticks one part of the picking list. Only while the request is still waiting at Picking Yard.
 * The tick itself is stored in request_picks (who, when); only rejections go to request_logs, so that
 * ~20 ticks per engine don't flood the Activity Log or make every screen reload.
 */

require __DIR__ . '/_lib.php';
require_method('POST');

$pdo = db();
$id = param_id();
$code = param('parts_code');
$picked = param('picked');
if ($code === null || !in_array($picked, ['0', '1'], true)) {
    json_fail('Invalid part.');
}

$pdo->beginTransaction();
$r = fetch_request($pdo, $id, true);   // same lock as py_send.php: no unticking while it is being sent
if (!$r || !needs_picking($r)) {
    reject($pdo, 'picking-yard', 'pick', 'Picking list not found for this request.', $r ? $id : null);
}
$tag = 'Part ' . part_tag($r);
if ($r['py_status'] !== 'menunggu') {
    reject($pdo, 'picking-yard', 'pick', "$tag was already sent (" . when_text($r['py_sent_at']) . ').', $id);
}
$st = $pdo->prepare('SELECT parts_code FROM bom_parts WHERE item_code = ? AND parts_code = ?');
$st->execute([$r['item_code'], $code]);
$code = $st->fetchColumn();
if ($code === false) {
    reject($pdo, 'picking-yard', 'pick', "This part is not in the BOM of {$r['item_code']}.", $id);
}

if ($picked === '1') {
    $pdo->prepare('INSERT IGNORE INTO request_picks (request_id, parts_code, picked_by) VALUES (?, ?, ?)')
        ->execute([$id, $code, operator()]);
} else {
    $pdo->prepare('DELETE FROM request_picks WHERE request_id = ? AND parts_code = ?')->execute([$id, $code]);
}
$pdo->commit();

json_ok(['parts_code' => $code, 'picked' => $picked === '1']);
