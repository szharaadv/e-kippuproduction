<?php
declare(strict_types=1);

/**
 * Shared helpers for all API endpoints (SPEC §4, §6).
 * Not reachable over HTTP (see api/.htaccess).
 */

require_once __DIR__ . '/../config/db.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-App-Version: ' . app_version());   // open pages reload themselves when this changes

set_exception_handler(function (Throwable $e): void {
    error_log('[e-moriawase] ' . $e);
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Server error. Please try again.']);
});

// Source stations. 'dest' = where Picking Yard sends (Leak Test / OP1) or, for Fabrikasi, who handles the request.
// Fabrikasi has no Picking Yard step: Fabrikasi → Moriawase Packing (receive, send back) → Fabrikasi confirms.
const STATIONS = [
    'leak' => ['label' => 'Leak Test', 'dest' => 'Moriawase Packing', 'sent_to' => 'Picking Yard & Moriawase Packing'],
    'op1'  => ['label' => 'OP1',       'dest' => 'Sub Assy',          'sent_to' => 'Picking Yard'],
    'fab'  => ['label' => 'Fabrikasi', 'dest' => 'Moriawase Packing', 'sent_to' => 'Moriawase Packing'],
];

// Final confirmation screen → source station. Also the request_logs location of that confirmation.
const DESTS = [
    'sub-assy'  => ['station' => 'op1',  'label' => 'Sub Assy'],
    'packing'   => ['station' => 'leak', 'label' => 'Packing'],
    'fabrikasi' => ['station' => 'fab',  'label' => 'Fabrikasi'],
];

// Where Moriawase Packing sends each line's parts (Send to …)
const MP_TARGET = ['leak' => 'Packing', 'fab' => 'Fabrikasi'];

// A station that only builds certain models: the Item Code must start with this (checked on every request)
const STATION_MODEL_PREFIX = ['fab' => 'YTG'];
// Admin switches (/admin, table app_settings). Values are '1' (on) / '0' (off).
const SETTINGS = [
    'leak_requires_op1' => [
        'label'   => 'Leak Test needs OP1 scan first',
        'help'    => 'ON: Leak Test only accepts a S/N that was already scanned at OP1 (order OP1 → Leak Test). '
                   . 'OFF: Leak Test and OP1 scan independently.',
        'default' => '0',
    ],
];
// Order lock: [station => [station that must have scanned the S/N first, admin switch that turns the lock on]]
// (engine goes OP1 → Leak Test; only enforced while the switch is ON).
const STATION_REQUIRES = ['leak' => ['op1', 'leak_requires_op1']];

// ---------- response ----------

