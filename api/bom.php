<?php
declare(strict_types=1);

/**
 * Master BOM (/bom): see and fill in the blanks of the imported BOM.
 *
 * GET  api/bom.php?view=parts[&q=][&incomplete=1]        one row per parts code (Locator Moriawase is per part)
 * GET  api/bom.php?view=model&model=X[&q=][&incomplete=1] the parts of one model (qty is per model)
 *      Both also return the model list and the blank counts.
 * POST api/bom.php action=locator  parts_code, locator_mp      Locator Moriawase of a part, for EVERY model that uses it
 *                                                              (empty = clear it)
 * POST api/bom.php action=qty      item_code, parts_code, qty  BOM qty of a part in one model
 * POST api/bom.php action=add      item_code, parts_code, description, qty[, locator, locator_mp, pic, op_assy]
 * POST api/bom.php action=delete   item_code, parts_code
 * Every call (also GET: the page is locked) needs the header X-Admin-Pin = the admin PIN (api/admin_pin.php; 403 otherwise). Every edit stamps updated_at / updated_by. A part with an empty qty blocks Picking Yard sending (api/py_send.php).
 */

require __DIR__ . '/_lib.php';

$pdo = db();

const BOM_LOCATOR_RE = '~^[A-Z0-9]+-R\d+/U\d+/T\d+/[A-Z]+$~';

function bom_code(?string $v, string $what): string
{
    $v = strtoupper((string)$v);
    if ($v === '' || mb_strlen($v) > 40 || !preg_match('~^[A-Z0-9][A-Z0-9._/-]*$~', $v)) {
        json_fail("Invalid $what.");
    }
    return $v;
}

/** Locator Moriawase in the format P04-R28/U3/T1/B, or null when empty */
function bom_locator(?string $v): ?string
{
    if ($v === null) {
        return null;
    }
    $v = strtoupper(str_replace(' ', '', $v));
    if (!preg_match(BOM_LOCATOR_RE, $v) || strlen($v) > 40) {
        json_fail("Locator Moriawase \"$v\" is not valid. Use the format P04-R28/U3/T1/B (rack / box / level / position).");
    }
    return $v;
}

/** Qty: whole number 1–999, or null when empty */
function bom_qty(?string $v): ?int
{
    if ($v === null) {
        return null;
    }
    if (!ctype_digit($v) || (int)$v < 1 || (int)$v > 999) {
        json_fail('Qty must be a whole number from 1 to 999.');
    }
    return (int)$v;
}

function bom_text(?string $v, int $max): ?string
{
    return $v === null ? null : mb_substr($v, 0, $max);
}

