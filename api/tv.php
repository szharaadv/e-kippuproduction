<?php
declare(strict_types=1);

/**
 * GET api/tv.php?view=rack|center[&demo=1]
 * Read-only data for the two TV screens in the rack area (docs/tv-screens.md).
 *
 *   view=rack    43" screen: the engine being prepared + the parts still to pick in racks 27/28/29.
 *   view=center  32" screen: one summary box per rack, the outstanding queue and today's shipments.
 *   demo=1       the dummy data of the design, so a TV can be hung and aimed before the line runs.
 *
 * Nothing here changes data, and no new table was needed: the rack and the U#T# code come from
 * bom_parts.locator_mp (P04-R28/U3/T1/B) and the progress from request_picks.
 */

require __DIR__ . '/_lib.php';
require_method('GET');

// The three racks the TV screens show. Parts in any other rack (R8/R10/R11/R15) and parts without a
// Moriawase locator are left out on purpose (decision Dec 2026) — the picker still sees them all on
// the tablet at /leaktest/py/pick, so no part drops out of the workflow.
const TV_RACKS = [27, 28, 29];

$view = param('view', 'rack');
if (!in_array($view, ['rack', 'center'], true)) {
    json_fail('Unknown view. Use view=rack or view=center.');
}

$demo = (string)param('demo', '');
if ($demo === '1' || $demo === 'empty') {
    json_ok(tv_demo($view, $demo === 'empty'));
}

$pdo = db();
$current = tv_current_request($pdo);
$parts   = $current ? pick_parts($pdo, $current) : [];

json_ok($view === 'rack'
    ? tv_rack_data($pdo, $current, $parts)
    : tv_center_data($pdo, $current, $parts));

// ---------- the engine the rack area is working on ----------

/**
 * One engine at a time stands in front of racks 27–29 (decision Dec 2026), so both TVs show the same one:
 * the Leak Test request Picking Yard has not sent yet that someone is actually picking (newest tick),
 * or else the one that has waited longest. Null when there is nothing to prepare.
 */
/**
 * The engine the picker chose, by opening its picking list at /leaktest/py/pick (api/pick_list.php
 * stores the id). Deliberately not a guess from the queue: before anyone picks up a job the rack
 * area has nothing to prepare, and a TV naming an engine nobody started would send people to the
 * wrong rack. Once it is sent on to Moriawase Packing the row stops matching and the TV goes quiet.
 */
