<?php
declare(strict_types=1);

/**
 * GET  api/settings.php                       admin switches (anyone can read)
 * POST api/settings.php  name, value=1|0, pin  change one switch (needs the admin PIN, set once at /bom — api/admin_pin.php)
 * Every change (and every wrong PIN) is written to request_logs (location 'admin'),
 * which also makes every open screen refresh within ~1 s.
 */

require __DIR__ . '/_lib.php';

$pdo = db();

function settings_payload(PDO $pdo): array
{
    $list = [];
    foreach (settings_all($pdo) as $name => $v) {
        $list[] = [
            'name'       => $name,
            'label'      => SETTINGS[$name]['label'],
            'help'       => SETTINGS[$name]['help'],
            'on'         => $v['value'] === '1',
            'updated'    => $v['updated_at'] ? when_text($v['updated_at']) : null,
            'updated_by' => $v['updated_by'],
        ];
    }
    return ['settings' => $list, 'pin_set' => admin_pin_set($pdo)];
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    json_ok(settings_payload($pdo));
}
require_method('POST');

$name = param('name');
$value = param('value');
$pin = param('pin') ?? '';

if ($name === null || !isset(SETTINGS[$name])) {
    json_fail('Unknown setting.');
}
if (!in_array($value, ['0', '1'], true)) {
    json_fail('Value must be 1 (on) or 0 (off).');
}
if (!admin_pin_set($pdo)) {
    json_fail(ADMIN_PIN_NOT_SET, 403);
}
if (!admin_pin_ok($pdo, $pin)) {   // waits 0.8 s when wrong
    log_action($pdo, 'admin', 'setting', 'rejected', 'Wrong admin PIN (' . SETTINGS[$name]['label'] . ').');
    json_fail('Wrong admin PIN.', 403);
}

$pdo->prepare('INSERT INTO app_settings (name, value, updated_at, updated_by) VALUES (?, ?, NOW(), ?)
               ON DUPLICATE KEY UPDATE value = VALUES(value), updated_at = NOW(), updated_by = VALUES(updated_by)')
    ->execute([$name, $value, operator()]);

$msg = SETTINGS[$name]['label'] . ': ' . ($value === '1' ? 'ON' : 'OFF') . '.';
log_action($pdo, 'admin', 'setting', 'ok', $msg);

json_ok(settings_payload($pdo), $msg);
