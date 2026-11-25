<?php
declare(strict_types=1);

/**
 * POST api/mp_receive.php  id=...
 * Rule 3: Moriawase Packing receives the Picking Yard part of a Leak Test request —
 * only when py_status = dikirim and mp_status = menunggu.
 * (Fabrikasi has no Receive at Moriawase: no parts arrive there; Moriawase prepares and sends.)
 */

require __DIR__ . '/_lib.php';
require_method('POST');

$pdo = db();
$id = param_id();

$pdo->beginTransaction();
$r = fetch_request($pdo, $id, true);
if (!$r) {
    reject($pdo, 'moriawase', 'receive', 'Request not found.', null);
}
$tag = part_tag($r);
if ($r['station'] === 'fab') {
    reject($pdo, 'moriawase', 'receive', "$tag is a Fabrikasi request — no parts to receive; mark it as prepared instead.", $id);
}
if ($r['station'] !== 'leak') {
    reject($pdo, 'moriawase', 'receive', "$tag is not a Leak Test request.", $id);
}
if ($r['py_status'] !== 'dikirim') {
    reject($pdo, 'moriawase', 'receive', "Part for $tag is still at Picking Yard — not sent yet.", $id);
}
if ($r['mp_status'] !== 'menunggu') {
    reject($pdo, 'moriawase', 'receive', "Part for $tag was already received (" . when_text($r['mp_received_at']) . ').', $id);
}

$pdo->prepare("UPDATE requests SET mp_status = 'diterima', mp_received_at = NOW(), mp_received_by = ? WHERE id = ?")
    ->execute([operator(), $id]);
$pdo->commit();

$msg = "Picking Yard part for $tag received at Moriawase Packing.";
log_action($pdo, 'moriawase', 'receive', 'ok', $msg, $id);

json_ok(format_request(fetch_request($pdo, $id)), $msg);