/** Model list with blank counts + overall summary */
function bom_overview(PDO $pdo): array
{
    $models = $pdo->query('SELECT item_code, COUNT(*) parts,
                                  SUM(locator_mp IS NULL) no_locator, SUM(qty IS NULL) no_qty
                           FROM bom_parts GROUP BY item_code ORDER BY item_code')->fetchAll();
    $sum = $pdo->query('SELECT COUNT(*) rows_, COUNT(DISTINCT parts_code) parts,
                               COUNT(DISTINCT CASE WHEN locator_mp IS NULL THEN parts_code END) parts_no_locator,
                               SUM(qty IS NULL) no_qty
                        FROM bom_parts')->fetch();
    return [
        'models'  => array_map(fn($m) => [
            'item_code'  => $m['item_code'],
            'parts'      => (int)$m['parts'],
            'no_locator' => (int)$m['no_locator'],
            'no_qty'     => (int)$m['no_qty'],
        ], $models),
        'summary' => [
            'models'           => count($models),
            'rows'             => (int)$sum['rows_'],
            'parts'            => (int)$sum['parts'],
            'parts_no_locator' => (int)$sum['parts_no_locator'],
            'no_qty'           => (int)$sum['no_qty'],
        ],
    ];
}

function bom_search_sql(?string $q, array &$args): string
{
    if ($q === null) {
        return '';
    }
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    array_push($args, $like, $like, $like);
    return ' AND (parts_code LIKE ? OR description LIKE ? OR locator_mp LIKE ?)';
}

require_admin_pin($pdo);   // /bom opens only with the admin PIN (set once, api/admin_pin.php)

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $view = param('view') === 'model' ? 'model' : 'parts';
    $q = param('q');
    $incomplete = param('incomplete') === '1';
    $out = bom_overview($pdo) + ['view' => $view, 'rows' => []];

    if ($view === 'parts') {
        $args = [];
        $where = '1' . bom_search_sql($q, $args);
        $st = $pdo->prepare("SELECT parts_code, MIN(description) description, MAX(locator_mp) locator_mp,
                                    COUNT(*) models, GROUP_CONCAT(item_code ORDER BY item_code SEPARATOR ', ') model_list,
                                    MAX(updated_at) updated_at
                             FROM bom_parts WHERE $where
                             GROUP BY parts_code" . ($incomplete ? ' HAVING MAX(locator_mp) IS NULL' : '') . '
                             ORDER BY (MAX(locator_mp) IS NULL) DESC, parts_code');
        $st->execute($args);
        $out['rows'] = array_map(fn($r) => [
            'parts_code'  => $r['parts_code'],
            'description' => $r['description'],
            'locator_mp'  => $r['locator_mp'],
            'models'      => (int)$r['models'],
            'model_list'  => $r['model_list'],
            'updated'     => $r['updated_at'] ? when_text($r['updated_at']) : null,
        ], $st->fetchAll());
    } else {
        $model = param('model');
        if ($model !== null) {
            $args = [strtoupper($model)];
            $where = 'item_code = ?' . bom_search_sql($q, $args) . ($incomplete ? ' AND (locator_mp IS NULL OR qty IS NULL)' : '');
            $st = $pdo->prepare("SELECT * FROM bom_parts WHERE $where ORDER BY parts_code");
            $st->execute($args);
            $out['model'] = strtoupper($model);
            $out['rows'] = array_map(fn($r) => [
                'item_code'   => $r['item_code'],
                'parts_code'  => $r['parts_code'],
                'description' => $r['description'],
                'locator'     => $r['locator'],
                'locator_mp'  => $r['locator_mp'],
                'pic'         => $r['pic'],
                'op_assy'     => $r['op_assy'],
                'qty'         => $r['qty'] === null ? null : (int)$r['qty'],
                'updated'     => $r['updated_at'] ? when_text($r['updated_at']) : null,
                'updated_by'  => $r['updated_by'],
            ], $st->fetchAll());
        }
    }
    json_ok($out);
}

require_method('POST');
$action = param('action');
$by = operator();

switch ($action) {
    case 'locator':
        $part = bom_code(param('parts_code'), 'parts code');
        $loc = bom_locator(param('locator_mp'));
        $st = $pdo->prepare('UPDATE bom_parts SET locator_mp = ?, updated_at = NOW(), updated_by = ? WHERE parts_code = ?');
        $st->execute([$loc, $by, $part]);
        if ($st->rowCount() === 0) {
            json_fail("Part $part is not in any BOM.");
        }
        $n = $st->rowCount();
        json_ok(bom_overview($pdo), $loc === null
            ? "$part: Locator Moriawase cleared ($n " . ($n === 1 ? 'model' : 'models') . ').'
            : "$part → $loc, saved for $n " . ($n === 1 ? 'model' : 'models') . '.');

    case 'qty':
        $model = bom_code(param('item_code'), 'model');
        $part = bom_code(param('parts_code'), 'parts code');
        $qty = bom_qty(param('qty'));
        if ($qty === null) {
            json_fail('Qty cannot be empty.');
        }
        $st = $pdo->prepare('UPDATE bom_parts SET qty = ?, updated_at = NOW(), updated_by = ? WHERE item_code = ? AND parts_code = ?');
        $st->execute([$qty, $by, $model, $part]);
        $chk = $pdo->prepare('SELECT 1 FROM bom_parts WHERE item_code = ? AND parts_code = ?');
        $chk->execute([$model, $part]);
        if (!$chk->fetchColumn()) {
            json_fail("Part $part is not in the BOM of $model.");
        }
        json_ok(bom_overview($pdo), "$model · $part: qty $qty saved.");

    case 'add':
        $model = bom_code(param('item_code'), 'model');
        $part = bom_code(param('parts_code'), 'parts code');
        $desc = bom_text(param('description'), 120);
        if ($desc === null) {
            json_fail('Description cannot be empty.');
        }
        $qty = bom_qty(param('qty'));
        if ($qty === null) {
            json_fail('Qty cannot be empty.');
        }
        $loc = bom_locator(param('locator_mp'));
        $pdo->beginTransaction();
        $chk = $pdo->prepare('SELECT 1 FROM bom_parts WHERE item_code = ? AND parts_code = ? FOR UPDATE');
        $chk->execute([$model, $part]);
        if ($chk->fetchColumn()) {
            json_fail("Part $part is already in the BOM of $model.");
        }
        // Locator Moriawase is per part: take the one other models already use, or give it to all of them
        $known = $pdo->prepare('SELECT MAX(locator_mp) FROM bom_parts WHERE parts_code = ?');
        $known->execute([$part]);
        $known = $known->fetchColumn() ?: null;
        if ($loc === null) {
            $loc = $known;
        } elseif ($loc !== $known) {
            $pdo->prepare('UPDATE bom_parts SET locator_mp = ?, updated_at = NOW(), updated_by = ? WHERE parts_code = ?')
                ->execute([$loc, $by, $part]);
        }
        $pdo->prepare('INSERT INTO bom_parts (item_code, parts_code, description, locator, locator_mp, pic, op_assy, qty, updated_at, updated_by)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?)')
            ->execute([$model, $part, $desc, bom_text(param('locator'), 40), $loc,
                       bom_text(param('pic'), 40), bom_text(param('op_assy'), 40), $qty, $by]);
        $pdo->commit();
        json_ok(bom_overview($pdo), "$part added to $model.");

    case 'delete':
        $model = bom_code(param('item_code'), 'model');
        $part = bom_code(param('parts_code'), 'parts code');
        $st = $pdo->prepare('DELETE FROM bom_parts WHERE item_code = ? AND parts_code = ?');
        $st->execute([$model, $part]);
        if ($st->rowCount() === 0) {
            json_fail("Part $part is not in the BOM of $model.");
        }
        json_ok(bom_overview($pdo), "$part removed from $model.");

    default:
        json_fail('Unknown action.');
}
