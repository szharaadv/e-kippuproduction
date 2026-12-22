<?php
declare(strict_types=1);

/**
 * Import the BOM (picking list per model) from Excel. Command line only.
 *
 *   php -d extension=zip tools/import-bom.php path/to/TF65-TF70.xlsx
 *
 * Reads the first sheet that has the columns Model, Parts Code, Parts Description and BOM Qty
 * (optional: Locator, Locator Moriawase, PIC, OP Assy). Rows above the header are ignored.
 * Every model in the file is replaced completely; models not in the file are left alone.
 * An empty Locator Moriawase or BOM Qty in Excel keeps the value already filled in at /bom (Master BOM);
 * still empty → fill it in at /bom (a model with an empty qty cannot be sent from Picking Yard).
 * The same part twice in one model with only another warehouse Locator is merged into one row.
 * Any other invalid row stops the import and nothing is changed.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Run this from the command line.');
}

require __DIR__ . '/../config/db.php';

const BOM_COLUMNS = [
    'model' => 'item_code', 'parts code' => 'parts_code', 'parts description' => 'description',
    'locator' => 'locator', 'locator moriawase' => 'locator_mp', 'pic' => 'pic', 'op assy' => 'op_assy', 'bom qty' => 'qty',
];
const BOM_REQUIRED = ['item_code', 'parts_code', 'description', 'qty'];   // columns that must exist (a qty cell may be empty)

/** All sheets as [[row number => [column letter => text]], ...] */
function xlsx_sheets(string $path): array
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('PHP zip extension is off. Run: php -d extension=zip tools/import-bom.php file.xlsx');
    }
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        throw new RuntimeException("Cannot open Excel file: $path");
    }
    $text = function (SimpleXMLElement $el): string {
        return implode('', array_map('strval', $el->xpath('.//*[local-name()="t"][not(ancestor::*[local-name()="rPh"])]') ?: []));
    };
    $strings = [];
    if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
        foreach (simplexml_load_string($xml)->si as $si) {
            $strings[] = $text($si);
        }
    }
    $sheets = [];
    for ($n = 1; ($xml = $zip->getFromName("xl/worksheets/sheet$n.xml")) !== false; $n++) {
        $rows = [];
        foreach (simplexml_load_string($xml)->sheetData->row as $row) {
            $cells = [];
            foreach ($row->c as $c) {
                $type = (string)$c['t'];
                $v = $type === 's' ? $strings[(int)$c->v] : ($type === 'inlineStr' ? $text($c->is) : (string)$c->v);
                $cells[preg_replace('/\d+/', '', (string)$c['r'])] = trim($v);
            }
            $rows[(int)$row['r']] = $cells;
        }
        $sheets[] = $rows;
    }
    $zip->close();
    return $sheets;
}

/**
 * Finds the header row and returns the BOM rows, or null when this sheet is not a BOM detail sheet.
 * $notes collects what was merged or left empty.
 */
function bom_rows(array $sheet, array &$notes = []): ?array
{
    $map = null;
    $out = [];
    foreach ($sheet as $line => $cells) {
        if ($map === null) {
            $found = [];
            foreach ($cells as $col => $name) {
                if (isset(BOM_COLUMNS[strtolower($name)])) {
                    $found[$col] = BOM_COLUMNS[strtolower($name)];
                }
            }
            if (!array_diff(BOM_REQUIRED, $found)) {
                $map = $found;
            }
            continue;
        }
        $rec = array_fill_keys(array_values(BOM_COLUMNS), null);
        foreach ($map as $col => $field) {
            $v = $cells[$col] ?? '';
            $rec[$field] = $v === '' ? null : $v;
        }
        if (!array_filter($rec, fn($v) => $v !== null)) {
            continue;   // blank line
        }
        foreach (['item_code', 'parts_code', 'description'] as $f) {
            if ($rec[$f] === null) {
                throw new RuntimeException("Row $line: empty $f.");
            }
        }
        if ($rec['qty'] !== null && (!ctype_digit($rec['qty']) || (int)$rec['qty'] < 1)) {
            throw new RuntimeException("Row $line: BOM Qty must be a whole number of 1 or more, or empty (found \"{$rec['qty']}\").");
        }
        $rec['item_code'] = strtoupper($rec['item_code']);
        $rec['parts_code'] = strtoupper($rec['parts_code']);
        $key = $rec['item_code'] . '|' . $rec['parts_code'];
        if (isset($out[$key])) {
            // Same part again with only another warehouse locator (stock in two places): one row, both locators
            $a = $out[$key];
            $b = $rec;
            unset($a['locator'], $b['locator']);
            if ($a != $b) {
                throw new RuntimeException("Row $line: {$rec['parts_code']} is listed twice for {$rec['item_code']} with different data.");
            }
            $locs = array_unique(array_filter([$out[$key]['locator'], $rec['locator']]));
            $out[$key]['locator'] = mb_substr(implode(', ', $locs), 0, 40) ?: null;
            $notes[] = "Row $line: {$rec['parts_code']} twice for {$rec['item_code']} — merged (Locator " . ($out[$key]['locator'] ?? '–') . ').';
            continue;
        }
        if ($rec['qty'] === null) {
            $notes[] = "Row $line: {$rec['parts_code']} for {$rec['item_code']} has no BOM Qty.";
        }
        $out[$key] = $rec;
    }
    return $map === null ? null : array_values($out);
}

