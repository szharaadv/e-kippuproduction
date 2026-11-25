<?php
declare(strict_types=1);

/**
 * GET api/changes.php
 * Tiny "has anything changed?" check, polled every second by every screen.
 * Every action (request, send, receive, prepare, confirm — accepted or rejected) writes one row to
 * request_logs, so the newest log id changes whenever data may have changed. The date is included so
 * screens also refresh when the day rolls over. Screens only reload their full list when this token changes.
 */

require __DIR__ . '/_lib.php';
require_method('GET');

$last = (int)db()->query('SELECT COALESCE(MAX(id), 0) FROM request_logs')->fetchColumn();

json_ok(['token' => date('Y-m-d') . ':' . $last]);
