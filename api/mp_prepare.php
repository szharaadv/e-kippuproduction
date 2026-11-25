<?php
declare(strict_types=1);

/**
 * POST api/mp_prepare.php  id=...
 * Moriawase Packing marks its own parts as prepared.
 *  - Leak Test: in parallel with receiving the Picking Yard parts; any time before Send to Packing.
 *  - Fabrikasi: the only Moriawase step before Send to Fabrikasi.
 */

require __DIR__ . '/_lib.php';
require_method('POST');

$pdo = db();
$id = param_id();

$pdo->beginTransaction();
$r = fetch_request($pdo, $id, true);
if (!$r) {
    reject($pdo, 'moriawase', 'prepare', 'Request not found.', null);
}
$tag = part_tag($r);
if (!isset(MP_TARGET[$r['station']])) {
    reject($pdo, 'moriawase', 'prepare', "$tag is not a Leak Test or Fabrikasi request.", $id);
}
if ($r['mp_status'] === 'dikirim') {
    reject($pdo, 'moriawase', 'prepare', "$tag was already sent to " . MP_TARGET[$r['station']] . '.', $id);
}
if ($r['mp_prep_status'] === 'siap') {
    reject($pdo, 'moriawase', 'prepare', "Moriawase parts for $tag were already prepared (" . when_text($r['mp_prepared_at']) . ').', $id);
}

$pdo->prepare("UPDATE requests SET mp_prep_status = 'siap', mp_prepared_at = NOW(), mp_prepared_by = ? WHERE id = ?")
    ->execute([operator(), $id]);
$pdo->commit();

$msg = "Moriawase parts for $tag prepared.";
log_action($pdo, 'moriawase', 'prepare', 'ok', $msg, $id);

json_ok(format_request(fetch_request($pdo, $id)), $msg);
