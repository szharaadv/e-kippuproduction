<?php
declare(strict_types=1);

/**
 * Import the assembly_cards master from CSV (temporary, until the master data source is decided — SPEC §3).
 *
 * CLI:  php tools/import-cards.php path/to/cards.csv
 * Web:  http://localhost/e-kippuproduction/tools/import-cards.php  (upload form)
 *
 * CSV header (order free, case-insensitive; "," or ";" delimiter):
 *   serial_no, item_code, model_short, sebango, plan_date, process_division, seq, sales_order
 * Required: serial_no, item_code, sebango, plan_date.
 * plan_date accepts 2026-07-16, 16-Jul-2026, 16/07/2026.
 * Existing serial_no rows are updated (upsert).
 */

require __DIR__ . '/../config/db.php';

const CARD_COLUMNS  = ['serial_no', 'item_code', 'model_short', 'sebango', 'plan_date', 'process_division', 'seq', 'sales_order'];
const CARD_REQUIRED = ['serial_no', 'item_code', 'sebango', 'plan_date'];

function parse_plan_date(string $v): ?string
{
    $v = trim($v);
    foreach (['Y-m-d', 'd-M-Y', 'd-M-y', 'd/m/Y', 'd.m.Y', 'Y/m/d'] as $fmt) {
        $d = DateTime::createFromFormat('!' . $fmt, $v);
        if ($d && $d->format($fmt) === $v) {
            return $d->format('Y-m-d');
        }
    }
    return null;
}

/**
 * @return array{inserted:int, updated:int, errors:list<string>}
 */
