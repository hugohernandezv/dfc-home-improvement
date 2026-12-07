<?php
/* POST /api/enquiry: the website's forms send a copy of every enquiry here, so the dashboard's
   Messages tab has it even if an email goes missing. Stored before anything else happens.
   Same protections as the AI search: DFC's own pages only, JSON only, small bodies, a honeypot,
   and per-visitor limits. */
declare(strict_types=1);

require __DIR__ . '/lib.php';

function enq_out(array $b, int $code = 200): never { http_response_code($code); header('Content-Type: application/json'); header('Cache-Control: no-store'); echo json_encode($b); exit; }

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') enq_out(['ok' => false, 'error' => 'POST only'], 405);
$hosts = ['www.dfchomeimprovement.com', 'dfchomeimprovement.com', 'web-preview-3973.up.railway.app'];
$src = (string)($_SERVER['HTTP_ORIGIN'] ?? ($_SERVER['HTTP_REFERER'] ?? ''));
if (!in_array(strtolower((string)parse_url($src, PHP_URL_HOST)), $hosts, true)) enq_out(['ok' => false, 'error' => 'Not allowed.'], 403);
if (!str_contains(strtolower((string)($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json')) enq_out(['ok' => false, 'error' => 'Not allowed.'], 415);
$in = json_decode((string)file_get_contents('php://input', false, null, 0, 16384), true);
if (!is_array($in)) enq_out(['ok' => false, 'error' => 'Bad request'], 400);
if (trim((string)($in['website'] ?? '')) !== '') enq_out(['ok' => true]);   // honeypot: bots fill every field

// per visitor: 5 a minute, 20 an hour (counted in the dashboard database)
$ip = client_ip();
foreach ([['m', date('YmdHi'), 5], ['h', date('YmdH'), 20]] as [$k, $win, $max]) {
    $key = 'enq:' . $k . ':' . hash('sha256', $ip . $win);
    $n = (int)kv_get($key, 0);
    if ($n >= $max) enq_out(['ok' => false, 'error' => 'Too many messages. Please try again a little later.'], 429);
    kv_set($key, $n + 1);
}

$clip = fn($v, $n) => trim(mb_substr(strip_tags((string)$v), 0, $n));
$row = [
    'name' => $clip($in['name'] ?? '', 120), 'email' => strtolower($clip($in['email'] ?? '', 160)), 'phone' => $clip($in['phone'] ?? '', 40),
    'service' => $clip($in['service'] ?? '', 120), 'message' => $clip($in['message'] ?? '', 5000), 'source' => $clip($in['source'] ?? '', 80),
    'page' => $clip(parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_PATH) ?? '', 200),
];
if ($row['email'] !== '' && !valid_email($row['email'])) $row['email'] = '';
if ($row['email'] === '' && $row['phone'] === '') enq_out(['ok' => false, 'error' => 'An email or phone number is needed.'], 400);
db()->prepare('INSERT INTO messages(created_at,name,email,phone,service,message,source,page) VALUES(?,?,?,?,?,?,?,?)')
    ->execute([now(), $row['name'], $row['email'], $row['phone'], $row['service'], $row['message'], $row['source'], $row['page']]);
enq_out(['ok' => true]);
