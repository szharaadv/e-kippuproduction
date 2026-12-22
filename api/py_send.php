<?php
declare(strict_types=1);

/**
 * POST api/py_send.php  id=..., station=leak|op1 (optional: the Picking Yard page it was sent from)
 * Rule 2: Picking Yard can send only when py_status = menunggu.
 * Leak Test requests also need a BOM with every part ticked (api/pick.php).
 * With `station`, the request must come from that station (/leaktest/py only sends Leak Test requests).
 */

require __DIR__ . '/_lib.php';
require_method('POST');

$pdo = db();
$id = param_id();
$station = param('station');
if ($station !== null && !isset(STATIONS[$station])) {
    json_fail('Invalid station.');
}

$pdo->beginTransaction();
$r = fetch_request($pdo, $id, true);
if (!$r) {
    reject($pdo, 'picking-yard', 'send', 'Request not found.', null);
}
$tag = "Part " . part_tag($r);
if ($r['station'] === 'fab') {
    reject($pdo, 'picking-yard', 'send', "$tag is a Fabrikasi request — it does not go through Picking Yard.", $id);
}
if ($station !== null && $r['station'] !== $station) {
    reject($pdo, 'picking-yard', 'send',
        "$tag is a request from " . STATIONS[$r['station']]['label'] . ' — send it from Picking Yard · ' . STATIONS[$r['station']]['label'] . '.', $id);
}
if ($r['py_status'] !== 'menunggu') {
    reject($pdo, 'picking-yard', 'send', "$tag was already sent (" . when_text($r['py_sent_at']) . ').', $id);
}

// Leak Test: every BOM part must be ticked on the picking list first
if (needs_picking($r)) {
    $parts = pick_parts($pdo, $r);
    if (!$parts) {
        reject($pdo, 'picking-yard', 'send', no_bom_message($r), $id);
    }
    $noQty = array_column(array_filter($parts, fn($p) => $p['qty'] === null), 'parts_code');
    if ($noQty) {
        reject($pdo, 'picking-yard', 'send', "BOM of {$r['item_code']} has no qty for " . implode(', ', $noQty) .
            ' — fill it in at Master BOM (/bom) first.', $id);
    }
    $left = count(array_filter($parts, fn($p) => !$p['picked']));
    if ($left > 0) {
        reject($pdo, 'picking-yard', 'send', "$tag: $left of " . count($parts) . ' parts not picked yet — tick every part first.', $id);
    }
}

$pdo->prepare("UPDATE requests SET py_status = 'dikirim', py_sent_at = NOW(), py_sent_by = ? WHERE id = ?")
    ->execute([operator(), $id]);
$pdo->commit();

$msg = "$tag sent to " . STATIONS[$r['station']]['dest'] . '.';
log_action($pdo, 'picking-yard', 'send', 'ok', $msg, $id);

json_ok(format_request(fetch_request($pdo, $id)), $msg);
