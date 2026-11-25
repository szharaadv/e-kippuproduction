<?php
declare(strict_types=1);

/**
 * POST api/mp_send.php  id=...            one request
 *                       ids=[...] (≤ 8)   several at once (multiple select on /moriawase-pack)
 * Moriawase Packing sends the part on: Leak Test → Packing, Fabrikasi → back to Fabrikasi.
 * Each request: not sent yet and mp_prep_status = siap (Moriawase's own parts prepared);
 * Leak Test also needs mp_status = diterima (Picking Yard parts received).
 * Several ids are all-or-nothing: if one fails, nothing is sent and the message names that one.
 */

require __DIR__ . '/_lib.php';
require_method('POST');

const MP_SEND_MAX = 8;

$pdo = db();
$ids = param_ids(MP_SEND_MAX) ?? [param_id()];
sort($ids);   // lock rows in a fixed order (two tablets sending overlapping sets can't deadlock)

$pdo->beginTransaction();
$rows = [];
foreach ($ids as $id) {
    $r = fetch_request($pdo, $id, true);
    if (!$r) {
        reject($pdo, 'moriawase', 'send', 'Request not found.', null);
    }
    $tag = part_tag($r);
    if (!isset(MP_TARGET[$r['station']])) {
        reject($pdo, 'moriawase', 'send', "$tag is not a Leak Test or Fabrikasi request.", $id);
    }
    $target = MP_TARGET[$r['station']];
    if ($r['mp_status'] === 'dikirim') {
        reject($pdo, 'moriawase', 'send', "$tag was already sent to $target (" . when_text($r['mp_sent_at']) . ').', $id);
    }
    if ($r['station'] === 'leak' && ($r['mp_status'] === 'menunggu' || $r['py_status'] !== 'dikirim')) {
        reject($pdo, 'moriawase', 'send', "$tag has not been received from Picking Yard yet — receive it first.", $id);
    }
    if ($r['mp_prep_status'] !== 'siap') {
        reject($pdo, 'moriawase', 'send', "Moriawase parts for $tag are not prepared yet — prepare them first.", $id);
    }
    $rows[$id] = $r;
}

$in = implode(',', array_fill(0, count($ids), '?'));
$pdo->prepare("UPDATE requests SET mp_status = 'dikirim', mp_sent_at = NOW(), mp_sent_by = ? WHERE id IN ($in)")
    ->execute(array_merge([operator()], $ids));
$pdo->commit();

foreach ($rows as $id => $r) {
    log_action($pdo, 'moriawase', 'send', 'ok', part_tag($r) . ' sent to ' . MP_TARGET[$r['station']] . '.', $id);
}

$sent = array_map(fn($id) => format_request(fetch_request($pdo, $id)), $ids);
$targets = array_unique(array_map(fn($r) => MP_TARGET[$r['station']], $rows));
$msg = count($ids) === 1
    ? part_tag(reset($rows)) . ' sent to ' . reset($targets) . '.'
    : count($ids) . ' parts sent to ' . implode(' / ', $targets) . ': ' . implode(', ', array_map(fn($r) => $r['serial_no'], $rows)) . '.';

json_ok(count($ids) === 1 ? $sent[0] : $sent, $msg);
