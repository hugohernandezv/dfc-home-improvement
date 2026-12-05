<?php
/* Background scheduler for the dashboard, started next to the web server in the dfc-api container
   (Railway has no cPanel cron, and a separate cron service could not reach this service's /data
   volume). It wakes every few minutes, records a heartbeat for the status chip, and runs:
     report build   the LAST DAY of the month at 6:00 AM New York time (never "day 30")
     report send    the 2nd of the month at 9:00 AM New York time
   Each job records "last ran" before it starts and the result after, so "never ran" and "ran and
   failed" can be told apart. Command line only. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/lib.php';

function job_mark(string $name, string $result): void {
    $now = now();
    db()->prepare('INSERT INTO jobs(name,last_ran,last_result,last_ok) VALUES(?,?,?,?) ON CONFLICT(name) DO UPDATE SET last_ran=excluded.last_ran, last_result=excluded.last_result, last_ok=COALESCE(excluded.last_ok, jobs.last_ok)')
        ->execute([$name, $now, $result, str_starts_with($result, 'ok') ? $now : null]);
}

function run_job(string $name, string $script): void {
    $file = __DIR__ . '/report/' . $script;
    if (!is_file($file)) { job_mark($name, 'skipped: not installed yet'); return; }
    job_mark($name, 'running');
    $out = []; $code = 0;
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out, $code);
    $tail = mb_substr(trim(implode("\n", array_slice($out, -5))), 0, 400);
    job_mark($name, ($code === 0 ? 'ok' : 'failed') . ($tail !== '' ? ': ' . $tail : ''));
    error_log("[cron] $name exit $code $tail");
}

$once = in_array('--once', $argv, true);
do {
    try {
        kv_set('scheduler_heartbeat', time());
        $today = date('Y-m-d'); $hour = (int)date('G');
        $lastDay = date('t') === date('j');
        if ($lastDay && $hour >= 6 && kv_get('ran_report_build') !== $today) { kv_set('ran_report_build', $today); run_job('report_build', 'build.php'); }
        if (date('j') === '2' && $hour >= 9 && kv_get('ran_report_send') !== $today) { kv_set('ran_report_send', $today); run_job('report_send', 'send.php'); }
    } catch (Throwable $e) {
        error_log('[cron] ' . $e->getMessage());
    }
    if (!$once) sleep(300);
} while (!$once);