try {
    if (empty($argv[1])) {
        throw new RuntimeException('Usage: php -d extension=zip tools/import-bom.php file.xlsx');
    }
    $rows = null;
    $notes = [];
    foreach (xlsx_sheets($argv[1]) as $sheet) {
        $notes = [];
        if ($rows = bom_rows($sheet, $notes)) {
            break;
        }
    }
    if (!$rows) {
        throw new RuntimeException('No sheet with the columns Model, Parts Code, Parts Description, BOM Qty.');
    }

    $pdo = db();
    $pdo->beginTransaction();
    $models = array_count_values(array_column($rows, 'item_code'));

    // Keep what was filled in at /bom where Excel is still empty
    $old = [];
    $sel = $pdo->prepare('SELECT parts_code, locator_mp, qty, updated_at, updated_by FROM bom_parts WHERE item_code = ? FOR UPDATE');
    foreach (array_keys($models) as $m) {
        $sel->execute([(string)$m]);
        foreach ($sel->fetchAll() as $o) {
            $old[$m . '|' . $o['parts_code']] = $o;
        }
    }
    $kept = 0;
    foreach ($rows as &$r) {
        $r['updated_at'] = $r['updated_by'] = null;
        $o = $old[$r['item_code'] . '|' . $r['parts_code']] ?? null;
        if (!$o) {
            continue;
        }
        $keep = false;
        foreach (['locator_mp', 'qty'] as $f) {
            if ($r[$f] === null && $o[$f] !== null) {
                $r[$f] = (string)$o[$f];
                $keep = true;
            }
        }
        if ($keep) {
            $r['updated_at'] = $o['updated_at'];
            $r['updated_by'] = $o['updated_by'];
            $kept++;
        }
    }
    unset($r);
    $notes = array_values(array_filter($notes, function (string $n) use ($rows): bool {
        // "no BOM Qty" notes only for rows that are still empty
        if (!preg_match('~^Row \\d+: (\\S+) for (\\S+) has no BOM Qty~', $n, $m)) {
            return true;
        }
        foreach ($rows as $r) {
            if ($r['parts_code'] === $m[1] && $r['item_code'] === $m[2]) {
                return $r['qty'] === null;
            }
        }
        return true;
    }));

    $del = $pdo->prepare('DELETE FROM bom_parts WHERE item_code = ?');
    foreach (array_keys($models) as $m) {
        $del->execute([(string)$m]);
    }
    $ins = $pdo->prepare('INSERT INTO bom_parts (item_code, parts_code, description, locator, locator_mp, pic, op_assy, qty, updated_at, updated_by)
                          VALUES (:item_code, :parts_code, :description, :locator, :locator_mp, :pic, :op_assy, :qty, :updated_at, :updated_by)');
    foreach ($rows as $r) {
        $ins->execute($r);
    }
    $pdo->commit();
} catch (Throwable $e) {
    // an open transaction is rolled back when the connection closes
    fwrite(STDERR, 'Import failed, nothing changed: ' . $e->getMessage() . "\n");
    exit(1);
}

foreach ($models as $m => $n) {
    printf("  %-16s %d parts\n", $m, $n);
}
echo count($models) . ' models, ' . count($rows) . " rows imported.\n";
if ($kept) {
    echo "$kept rows kept a Locator Moriawase or qty filled in at /bom (empty in Excel).\n";
}
foreach ($notes as $n) {
    echo "  note: $n\n";
}
$blank = array_filter($rows, fn($r) => $r['locator_mp'] === null || $r['qty'] === null);
if ($blank) {
    echo count($blank) . " rows still have an empty Locator Moriawase or qty — fill them in at /bom.\n";
}