function import_cards_csv(PDO $pdo, string $path): array
{
    $fh = fopen($path, 'rb');
    if (!$fh) {
        throw new RuntimeException("Cannot open file: $path");
    }

    $first = fgets($fh);
    if ($first === false) {
        throw new RuntimeException('File is empty.');
    }
    $first = preg_replace('/^\xEF\xBB\xBF/', '', $first); // strip UTF-8 BOM (Excel)
    $delim = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';

    $header = array_map(fn($h) => strtolower(trim($h)), str_getcsv($first, $delim));
    $missing = array_diff(CARD_REQUIRED, $header);
    if ($missing) {
        throw new RuntimeException('Missing column(s): ' . implode(', ', $missing));
    }
    $idx = array_flip($header);

    // Only touch columns present in the CSV, so a partial file doesn't blank out existing data.
    $cols = array_values(array_intersect(CARD_COLUMNS, $header));
    $updates = array_map(fn($c) => "$c = VALUES($c)", array_diff($cols, ['serial_no']));
    $sql = 'INSERT INTO assembly_cards (' . implode(',', $cols) . ')
            VALUES (:' . implode(',:', $cols) . ')
            ON DUPLICATE KEY UPDATE ' . implode(', ', $updates);
    $stmt = $pdo->prepare($sql);

    $inserted = $updated = 0;
    $errors = [];
    $line = 1;

    $pdo->beginTransaction();
    try {
        while (($row = fgetcsv($fh, 0, $delim)) !== false) {
            $line++;
            if ($row === [null] || implode('', $row) === '') {
                continue; // blank line
            }

            $rec = [];
            foreach ($cols as $col) {
                $val = isset($idx[$col]) ? trim((string)($row[$idx[$col]] ?? '')) : '';
                $rec[$col] = $val === '' ? null : $val;
            }

            $empty = array_filter(CARD_REQUIRED, fn($c) => $rec[$c] === null);
            if ($empty) {
                $errors[] = "Line $line: empty " . implode(', ', $empty);
                continue;
            }

            $rec['serial_no'] = strtoupper($rec['serial_no']);
            $rec['plan_date'] = parse_plan_date($rec['plan_date']);
            if ($rec['plan_date'] === null) {
                $errors[] = "Line $line: invalid plan_date";
                continue;
            }
            if (isset($rec['seq'])) {
                if (!ctype_digit($rec['seq'])) {
                    $errors[] = "Line $line: seq must be a number";
                    continue;
                }
                $rec['seq'] = (int)$rec['seq'];
            }

            $stmt->execute($rec);
            // MySQL rowCount on upsert: 1 = inserted, 2 = updated, 0 = unchanged
            $n = $stmt->rowCount();
            if ($n === 1) {
                $inserted++;
            } elseif ($n === 2) {
                $updated++;
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    } finally {
        fclose($fh);
    }

    return ['inserted' => $inserted, 'updated' => $updated, 'errors' => $errors];
}

// ---------- CLI ----------
if (PHP_SAPI === 'cli') {
    $path = $argv[1] ?? null;
    if (!$path) {
        fwrite(STDERR, "Usage: php tools/import-cards.php cards.csv\n");
        exit(1);
    }
    try {
        $r = import_cards_csv(db(), $path);
    } catch (Throwable $e) {
        fwrite(STDERR, 'Error: ' . $e->getMessage() . "\n");
        exit(1);
    }
    echo "Inserted: {$r['inserted']}, updated: {$r['updated']}, skipped: " . count($r['errors']) . "\n";
    foreach ($r['errors'] as $err) {
        echo "  - $err\n";
    }
    exit($r['errors'] ? 2 : 0);
}

// ---------- Web ----------
$result = null;
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $f = $_FILES['csv'] ?? null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK) {
        $error = 'Choose a CSV file first.';
    } else {
        try {
            $result = import_cards_csv(db(), $f['tmp_name']);
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}
$total = (int)db()->query('SELECT COUNT(*) FROM assembly_cards')->fetchColumn();
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Import Assembly Cards · E-Moriawase</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500;600&display=swap" rel="stylesheet">
<style>
  body { margin: 0; background: #F7F7F8; color: #111113; font: 15px/1.5 Inter, system-ui, sans-serif; }
  .wrap { max-width: 720px; margin: 0 auto; padding: 32px 16px; }
  h1 { font-size: 28px; font-weight: 700; margin: 0 0 4px; }
  .muted { color: #6E6E76; }
  .card { background: #fff; border: 1px solid #EAEAEC; border-radius: 16px; padding: 24px; margin-top: 24px; }
  code { font-family: 'JetBrains Mono', monospace; font-size: 13px; background: #F7F7F8; padding: 2px 6px; border-radius: 6px; }
  input[type=file] { display: block; margin: 12px 0 16px; min-height: 44px; }
  button { background: #111113; color: #fff; border: 0; border-radius: 12px; min-height: 52px; padding: 0 24px; font: 600 15px Inter, sans-serif; cursor: pointer; }
  .ok  { background: #fff; border: 1px solid #EAEAEC; border-radius: 12px; padding: 12px 16px; margin-top: 16px; }
  .ok::before { content: ''; display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: #22C55E; margin-right: 8px; }
  .err { background: #FEF2F2; color: #991B1B; border-radius: 12px; padding: 12px 16px; margin-top: 16px; }
  ul { margin: 8px 0 0; padding-left: 20px; }
</style>
</head>
<body>
<div class="wrap">
  <h1>Import Assembly Cards</h1>
  <div class="muted">Master data for barcode lookup · <?= $total ?> cards in database</div>

  <div class="card">
    <form method="post" enctype="multipart/form-data">
      <strong>CSV file</strong>
      <div class="muted">Columns: <code>serial_no, item_code, model_short, sebango, plan_date, process_division, seq, sales_order</code>.
        Existing S/N will be updated.</div>
      <input type="file" name="csv" accept=".csv,text/csv" required>
      <button type="submit">Import</button>
    </form>

    <?php if ($error): ?>
      <div class="err"><?= $h($error) ?></div>
    <?php elseif ($result): ?>
      <div class="ok">Inserted <?= $result['inserted'] ?>, updated <?= $result['updated'] ?>.</div>
      <?php if ($result['errors']): ?>
        <div class="err"><?= count($result['errors']) ?> row(s) skipped:
          <ul><?php foreach ($result['errors'] as $e): ?><li><?= $h($e) ?></li><?php endforeach ?></ul>
        </div>
      <?php endif ?>
    <?php endif ?>
  </div>
</div>
</body>
</html>