function tv_current_request(PDO $pdo): ?array
{
    $id = (int)setting_value($pdo, 'tv_engine_id', '0');
    if ($id <= 0) {
        return null;
    }
    $st = $pdo->prepare("SELECT * FROM requests WHERE id = ? AND station = 'leak' AND py_status = 'menunggu'");
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** How many Leak Test requests are still waiting, so a quiet screen can say why it is quiet. */
function tv_waiting_count(PDO $pdo): int
{
    $st = $pdo->prepare("SELECT COUNT(*) FROM requests WHERE station = 'leak' AND py_status = 'menunggu'");
    $st->execute();
    return (int)$st->fetchColumn();
}

/** Parts of one rack, in walking order (pick_parts already sorted them by rack, box, level, position). */
function tv_parts_in_rack(array $parts, int $rack): array
{
    return array_values(array_filter($parts, fn($p) => $p['place'] && $p['place']['rack'] === $rack));
}

// ---------- 43" screen: what is still to be picked ----------

function tv_rack_data(PDO $pdo, ?array $r, array $parts): array
{
    $racks = [];
    foreach (TV_RACKS as $no) {
        // Only what is still to pick: a part disappears from the TV as soon as the picker ticks it.
        $todo = array_filter(tv_parts_in_rack($parts, $no), fn($p) => !$p['picked']);
        $racks[] = [
            'no'    => (string)$no,
            'items' => array_values(array_map(fn($p) => [
                'loc'      => 'U' . $p['place']['box'] . 'T' . $p['place']['level'],
                'partNo'   => $p['parts_code'],
                'partName' => $p['description'],
                'qty'      => $p['qty'],                 // null = still to fill in at /bom
            ], $todo)),
        ];
    }

    return [
        'demo'    => false,
        'engine'  => $r ? ['model' => $r['item_code'], 'serial' => $r['serial_no']] : null,
        'timer'   => $r ? prep_timer($pdo, tv_prep_start($pdo, $r)) : null,
        'waiting' => $r ? 0 : tv_waiting_count($pdo),   // nothing chosen: say how many are queued
        'racks'   => $racks,
    ];
}

/**
 * Preparing Time starts when the picker opened this engine at /leaktest/py, not when Packing asked
 * for it: waiting in the queue is not preparing, and the picker would inherit a countdown already
 * half gone. prep_timer() itself is in api/_lib.php, because the tablet shows the same number.
 * The fallback keeps an engine chosen before tv_engine_at existed from showing a blank timer.
 */
function tv_prep_start(PDO $pdo, array $r): string
{
    return tv_engine_since($pdo, (int)$r['id']) ?? $r['requested_at'];
}

// ---------- 32" screen: summary, queue, shipments ----------

function tv_center_data(PDO $pdo, ?array $r, array $parts): array
{
    $racks = [];

    foreach (TV_RACKS as $no) {
        $here   = tv_parts_in_rack($parts, $no);
        $picked = count(array_filter($here, fn($p) => $p['picked']));
        $pcs    = array_sum(array_map(fn($p) => (int)$p['qty'], $here));   // qty not filled in yet counts as 0

        // What is still to pick (revisi 23 Des 2026): the number on the card counts down with every
        // tick on the tablet, so from across the area the rack says how much work is left in it,
        // not how big the job was. $pcs stays as the "dari ... pcs" line underneath.
        $left = array_sum(array_map(
            fn($p) => (int)$p['qty'],
            array_filter($here, fn($p) => !$p['picked'])
        ));

        // Rack status: everything ticked = OK, something ticked = PROSES, nothing yet = BELUM.
        // A rack this engine needs nothing from shows "–" and is not counted as a finished rack.
        $status = !$here ? 'kosong' : ($picked === count($here) ? 'ok' : ($picked > 0 ? 'proses' : 'belum'));

        $racks[] = [
            'no'     => (string)$no,
            'pcs'    => $pcs,
            'left'   => $left,
            'parts'  => count($here),
            'picked' => $picked,
            'status' => $status,
        ];
    }

    $open = tv_sent_open($pdo);
    $done = tv_sent_done_today($pdo);

    return [
        'demo'      => false,
        // One engine stands in front of racks 27-29, so its model and serial go in one bar above them
        'engine'    => $r ? ['model' => $r['item_code'], 'serial' => $r['serial_no']] : null,
        'racks'     => $racks,
        'queue'     => tv_queue($pdo, $r ? (int)$r['id'] : 0),
        'sentToday' => $open,
        'sentCount' => count($open),
        'doneToday' => $done,
        'doneCount' => count($done),
    ];
}

/**
 * Demo rows in two piles: [still on the way, finished]. The live screen asks the database the same
 * question in two queries, which is what tv_sent_open() and tv_sent_done_today() below are for.
 */
function tv_split_sent(array $rows): array
{
    $open = $done = [];
    foreach ($rows as $row) {
        if ($row['moriawase'] !== '' && $row['packing'] !== '') {
            $done[] = $row;
        } else {
            $open[] = $row;
        }
    }
    return [$open, $done];
}

/**
 * Engines already requested and still waiting for the rack area, longest wait first. There is no
 * date filter and there never was: a request nobody has started does not stop waiting at midnight.
 * Since 24 Des 2026 one from an earlier day says so - day carries its date, like the two shipment
 * cards, so an hour on its own cannot be read as this morning's request.
 * The engine on the rack screen is left out — it is being prepared, not queued.
 */
function tv_queue(PDO $pdo, int $currentId): array
{
    $st = $pdo->prepare('SELECT item_code, serial_no, requested_at
                         FROM requests
                         WHERE station = ? AND py_status = ? AND id <> ?
                         ORDER BY requested_at ASC');
    $st->execute(['leak', 'menunggu', $currentId]);
    return array_map(fn($q) => [
        'model'  => $q['item_code'],
        'serial' => $q['serial_no'],
        'time'   => hm($q['requested_at']),
        'day'    => substr((string)$q['requested_at'], 0, 10) === date('Y-m-d')
            ? ''
            : date('d-M', strtotime((string)$q['requested_at'])),
    ], $st->fetchAll());
}

/**
 * One shipment as the two cards draw it: the hour it left the rack area and the two hours somebody
 * took it in. An hour that is not there yet comes back empty and the screen shows a dash.
 *
 * Three date tags go with those three hours, and each is empty when there is nothing to say:
 *  - sentDay      the day it was sent, when that was not today
 *  - moriawaseDay \ the day somebody took it in, when that was NOT the day it was sent: an hour on
 *  - packingDay   / its own would read as the same afternoon when it was really the next morning
 * Only a day that differs is shown, so an ordinary same-day shipment stays four plain hours.
 */
function tv_sent_row(array $s): array
{
    $sent    = (string)$s['py_sent_at'];
    $sentDay = substr($sent, 0, 10);
    // The day each receive happened, but only when it is not the day the engine was sent
    $crossed = fn(?string $dt) => $dt && substr($dt, 0, 10) !== $sentDay
        ? date('d-M', strtotime($dt))
        : '';

    return [
        'model'        => $s['item_code'],
        'serial'       => $s['serial_no'],
        'sentAt'       => hm($sent),
        'sentDay'      => $sentDay === date('Y-m-d') ? '' : date('d-M', strtotime($sent)),
        'moriawase'    => hm($s['mp_received_at']),      // Moriawase Packing took it in
        'moriawaseDay' => $crossed($s['mp_received_at']),
        'packing'      => hm($s['dest_confirmed_at']),   // Packing took it in (dest of a leak request)
        'packingDay'   => $crossed($s['dest_confirmed_at']),
    ];
}

/**
 * The "Sudah Dikirim" card: everything Picking Yard has sent that is NOT yet with both stations,
 * whatever day it went out (24 Des 2026). An engine that nobody took in does not stop being
 * outstanding at midnight, so these rows stay on the screen until the two hours are filled in -
 * that is the whole point of the card. Oldest first: row 1 is the one that has waited longest.
 */
function tv_sent_open(PDO $pdo): array
{
    $st = $pdo->prepare('SELECT item_code, serial_no, py_sent_at, mp_received_at, dest_confirmed_at
                         FROM requests
                         WHERE station = ? AND py_status = ?
                           AND (mp_received_at IS NULL OR dest_confirmed_at IS NULL)
                         ORDER BY py_sent_at ASC');
    $st->execute(['leak', 'dikirim']);
    return array_map('tv_sent_row', $st->fetchAll());
}

/**
 * The "Selesai" card: what went all the way through TODAY - counted by the hour Packing took it in,
 * not by the hour it was sent, so an engine sent yesterday and finished this morning moves from one
 * card to the other instead of disappearing from both. First one finished today is row 1.
 */
function tv_sent_done_today(PDO $pdo): array
{
    $st = $pdo->prepare('SELECT item_code, serial_no, py_sent_at, mp_received_at, dest_confirmed_at
                         FROM requests
                         WHERE station = ? AND py_status = ?
                           AND mp_received_at IS NOT NULL AND dest_confirmed_at IS NOT NULL
                           AND DATE(dest_confirmed_at) = CURDATE()
                         ORDER BY dest_confirmed_at ASC');
    $st->execute(['leak', 'dikirim']);
    return array_map('tv_sent_row', $st->fetchAll());
}

// ---------- demo data (?demo=1) ----------

/**
 * The dummy data of docs/tv-screens.md. The screens draw a "DATA DUMMY" badge whenever demo is true,
 * so a TV showing made-up numbers can never be mistaken for the real board.
 * $empty = the "nothing requested" screen (docs/tv-screens-32-revisi.md section 4).
 */
function tv_demo(string $view, bool $empty = false): array
{
    $p = fn(string $loc, string $no, string $name, int $qty) =>
        ['loc' => $loc, 'partNo' => $no, 'partName' => $name, 'qty' => $qty];

    if ($view === 'rack') {
        if ($empty) {
            return ['demo' => true, 'engine' => null, 'timer' => null, 'waiting' => 0,
                    'racks' => array_map(fn($n) => ['no' => (string)$n, 'items' => []], TV_RACKS)];
        }
        return [
            'demo'    => true,
            'engine'  => ['model' => 'TF85MLY', 'serial' => '3RN58S2'],
            'timer'   => ['seconds' => 300, 'remaining' => '5:00', 'status' => 'normal', 'target' => 5, 'warn' => 120],
            'waiting' => 0,
            'racks'  => [
                ['no' => '27', 'items' => [
                    $p('U1T1', 'TF-27101-0110', 'Cylinder Head Gasket', 2),
                    $p('U1T3', 'TF-27104-0220', 'Valve Cover Packing', 1),
                    $p('U2T2', 'TF-27220-0031', 'Oil Seal Front', 2),
                    $p('U3T1', 'TF-27311-0450', 'Bracket Assy Fuel Pipe', 1),
                    $p('U4T4', 'TF-27540-0102', 'Clamp Hose 25mm', 6),
                ]],
                ['no' => '28', 'items' => [
                    $p('U5T1', 'TF-28010-1100', 'Fuel Filter Element', 1),
                    $p('U5T2', 'TF-28044-0210', 'Injection Pipe No.1', 1),
                    $p('U4T2', 'TF-28101-3300', 'Air Cleaner Element', 1),
                    $p('U3T3', 'TF-28330-0075', 'Governor Spring', 2),
                    $p('U2T4', 'TF-28712-0640', 'Washer Copper 14mm', 11),
                ]],
                ['no' => '29', 'items' => [
                    $p('U1T2', 'TF-29150-0088', 'Starter Motor Bolt', 3),
                    $p('U1T4', 'TF-29201-0410', 'Harness Clip', 2),
                    $p('U2T1', 'TF-29330-0520', 'Alternator Belt', 1),
                    $p('U2T3', 'TF-29418-0160', 'Nut Flange M10', 1),
                ]],
            ],
        ];
    }

    // Oldest first, same as the live queries. Three are through every station and three are not,
    // and the oldest of those three went out YESTERDAY - still outstanding, so it is still on the
    // card, with its date next to the hour.
    $yd = date('d-M', strtotime('-1 day'));
    $td = date('d-M');
    $row = fn(array $r) => $r + ['sentDay' => '', 'moriawaseDay' => '', 'packingDay' => ''];
    [$open, $done] = tv_split_sent(array_map($row, [
        // sent yesterday, nobody has taken it in yet
        ['model' => 'TF95ML',   'serial' => '8WX22N4', 'sentAt' => '16:12', 'sentDay' => $yd, 'moriawase' => '', 'packing' => ''],
        // sent yesterday evening, Moriawase took it in this morning: both days are worth showing
        ['model' => 'TF105WL',  'serial' => '9ZY40P6', 'sentAt' => '17:40', 'sentDay' => $yd,
         'moriawase' => '06:30', 'moriawaseDay' => $td, 'packing' => ''],
        ['model' => 'TF120MH',  'serial' => '4SD12G1', 'sentAt' => '06:48', 'moriawase' => '06:55', 'packing' => '07:02'],
        ['model' => 'TF70L-IV', 'serial' => '1PQ07A2', 'sentAt' => '07:05', 'moriawase' => '07:11', 'packing' => '07:19'],
        ['model' => 'TF85MH',   'serial' => '3RN58Q7', 'sentAt' => '07:22', 'moriawase' => '07:28', 'packing' => '07:40'],
        ['model' => 'TF160R',   'serial' => '5TY91C3', 'sentAt' => '07:46', 'moriawase' => '07:52', 'packing' => ''],
    ]));

    // Nothing being prepared and nothing queued: the screen shows the empty panel, but today's
    // shipments stay on it (docs/tv-screens-32-revisi.md section 4.1).
    if ($empty) {
        return [
            'demo'      => true,
            'engine'    => null,
            'racks'     => array_map(fn($n) => ['no' => (string)$n, 'pcs' => 0, 'left' => 0, 'parts' => 0, 'picked' => 0, 'status' => 'kosong'], TV_RACKS),
            'queue'     => [],
            'sentToday' => $open,
            'sentCount' => count($open),
            'doneToday' => $done,
            'doneCount' => count($done),
        ];
    }

    return [
        'demo'   => true,
        'engine' => ['model' => 'TF85MLY', 'serial' => '3RN58S2'],
        'racks' => [
            ['no' => '27', 'pcs' => 12, 'left' => 0, 'parts' => 5, 'picked' => 5, 'status' => 'ok'],
            ['no' => '28', 'pcs' => 16, 'left' => 4, 'parts' => 5, 'picked' => 2, 'status' => 'proses'],
            ['no' => '29', 'pcs' => 6,  'left' => 6, 'parts' => 5, 'picked' => 0, 'status' => 'belum'],
        ],
        'queue' => [
            // the first two have been waiting since yesterday — the queue has no date filter
            ['model' => 'TF105ML',     'serial' => '2KD31F5', 'time' => '16:40', 'day' => $yd],
            ['model' => 'TF85MR',      'serial' => '3RN58T1', 'time' => '17:52', 'day' => $yd],
            ['model' => 'TF70L-IV',    'serial' => '1PQ07B4', 'time' => '09:05'],
            ['model' => 'TF120MH',     'serial' => '4SD12H8', 'time' => '09:18'],
            ['model' => 'TF150NL-PR2', 'serial' => '6GH44K2', 'time' => '09:31'],
            ['model' => 'TF95MH',      'serial' => '3RN59A6', 'time' => '09:44'],
            ['model' => 'TF65H',       'serial' => '1PQ08C9', 'time' => '09:58'],
            ['model' => 'TF110ML',     'serial' => '4SD13J3', 'time' => '10:12'],
            ['model' => 'TF85MLY',     'serial' => '3RN59B4', 'time' => '10:25'],
            ['model' => 'TF160R',      'serial' => '5TY92D7', 'time' => '10:39'],
            ['model' => 'TF75MR',      'serial' => '2KD32L8', 'time' => '10:51'],
            ['model' => 'TF105WL',     'serial' => '7UV15M1', 'time' => '11:04'],
        ],
        'sentToday' => $open,
        'sentCount' => count($open),
        'doneToday' => $done,
        'doneCount' => count($done),
    ];
}
