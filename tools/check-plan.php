<?php
declare(strict_types=1);

/**
 * Checks the connection to the production plan database (PLAN_* in config/.env.php).
 * CLI only:  php tools/check-plan.php [S/N]
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../config/db.php';

$c = app_config();
if (empty($c['PLAN_ENABLED'])) {
    echo "PLAN_ENABLED is false: only the assembly_cards table is used.\n";
    exit(0);
}

$host = ($c['PLAN_DB_HOST'] ?? '') !== '' ? $c['PLAN_DB_HOST'] : $c['DB_HOST'] . ' (same as main DB)';
$user = ($c['PLAN_DB_USER'] ?? '') !== '' ? $c['PLAN_DB_USER'] : $c['DB_USER'] . ' (same as main DB)';
echo "Host:     $host\n";
echo "Database: " . ($c['PLAN_DB_NAME'] ?? 'engine_master') . "\n";
echo "User:     $user\n";
echo "Table:    " . plan_table() . "\n\n";

try {
    $pdo = plan_db();
    $t = plan_table();
    $r = $pdo->query("SELECT COUNT(*) n, MIN(plan_date) first_date, MAX(plan_date) last_date FROM `$t`")->fetch();
    echo "OK  connected. {$r['n']} plan rows, {$r['first_date']} → {$r['last_date']}\n";

    $today = $pdo->prepare("SELECT COUNT(*) FROM `$t` WHERE plan_date = ?");
    $today->execute([date('Y-m-d')]);
    echo "    today (" . date('Y-m-d') . "): " . $today->fetchColumn() . " rows\n";

    if (isset($argv[1])) {
        $st = $pdo->prepare("SELECT serial_number, item_code, sebango, plan_date, seq FROM `$t`
                             WHERE serial_number = ? ORDER BY plan_date DESC LIMIT 1");
        $st->execute([strtoupper($argv[1])]);
        $p = $st->fetch();
        echo $p
            ? "    {$p['serial_number']}: {$p['item_code']} / Sebango {$p['sebango']} / {$p['plan_date']} / seq {$p['seq']}\n"
            : "    S/N {$argv[1]} not found in plan\n";
    }
    exit(0);
} catch (Throwable $e) {
    echo "FAIL " . $e->getMessage() . "\n";
    echo "\nCheck: host/port reachable from this server (firewall, MySQL bind-address),\n";
    echo "user allowed from this server's IP, and SELECT granted on the plan table.\n";
    exit(1);
}
