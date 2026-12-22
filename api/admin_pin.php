<?php
declare(strict_types=1);

/**
 * Admin PIN for /bom (Master BOM) and the admin switches (/admin, Home header). Set ONCE from the /bom page.
 *
 * GET  api/admin_pin.php             {pin_set}
 * POST api/admin_pin.php  pin, pin2  set the PIN (4–8 digits, typed twice) — only while no PIN is set
 *
 * Stored as a password hash in app_settings ('admin_pin_hash'); nobody can read it back.
 * There is no way to change it from the app. To set a new one, clear it in the database:
 *   DELETE FROM app_settings WHERE name = 'admin_pin_hash';
 * then open /bom and set it again.
 */

require __DIR__ . '/_lib.php';

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    json_ok(['pin_set' => admin_pin_set($pdo)]);
}
require_method('POST');

$pin = param('pin') ?? '';
$pin2 = param('pin2') ?? '';

if (!preg_match('~^\d{4,8}$~', $pin)) {
    json_fail('The PIN must be 4 to 8 digits.');
}
if (!hash_equals($pin, $pin2)) {
    json_fail('The two PINs are not the same. Type the same PIN twice.');
}

try {
    // INSERT (not upsert): the name is the primary key, so a second "set" — even at the same moment — fails
    $pdo->prepare("INSERT INTO app_settings (name, value, updated_at, updated_by) VALUES ('admin_pin_hash', ?, NOW(), ?)")
        ->execute([password_hash($pin, PASSWORD_DEFAULT), operator()]);
} catch (PDOException $e) {
    if (($e->errorInfo[1] ?? 0) === 1062) {
        json_fail('The admin PIN is already set. It can only be set once.', 403);
    }
    if (($e->errorInfo[1] ?? 0) === 1146) {
        json_fail('Table app_settings is missing. Run docs/migrations/2026-12-07-settings.sql first.', 500);
    }
    throw $e;
}

log_action($pdo, 'admin', 'setting', 'ok', 'Admin PIN set.');
json_ok(['pin_set' => true], 'Admin PIN set.');
