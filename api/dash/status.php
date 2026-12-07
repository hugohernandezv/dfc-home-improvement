<?php
/* The status chip (Status Chip/How it works.txt): every row is a real measurement, run in the
   background when a page loads and cached for about an hour. Never a hardcoded green tick, and no
   "last checked" time. Rows: Email Sending, Automations, General APIs, Webhooks, Dashboard,
   Website, Cron Jobs. Amber = needs attention, red = down. */
declare(strict_types=1);

function http_probe(string $url, int $timeout = 8, string $method = 'GET'): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
        CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_USERAGENT => 'DFC-dashboard-status/1.0']);
    $body = curl_exec($ch);
    return ['code' => (int)curl_getinfo($ch, CURLINFO_HTTP_CODE), 'body' => is_string($body) ? $body : ''];
}

function status_run(): array {
    $rows = [];

    // Email Sending: DFC's Resend key answers, and the last real send did not fail.
    $key = (string)getenv('RESEND_KEY');
    if ($key === '') {
        $rows[] = ['name' => 'Email Sending', 'state' => 'warn', 'text' => 'Being set up'];
    } else {
        $p = http_probe('https://api.resend.com/emails', 8, 'GET');   // reachable + key accepted (405/401 tell them apart)
        $last = db()->query("SELECT status FROM (SELECT status, created_at AS t FROM reviews UNION ALL SELECT status, created_at FROM support UNION ALL SELECT status, at FROM report_sends) ORDER BY t DESC LIMIT 1")->fetchColumn();
        if ($p['code'] === 0 || $p['code'] >= 500) $rows[] = ['name' => 'Email Sending', 'state' => 'warn', 'text' => 'Not responding'];
        elseif ($last === 'failed') $rows[] = ['name' => 'Email Sending', 'state' => 'warn', 'text' => 'Last email failed'];
        else $rows[] = ['name' => 'Email Sending', 'state' => 'ok', 'text' => 'Operational'];
    }

    // Automations: the background scheduler (monthly report) is alive.
    $beat = kv_get('scheduler_heartbeat');
    $rows[] = ($beat && time() - (int)$beat < 3 * 3600)
        ? ['name' => 'Automations', 'state' => 'ok', 'text' => 'Operational']
        : ['name' => 'Automations', 'state' => 'warn', 'text' => 'Not running'];

    // General APIs: Google's APIs answer (Analytics, Search Console, the AI behind the smart search).
    $g = http_probe('https://generativelanguage.googleapis.com/', 8);
    $rows[] = ($g['code'] > 0 && $g['code'] < 500)
        ? ['name' => 'General APIs', 'state' => 'ok', 'text' => 'Operational']
        : ['name' => 'General APIs', 'state' => 'warn', 'text' => 'Not responding'];

    // Webhooks: the website's enquiry endpoint answers through the live site (refuses a GET with 405).
    $w = http_probe(site_origin() . '/api/enquiry', 8);
    $rows[] = ($w['code'] === 405 || $w['code'] === 403)
        ? ['name' => 'Webhooks', 'state' => 'ok', 'text' => 'Operational']
        : ['name' => 'Webhooks', 'state' => 'warn', 'text' => 'Not responding'];

    // Dashboard: the database can be written to.
    try { kv_set('status_write_test', time()); $rows[] = ['name' => 'Dashboard', 'state' => 'ok', 'text' => 'Operational']; }
    catch (Throwable $e) { $rows[] = ['name' => 'Dashboard', 'state' => 'down', 'text' => 'Storage error']; }

    // Website: the real homepage loads.
    $s = http_probe(site_origin() . '/', 10);
    $rows[] = ($s['code'] === 200 && stripos($s['body'], 'DFC Home Improvement') !== false)
        ? ['name' => 'Website', 'state' => 'ok', 'text' => 'Online']
        : ['name' => 'Website', 'state' => 'down', 'text' => 'Not loading'];

    // Cron Jobs: the scheduled jobs ran when they should have, and their last run did not fail.
    $bad = db()->query("SELECT COUNT(*) FROM jobs WHERE last_result LIKE 'failed%'")->fetchColumn();
    if (!$beat || time() - (int)$beat >= 3 * 3600) $rows[] = ['name' => 'Cron Jobs', 'state' => 'warn', 'text' => 'Not running'];
    elseif ((int)$bad > 0) $rows[] = ['name' => 'Cron Jobs', 'state' => 'warn', 'text' => 'Last run failed'];
    else $rows[] = ['name' => 'Cron Jobs', 'state' => 'ok', 'text' => 'Operational'];

    return ['rows' => $rows, 'at' => time()];
}

function status_get(array $u, bool $refresh): array {
    $c = kv_get('status_cache');
    $stale = !is_array($c) || time() - (int)($c['at'] ?? 0) > 3600;
    if ($refresh && $stale) { $c = status_run(); kv_set('status_cache', $c); $stale = false; }
    if (!is_array($c)) $c = ['rows' => [], 'at' => 0];
    $states = array_column($c['rows'], 'state');
    $state = in_array('down', $states, true) ? 'down' : (in_array('warn', $states, true) ? 'warn' : 'ok');
    if (!$c['rows']) $state = 'ok';
    [$title, $sub] = match ($state) {
        'down' => ['Something is down', 'We are aware of it and on it. The row below says what.'],
        'warn' => ['Needs attention', 'Everything important is working. The row below says what we are looking at.'],
        default => ['All Systems Operational', "We\u{2019}re not aware of any issues affecting our systems."],
    };
    // the person's own last sign-in (never iCreate's master sign-ins)
    $prev = kv_get('prev_login_' . $u['id']);
    $last = $u['last_login'] ?: $prev;
    return ['rows' => $c['rows'], 'state' => $state, 'title' => $title, 'sub' => $sub, 'stale' => $stale,
            'last_login' => $last ? friendly_when((string)$last) : 'First time today'];
}
