<?php
declare(strict_types=1);

/**
 * Shared PDO connection.
 * Usage: require __DIR__ . '/../config/db.php'; $pdo = db();
 */

function app_config(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $file = __DIR__ . '/.env.php';
        if (!is_file($file)) {
            throw new RuntimeException('config/.env.php not found. Copy config/.env.example.php to config/.env.php.');
        }
        $cfg = require $file;
        date_default_timezone_set($cfg['APP_TZ'] ?? 'Asia/Jakarta');
    }
    return $cfg;
}

/**
 * App version = newest modification time of the code (pages, API, JS, CSS).
 * Pages embed it; every API response sends it, so an open page can notice an update and reload itself.
 */
function app_version(): int
{
    static $v = null;
    if ($v === null) {
        $root = dirname(__DIR__);
        $files = array_merge(
            glob($root . '/pages/*.php') ?: [],
            glob($root . '/api/*.php') ?: [],
            glob($root . '/assets/js/*.js') ?: [],
            glob($root . '/assets/css/*.css') ?: []
        );
        $v = $files ? max(array_map('filemtime', $files)) : 0;
    }
    return $v;
}

function pdo_connect(string $host, int $port, string $name, string $user, string $pass, string $charset = 'utf8mb4'): PDO
{
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $name, $charset);
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_TIMEOUT            => 5,
    ]);
    // Keep MySQL NOW()/CURRENT_TIMESTAMP in the same timezone as PHP.
    $pdo->exec("SET time_zone = '" . (new DateTime())->format('P') . "'");
    return $pdo;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = app_config();
        $pdo = pdo_connect($c['DB_HOST'], (int)($c['DB_PORT'] ?? 3306), $c['DB_NAME'],
            $c['DB_USER'], $c['DB_PASS'], $c['DB_CHARSET'] ?? 'utf8mb4');
    }
    return $pdo;
}

/**
 * Read-only connection to the production plan database (engine_master), or null when disabled.
 * Empty PLAN_DB_HOST/USER/PASS fall back to the main DB settings.
 */
function plan_db(): ?PDO
{
    static $pdo = false;
    if ($pdo === false) {
        $c = app_config();
        if (empty($c['PLAN_ENABLED'])) {
            return $pdo = null;
        }
        $pdo = pdo_connect(
            ($c['PLAN_DB_HOST'] ?? '') !== '' ? $c['PLAN_DB_HOST'] : $c['DB_HOST'],
            (int)(($c['PLAN_DB_HOST'] ?? '') !== '' ? ($c['PLAN_DB_PORT'] ?? 3306) : ($c['DB_PORT'] ?? 3306)),
            $c['PLAN_DB_NAME'] ?? 'engine_master',
            ($c['PLAN_DB_USER'] ?? '') !== '' ? $c['PLAN_DB_USER'] : $c['DB_USER'],
            ($c['PLAN_DB_USER'] ?? '') !== '' ? ($c['PLAN_DB_PASS'] ?? '') : $c['DB_PASS']
        );
    }
    return $pdo;
}

function plan_table(): string
{
    $t = app_config()['PLAN_TABLE'] ?? 'production_plan';
    if (!preg_match('/^[A-Za-z0-9_]+$/', $t)) {
        throw new RuntimeException('Invalid PLAN_TABLE in config/.env.php');
    }
    return $t;
}