function json_ok($data = null, string $message = ''): void
{
    echo json_encode(['ok' => true, 'data' => $data, 'message' => $message], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_fail(string $message, int $status = 422): void
{
    http_response_code($status);
    echo json_encode(['ok' => false, 'message' => $message], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// ---------- input ----------

function require_method(string $method): void
{
    if ($_SERVER['REQUEST_METHOD'] !== $method) {
        header('Allow: ' . $method);
        json_fail("Method not allowed. Use $method.", 405);
    }
}

/** Reads a parameter from query string, form body, or JSON body. */
/** Decoded JSON request body (empty array when the body isn't JSON). */
function json_body(): array
{
    static $json = null;
    if ($json === null) {
        $json = [];
        if (str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
            $decoded = json_decode((string)file_get_contents('php://input'), true);
            $json = is_array($decoded) ? $decoded : [];
        }
    }
    return $json;
}

function param(string $key, ?string $default = null): ?string
{
    $json = json_body();
    $v = $json[$key] ?? $_POST[$key] ?? $_GET[$key] ?? $default;
    if ($v === null || is_array($v)) {
        return $default;
    }
    $v = trim((string)$v);
    return $v === '' ? $default : $v;
}

function param_id(): int
{
    $id = param('id');
    if ($id === null || !ctype_digit($id)) {
        json_fail('Invalid request id.');
    }
    return (int)$id;
}

/**
 * Several request ids at once: JSON {"ids":[1,2]} or form ids[]=1&ids[]=2. Unique, 1..$max, else 422.
 * Returns null when no `ids` were sent (the caller then uses the single `id`).
 */
function param_ids(int $max): ?array
{
    $raw = json_body()['ids'] ?? $_POST['ids'] ?? null;
    if ($raw === null) {
        return null;
    }
    if (!is_array($raw) || !$raw) {
        json_fail('Select at least one request.');
    }
    $ids = [];
    foreach ($raw as $v) {
        if (!is_int($v) && !(is_string($v) && ctype_digit($v))) {
            json_fail('Invalid request id.');
        }
        $ids[(int)$v] = (int)$v;
    }
    if (count($ids) > $max) {
        json_fail("You can send at most $max at once.");
    }
    return array_values($ids);
}

/** Operator name. Placeholder until auth is decided (SPEC §8). */
function operator(): ?string
{
    $op = param('operator');
    return $op === null ? null : mb_substr($op, 0, 50);
}

// ---------- domain ----------

/**
 * Looks up S/Ns in the production plan (engine_master.production_plan). Returns cards in assembly_cards shape.
 * If an S/N appears on several plan dates, the latest plan wins.
 */
function plan_cards(array $serials): array
{
    try {
        $pdo = plan_db();
        if (!$pdo) {
            return [];
        }
        $in = implode(',', array_fill(0, count($serials), '?'));
        $st = $pdo->prepare('SELECT serial_number, item_code, sebango, plan_date, seq FROM `' . plan_table() . "`
                             WHERE serial_number IN ($in) ORDER BY plan_date DESC, id DESC");
        $st->execute($serials);
    } catch (PDOException $e) {
        error_log('[e-moriawase] production plan: ' . $e->getMessage());
        throw new DomainException('Cannot read the production plan database. Please contact IT.');
    }

    $cards = [];
    foreach ($st->fetchAll() as $p) {
        $sn = strtoupper($p['serial_number']);
        $cards[$sn] ??= [
            'serial_no'        => $sn,
            'item_code'        => $p['item_code'],
            'model_short'      => null,
            'sebango'          => $p['sebango'],
            'plan_date'        => $p['plan_date'],
            'process_division' => null,
            'seq'              => $p['seq'],
            'sales_order'      => null,
        ];
    }
    return array_values($cards);
}

/**
 * Barcode model vs card. The barcode carries a shortened model (TF85, TF85MR, TF150NL-PR2) while the
 * Item Code is longer (TF85MR, TF150NL-PRFM2): they match when the part before "-" of one starts with the other.
 */
function model_matches(string $model, array $card): bool
{
    if ($card['model_short'] !== null && $model === strtoupper($card['model_short'])) {
        return true;
    }
    $a = explode('-', $model)[0];
    $b = explode('-', strtoupper($card['item_code']))[0];
    return strlen($a) >= 3 && (str_starts_with($b, $a) || str_starts_with($a, $b));
}

/**
 * Splits a scanned barcode into upper-case parts.
 * Scanner prefix/suffix symbols around each part are ignored (".TF105N-L G1619K" → "TF105N-L", "G1619K").
 */
function barcode_tokens(string $raw): array
{
    $tokens = [];
    foreach (preg_split('/\s+/', strtoupper($raw)) as $t) {
        // keep inner "-" etc. (TF105N-L), drop symbols at the ends
        $t = preg_replace('/^[^A-Z0-9]+|[^A-Z0-9]+$/', '', $t);
        if ($t !== '') {
            $tokens[] = $t;
        }
    }
    return array_values(array_unique($tokens));
}

function card_source(): string
{
    return (app_config()['CARD_SOURCE'] ?? 'barcode') === 'master' ? 'master' : 'barcode';
}

/**
 * Barcode mode only accepts the Assembly Card barcode that starts with this prefix (".TF105N-L G1618K").
 * The card's other barcodes ("TF85 G1643J", S/N only, Sales Order) are rejected. '' = accept any.
 */
function barcode_prefix(): string
{
    return (string)(app_config()['BARCODE_PREFIX'] ?? '.');
}

/**
 * CARD_SOURCE = barcode: the card is built from the Model + S/N barcode alone (".TF105N-L G1618K").
 * Sebango, Plan Date, Seq etc. are unknown (null).
 */
function card_from_barcode(array $tokens, string $raw): ?array
{
    $prefix = barcode_prefix();
    $example = $prefix . 'TF105N-L G1618K';
    if ($prefix !== '' && !str_starts_with(trim($raw), $prefix)) {
        throw new DomainException("Wrong barcode. Scan the Model + S/N barcode that starts with \"$prefix\" (e.g. $example).");
    }
    if (count($tokens) !== 2) {
        throw new DomainException("Scan the Model + S/N barcode on the Assembly Card (e.g. $example).");
    }
    [$model, $sn] = $tokens;
    if (!preg_match('/^[A-Z][A-Z0-9-]{1,39}$/', $model) || !preg_match('/^(?=.*\d)[A-Z0-9]{4,20}$/', $sn)) {
        return null;
    }
    return [
        'serial_no'        => $sn,
        'item_code'        => $model,
        'model_short'      => $model,
        'sebango'          => null,
        'plan_date'        => null,
        'process_division' => null,
        'seq'              => null,
        'sales_order'      => null,
    ];
}

/** "O901 / G1643J" in messages, or "TF85MR / G1643J" when there is no Sebango (barcode mode). */
function part_tag(array $r): string
{
    return ($r['sebango'] ?: $r['item_code']) . ' / ' . $r['serial_no'];
}

/**
 * Reads an Assembly Card barcode and returns the card data, or null if not recognized.
 * CARD_SOURCE = barcode: Model + S/N barcode only, no master (see card_from_barcode()).
 * CARD_SOURCE = master: accepts Serial, Model + Serial or Sales Order; looks up the production plan first,
 * then the assembly_cards table (manual CSV import, also the only source with Sales Order).
 * Throws DomainException when the barcode is ambiguous or contradicts the data.
 */
function lookup_card(PDO $pdo, string $raw): ?array
{
    $tokens = barcode_tokens($raw);
    if (!$tokens) {
        return null;
    }
    if (card_source() === 'barcode') {
        return card_from_barcode($tokens, $raw);
    }
    $text = implode(' ', $tokens);

    // 1) a token is a serial number in the production plan
    $cards = plan_cards($tokens);

    // 2) ... or in the assembly_cards table
    if (!$cards) {
        $in = implode(',', array_fill(0, count($tokens), '?'));
        $st = $pdo->prepare("SELECT * FROM assembly_cards WHERE serial_no IN ($in)");
        $st->execute($tokens);
        $cards = $st->fetchAll();
    }

    // 3) the whole text is a sales order (assembly_cards only)
    if (!$cards) {
        $st = $pdo->prepare('SELECT * FROM assembly_cards WHERE sales_order = ?');
        $st->execute([$text]);
        $cards = $st->fetchAll();
    }

    if (!$cards) {
        return null;
    }
    if (count($cards) > 1) {
        throw new DomainException('Barcode matches more than one card. Scan the Serial barcode instead.');
    }
    $card = $cards[0];

    // Model + Serial barcode: the model must fit the card, so a wrong card is caught.
    $others = array_diff($tokens, [$card['serial_no']]);
    if ($others && count($tokens) === 2) {
        $model = reset($others);
        if (!model_matches($model, $card)) {
            throw new DomainException("Model $model on barcode does not match S/N {$card['serial_no']} ({$card['item_code']}).");
        }
    }

    return $card;
}

/**
 * Where the part currently is (SPEC §4). "" = sent on to its destination (can be confirmed there).
 * Leak Test: Picking Yard → Moriawase Packing (receive, then Send to Packing) → Packing.
 */
function location_of(array $r): string
{
    if ($r['station'] === 'fab') {
        // Fabrikasi line has no Picking Yard: the part is at Moriawase until Moriawase sends it back
        return $r['mp_status'] === 'dikirim' ? '' : 'Moriawase Packing';
    }
    if ($r['py_status'] !== 'dikirim') {
        return 'Picking Yard';
    }
    if ($r['station'] === 'leak' && $r['mp_status'] !== 'dikirim') {
        return 'Moriawase Packing';
    }
    return '';
}

/**
 * Stage of each hand-over, as shown on the screens (SPEC §4):
 *  py_stage   (Picking Yard):  waiting → delivery (sent) → delivered (received by Moriawase / Sub Assy)
 *  mp_stage   (Moriawase, Leak Test + Fabrikasi): in_progress → ready → sent
 *             Leak Test: in_progress = own parts not prepared and/or Picking Yard parts not received yet
 *                        (two parallel tasks); ready = both done → Send to Packing
 *             Fabrikasi: in_progress = parts not prepared yet; ready = prepared → Send to Fabrikasi
 *                        (no parts arrive at Moriawase on this line, so there is no Receive step)
 *  py_stage is null for Fabrikasi (no Picking Yard).
 *  dest_stage (Packing / Sub Assy): upstream (not sent on yet, hidden there) → delivery → delivered
 */
function py_stage(array $r): ?string
{
    if ($r['station'] === 'fab') {
        return null;
    }
    if ($r['py_status'] !== 'dikirim') {
        return 'waiting';
    }
    $got = $r['station'] === 'leak' ? in_array($r['mp_status'], ['diterima', 'dikirim'], true) : $r['dest_status'] === 'diterima';
    return $got ? 'delivered' : 'delivery';
}

function mp_stage(array $r): ?string
{
    if (!isset(MP_TARGET[$r['station']])) {
        return null;
    }
    if ($r['mp_status'] === 'dikirim') {
        return 'sent';
    }
    if ($r['station'] === 'fab') {
        return $r['mp_prep_status'] === 'siap' ? 'ready' : 'in_progress';
    }
    return $r['mp_status'] === 'diterima' && $r['mp_prep_status'] === 'siap' ? 'ready' : 'in_progress';
}

function dest_stage(array $r): string
{
    if ($r['dest_status'] === 'diterima') {
        return 'delivered';
    }
    return location_of($r) === '' ? 'delivery' : 'upstream';
}

function fetch_request(PDO $pdo, int $id, bool $lock = false): ?array
{
    $st = $pdo->prepare('SELECT * FROM requests WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''));
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function hm(?string $dt): string
{
    return $dt ? substr($dt, 11, 5) : '';
}

/** For messages: "13:31" when it happened today, "19-Nov 13:31" when on an earlier day. */
function when_text(?string $dt): string
{
    if (!$dt) {
        return '';
    }
    return substr($dt, 0, 10) === date('Y-m-d') ? hm($dt) : date('d-M', strtotime($dt)) . ' ' . hm($dt);
}

/** "2026-07-16" → "16-Jul-2026"; null (no master) → null */
function date_label(?string $d): ?string
{
    return $d ? date('d-M-Y', strtotime($d)) : null;
}

/** Card row → API shape */
function format_card(array $c, string $raw = ''): array
{
    return [
        'serial_no'        => $c['serial_no'],
        'item_code'        => $c['item_code'],
        'model_short'      => $c['model_short'],
        'sebango'          => $c['sebango'],
        'plan_date'        => $c['plan_date'],
        'plan_date_label'  => date_label($c['plan_date']),
        'process_division' => $c['process_division'],
        'seq'              => $c['seq'] === null ? null : (int)$c['seq'],
        'sales_order'      => $c['sales_order'],
        'barcode_raw'      => $raw,
    ];
}

/** Request row → API shape */
function format_request(array $r): array
{
    $s = STATIONS[$r['station']];
    return [
        'id'                => (int)$r['id'],
        'station'           => $r['station'],
        'station_label'     => $s['label'],
        'dest_label'        => $s['dest'],
        'mp_target'         => MP_TARGET[$r['station']] ?? null,   // Moriawase sends to: Packing / Fabrikasi
        'serial_no'         => $r['serial_no'],
        'item_code'         => $r['item_code'],
        'sebango'           => $r['sebango'],
        'plan_date'         => $r['plan_date'],
        'plan_date_label'   => date_label($r['plan_date']),
        'requested_at'      => $r['requested_at'],
        'requested_time'    => hm($r['requested_at']),
        'requested_by'      => $r['requested_by'],
        'py_status'         => $r['py_status'],
        'py_sent_at'        => $r['py_sent_at'],
        'py_sent_time'      => hm($r['py_sent_at']),
        'mp_status'         => $r['mp_status'],
        'mp_received_at'    => $r['mp_received_at'],
        'mp_received_time'  => hm($r['mp_received_at']),
        'mp_prep_status'    => $r['mp_prep_status'],
        'mp_prepared_at'    => $r['mp_prepared_at'],
        'mp_prepared_time'  => hm($r['mp_prepared_at']),
        'mp_sent_at'        => $r['mp_sent_at'],
        'mp_sent_time'      => hm($r['mp_sent_at']),
        'dest_status'       => $r['dest_status'],
        'dest_confirmed_at' => $r['dest_confirmed_at'],
        'dest_confirmed_time' => hm($r['dest_confirmed_at']),
        'location'          => location_of($r),
        'py_stage'          => py_stage($r),
        'mp_stage'          => mp_stage($r),
        'dest_stage'        => dest_stage($r),
    ];
}

/** Writes one row to request_logs (SPEC §4 rule 5). */
function log_action(PDO $pdo, string $location, string $action, string $result, ?string $message = null,
                    ?int $requestId = null, ?string $barcode = null): void
{
    $st = $pdo->prepare('INSERT INTO request_logs (request_id, location, action, result, message, barcode_raw, operator)
                         VALUES (?, ?, ?, ?, ?, ?, ?)');
    $st->execute([
        $requestId,
        $location,
        $action,
        $result,
        $message === null ? null : mb_substr($message, 0, 255),
        $barcode === null ? null : mb_substr($barcode, 0, 100),
        operator(),
    ]);
}

/** Logs a rejection (outside any open transaction) and returns 422. */
function reject(PDO $pdo, string $location, string $action, string $message, ?int $requestId = null, ?string $barcode = null): void
{
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    log_action($pdo, $location, $action, 'rejected', $message, $requestId, $barcode);
    json_fail($message);
}

// ---------- admin settings (/admin) ----------

/**
 * All admin switches: [name => ['value' => '1'|'0', 'updated_at' => ?, 'updated_by' => ?]].
 * Before migration 2026-12-07-settings.sql has run (no app_settings table) every switch uses its default,
 * so the app keeps working.
 */
function settings_all(PDO $pdo): array
{
    $out = [];
    foreach (SETTINGS as $name => $s) {
        $out[$name] = ['value' => $s['default'], 'updated_at' => null, 'updated_by' => null];
    }
    try {
        foreach ($pdo->query('SELECT name, value, updated_at, updated_by FROM app_settings') as $r) {
            if (isset($out[$r['name']])) {
                $out[$r['name']] = ['value' => $r['value'], 'updated_at' => $r['updated_at'], 'updated_by' => $r['updated_by']];
            }
        }
    } catch (PDOException $e) {
        // table missing → defaults
    }
    return $out;
}

function setting_on(PDO $pdo, string $name): bool
{
    return (settings_all($pdo)[$name]['value'] ?? '0') === '1';
}

/** Store one app_settings value, creating the row the first time. */
function setting_put(PDO $pdo, string $name, string $value): void
{
    $pdo->prepare('INSERT INTO app_settings (name, value, updated_at) VALUES (?, ?, NOW())
                   ON DUPLICATE KEY UPDATE value = VALUES(value), updated_at = NOW()')
        ->execute([$name, $value]);
}

/**
 * One value from app_settings that is not an on/off switch (TV countdown: prep_target_min, prep_warn_min).
 * Returns $default while the row — or the whole table — is missing, so the app keeps working.
 */
function setting_value(PDO $pdo, string $name, string $default): string
{
    try {
        $st = $pdo->prepare('SELECT value FROM app_settings WHERE name = ?');
        $st->execute([$name]);
        $v = $st->fetchColumn();
    } catch (PDOException $e) {
        return $default;   // table missing: migration 2026-12-07-settings.sql has not run
    }
    return $v === false || $v === '' ? $default : (string)$v;
}

// ---------- the engine Picking Yard is preparing, and its Preparing Time ----------
// Opening a picking list at /leaktest/py (the "Send to …" button on the queue card) is the moment
// work on that engine starts: the TV screens switch to it and the countdown starts from zero, on
// the TV and on the tablet at once (docs/tv-screens.md §5.1b). One engine stands in front of racks
// 27-29 at a time, so the pair of settings below is enough — no column was added to requests.

/**
 * Remember which engine is being prepared, and since when. Written only when the engine really
 * changes: the tablet reloads the same picking list while the picker works, and rewriting the row
 * every time would keep pushing the countdown back to the full target.
 */
function tv_engine_set(PDO $pdo, int $id): void
{
    if ((int)setting_value($pdo, 'tv_engine_id', '0') === $id) {
        return;
    }
    setting_put($pdo, 'tv_engine_id', (string)$id);
    setting_put($pdo, 'tv_engine_at', date('Y-m-d H:i:s'));
}

/** When this engine's picking list was opened, or null when it is not the one being prepared. */
function tv_engine_since(PDO $pdo, int $id): ?string
{
    if ($id <= 0 || (int)setting_value($pdo, 'tv_engine_id', '0') !== $id) {
        return null;
    }
    $at = setting_value($pdo, 'tv_engine_at', '');
    return $at !== '' ? $at : null;
}

/**
 * Preparing Time: the same countdown on the 43" TV and on the picker's tablet, so both show one
 * number. prep_target_min / prep_warn_min live in app_settings
 * (docs/migrations/2026-12-22-tv-screens.sql), so the thresholds change without a release.
 * The screens count the seconds down themselves between polls; `warn` is where they recolour.
 */
function prep_timer(PDO $pdo, string $startedAt): array
{
    $target = max(1, (int)setting_value($pdo, 'prep_target_min', '5'));
    $warn   = max(0, (int)setting_value($pdo, 'prep_warn_min', '2'));
    $left   = $target * 60 - (time() - strtotime($startedAt));

    return [
        'seconds'   => $left,
        'remaining' => prep_mmss($left),
        'status'    => $left <= 0 ? 'late' : ($left <= $warn * 60 ? 'warning' : 'normal'),
        'target'    => $target,
        'warn'      => $warn * 60,
    ];
}

/** 300 -> "5:00", -32 -> "-0:32" (minutes may go past 59). */
function prep_mmss(int $s): string
{
    $sign = $s < 0 ? '-' : '';
    $s = abs($s);
    return $sign . intdiv($s, 60) . ':' . str_pad((string)($s % 60), 2, '0', STR_PAD_LEFT);
}
// ---------- admin PIN (set once from /bom, api/admin_pin.php) ----------

const ADMIN_PIN_NOT_SET = 'Admin PIN is not set yet — open Master BOM (/bom) to set it.';

/** Hash of the admin PIN (app_settings 'admin_pin_hash'), or null while it is not set yet. */
function admin_pin_hash(PDO $pdo): ?string
{
    try {
        $h = $pdo->query("SELECT value FROM app_settings WHERE name = 'admin_pin_hash'")->fetchColumn();
    } catch (PDOException $e) {
        return null;   // table missing: migration 2026-12-07-settings.sql has not run
    }
    return $h === false || $h === '' ? null : (string)$h;
}

function admin_pin_set(PDO $pdo): bool
{
    return admin_pin_hash($pdo) !== null;
}

/** True when $pin is the admin PIN. A wrong PIN waits 0.8 s to slow down guessing. */
function admin_pin_ok(PDO $pdo, string $pin): bool
{
    $h = admin_pin_hash($pdo);
    if ($h !== null && $pin !== '' && password_verify($pin, $h)) {
        return true;
    }
    usleep(800000);
    return false;
}

// ---------- shared actions (used by several endpoints) ----------

/**
 * Rule 1: create a request from a scan at Leak Test / OP1 / Fabrikasi.
 * Rejects (422 + log) an unknown barcode or an S/N already requested from the same station.
 * @return array{0: array, 1: string}  [request row, message]
 */
function create_request(PDO $pdo, string $station, ?string $barcode): array
{
    if ($barcode === null) {
        reject($pdo, $station, 'create', 'Scan or type a barcode first.');
    }
    try {
        $card = lookup_card($pdo, $barcode);
    } catch (DomainException $e) {
        reject($pdo, $station, 'create', $e->getMessage(), null, $barcode);
    }
    if (!$card) {
        reject($pdo, $station, 'create', 'Barcode not recognized. Scan the Assembly Card barcode again.', null, $barcode);
    }

    $label = STATIONS[$station]['label'];
    $prefix = STATION_MODEL_PREFIX[$station] ?? null;
    if ($prefix !== null && !str_starts_with(strtoupper($card['item_code']), $prefix)) {
        reject($pdo, $station, 'create',
            "$label only accepts $prefix models — {$card['item_code']} S/N {$card['serial_no']} is not a $prefix model.", null, $barcode);
    }
    $dupMsg = "S/N {$card['serial_no']} has already been requested from $label.";

    $st = $pdo->prepare('SELECT id FROM requests WHERE station = ? AND serial_no = ?');
    $st->execute([$station, $card['serial_no']]);
    if ($id = $st->fetchColumn()) {
        reject($pdo, $station, 'create', $dupMsg, (int)$id, $barcode);
    }

    [$before, $switch] = STATION_REQUIRES[$station] ?? [null, null];
    if ($before !== null && setting_on($pdo, $switch)) {
        $st = $pdo->prepare('SELECT id FROM requests WHERE station = ? AND serial_no = ?');
        $st->execute([$before, $card['serial_no']]);
        if (!$st->fetchColumn()) {
            $prev = STATIONS[$before]['label'];
            reject($pdo, $station, 'create',
                "S/N {$card['serial_no']} has not been scanned at $prev yet — scan it at $prev first, then at $label.", null, $barcode);
        }
    }

    try {
        $st = $pdo->prepare('INSERT INTO requests
            (station, serial_no, item_code, sebango, plan_date, barcode_raw, requested_by, mp_status, mp_prep_status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $st->execute([
            $station,
            $card['serial_no'],
            $card['item_code'],
            $card['sebango'],
            $card['plan_date'],
            mb_substr($barcode, 0, 100),
            operator(),
            isset(MP_TARGET[$station]) ? 'menunggu' : null,   // Leak Test: PY parts not received yet; Fabrikasi: not sent yet
            isset(MP_TARGET[$station]) ? 'belum' : null,      // Leak Test + Fabrikasi: Moriawase prepares its own parts
        ]);
    } catch (PDOException $e) {
        // Two tablets scanning the same card at the same moment: the unique key wins.
        if ($e->getCode() === '23000') {
            reject($pdo, $station, 'create', $dupMsg, null, $barcode);
        }
        throw $e;
    }

    $id = (int)$pdo->lastInsertId();
    $msg = 'Request ' . part_tag($card) . " from $label sent to " . STATIONS[$station]['sent_to'] . '.';
    log_action($pdo, $station, 'create', 'ok', $msg, $id, $barcode);
    return [format_request(fetch_request($pdo, $id)), $msg];
}

/**
 * Rule 4: confirm receipt at the final station (Sub Assy / Packing / Fabrikasi), by barcode or by request id.
 *  - find request with the same S/N from the matching station, and a compatible model (TF85 ≈ TF85MR)
 *  - not found        → "has no request from {station} yet"
 *  - location != ""   → "Model X S/N Y is still at {location} — cannot be confirmed at {dest} yet."
 *  - already received → "already confirmed received ({time})"
 * @return array{0: array, 1: string}  [request row, message]
 */
function confirm_request(PDO $pdo, string $dest, ?string $barcode, ?int $id): array
{
    $station = DESTS[$dest]['station'];
    $place = DESTS[$dest]['label'];
    $srcLabel = STATIONS[$station]['label'];

    $pdo->beginTransaction();
    if ($barcode !== null) {
        try {
            $card = lookup_card($pdo, $barcode);
        } catch (DomainException $e) {
            reject($pdo, $dest, 'confirm', $e->getMessage(), null, $barcode);
        }
        if (!$card) {
            reject($pdo, $dest, 'confirm', 'Barcode not recognized. Scan the Assembly Card again.', null, $barcode);
        }
        $tag = "Model {$card['item_code']} S/N {$card['serial_no']}";
        // Find by S/N, then check the model. Barcodes of the same card can carry a shorter or longer model
        // (TF85 vs TF85MR), so the model must be compatible rather than identical.
        $st = $pdo->prepare('SELECT * FROM requests WHERE station = ? AND serial_no = ? FOR UPDATE');
        $st->execute([$station, $card['serial_no']]);
        $r = $st->fetch();
        if (!$r) {
            reject($pdo, $dest, 'confirm', "$tag has no request from $srcLabel yet.", null, $barcode);
        }
        if ($card['item_code'] !== $r['item_code']
            && !model_matches($card['item_code'], ['model_short' => null, 'item_code' => $r['item_code']])) {
            reject($pdo, $dest, 'confirm',
                "$tag does not match the request from $srcLabel (Model {$r['item_code']} S/N {$r['serial_no']}).",
                (int)$r['id'], $barcode);
        }
    } elseif ($id !== null) {
        $r = fetch_request($pdo, $id, true);
        if (!$r || $r['station'] !== $station) {
            reject($pdo, $dest, 'confirm', "Request not found for $place.", $r ? $id : null);
        }
    } else {
        $pdo->rollBack();
        json_fail('Scan the Assembly Card barcode first.');
    }

    $id = (int)$r['id'];
    $tag = "Model {$r['item_code']} S/N {$r['serial_no']}";
    $loc = location_of($r);
    if ($loc !== '') {
        reject($pdo, $dest, 'confirm', "$tag is still at $loc — cannot be confirmed at $place yet.", $id, $barcode);
    }
    if ($r['dest_status'] === 'diterima') {
        reject($pdo, $dest, 'confirm', "$tag was already confirmed received (" . when_text($r['dest_confirmed_at']) . ').', $id, $barcode);
    }

    $pdo->prepare("UPDATE requests SET dest_status = 'diterima', dest_confirmed_at = NOW(), dest_confirmed_by = ? WHERE id = ?")
        ->execute([operator(), $id]);
    $pdo->commit();

    $msg = "$tag confirmed received at $place.";
    log_action($pdo, $dest, 'confirm', 'ok', $msg, $id, $barcode);
    return [format_request(fetch_request($pdo, $id)), $msg];
}

// ---------- picking list (Picking Yard, Leak Test requests) ----------

/** Stops with 403 unless the request carries the right admin PIN (header X-Admin-Pin, or param `pin`). */
function require_admin_pin(PDO $pdo): void
{
    if (!admin_pin_set($pdo)) {
        json_fail(ADMIN_PIN_NOT_SET, 403);
    }
    $pin = (string)($_SERVER['HTTP_X_ADMIN_PIN'] ?? param('pin') ?? '');   // header: keeps the PIN out of URLs and access logs
    if (!admin_pin_ok($pdo, $pin)) {
        json_fail('Wrong admin PIN.', 403);
    }
}

/** Leak Test requests need every BOM part ticked before Picking Yard can send. OP1 has no BOM (yet). */
function needs_picking(array $r): bool
{
    return $r['station'] === 'leak';
}

/**
 * Splits a Moriawase locator, "P04-R28/U3/T1/B": R = rack number, U = box along the rack, T = level
 * (4 = top, 1 = bottom), letter = position in the box. Null when empty or in another format.
 */
function parse_locator(?string $loc): ?array
{
    if (!preg_match('~R(\d+)/U(\d+)/T(\d+)/([A-Z]+)$~i', (string)$loc, $m)) {
        return null;
    }
    return ['rack' => (int)$m[1], 'box' => (int)$m[2], 'level' => (int)$m[3], 'pos' => strtoupper($m[4])];
}

/**
 * BOM parts of this request's model with their ticked state, in walking order: rack, box, level, position
 * of the Moriawase locator; parts without one come last.
 * The model must be exactly the BOM's model: TF70-IV and TF70L-IV are different lists. Empty = no BOM.
 */
function pick_parts(PDO $pdo, array $r): array
{
    $st = $pdo->prepare('SELECT b.parts_code, b.description, b.locator, b.locator_mp, b.pic, b.qty, p.picked_at
                         FROM bom_parts b
                         LEFT JOIN request_picks p ON p.request_id = ? AND p.parts_code = b.parts_code
                         WHERE b.item_code = ?
                         ORDER BY b.parts_code');
    $st->execute([$r['id'], $r['item_code']]);
    $parts = array_map(fn($p) => [
        'parts_code'  => $p['parts_code'],
        'description' => $p['description'],
        'locator'     => $p['locator'],
        'locator_mp'  => $p['locator_mp'],
        'place'       => parse_locator($p['locator_mp']),
        'pic'         => $p['pic'],
        'qty'         => $p['qty'] === null ? null : (int)$p['qty'],   // null = still to fill in at /bom
        'picked'      => $p['picked_at'] !== null,
        'picked_time' => hm($p['picked_at']),
    ], $st->fetchAll());
    $key = fn($p) => $p['place'] ? [0, ...array_values($p['place'])] : [1, 0, 0, 0, ''];
    usort($parts, fn($a, $b) => $key($a) <=> $key($b));   // stable: ties stay in parts_code order
    return $parts;
}

function no_bom_message(array $r): string
{
    return "BOM not found for model {$r['item_code']} — it cannot be sent until the BOM is imported.";
}
