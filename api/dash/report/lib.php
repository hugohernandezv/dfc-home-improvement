<?php
/* DFC monthly report: the build and send engine (2026-12-14). Lives in /dash/report on the dfc-api service (outside the
   web root) with build.php, send.php, template.html, fonts/, img/ and vendor/ (dompdf, installed by the Dockerfile).
   Started by /dash/cron.php: build on the last day of the month at 6:00, send on the 2nd at 9:00 (New York time).

   Spec: Products/Dashboard 3.0/Reports/Report Setup.txt (adapted from the McManus build). The rules that matter most:
     - every figure is real; what we cannot collect is left out, and a 0 is never shown (row, column or card left out)
     - no month-on-month comparisons anywhere
     - the template is filled by named slots only; one leftover slot and nothing is stored or sent
     - the PDF is made from the SAME filled HTML the email uses (dompdf), images read from disk

   Reuses the dashboard's own pieces: lib.php (database, Resend sender, recipients) and ga.php (the DFC-only Google key).
   Railway variables read here: GA_SA_JSON, GOOGLE_AI_KEY (summary), RESEND_KEY, and for the care card
   MONITOR_SITE + MONITOR_SECRET (iCreate Monitoring, the site's own shared secret). SITE_LOG overrides the site log path. */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../lib.php';
require_once __DIR__ . '/../ga.php';

const RP_TZ           = 'America/New_York';
const RP_ASSET        = 'https://www.dfchomeimprovement.com/email/';
const RP_DASH_URL     = 'https://www.dfchomeimprovement.com/login';
const RP_FROM         = 'DFC Home Improvement Website <reports@dfchomeimprovement.com>';
const RP_MONITOR_URL  = 'https://icreateyoursite.com/monitor-api/report/';
const RP_BLUES        = ['#1a6fa0', '#6aa1c1', '#a3c5d9', '#cddfea'];
const RP_GOLD         = '#c9a84c';

/* ---------- options ---------- */

function rp_args(array $argv): array {
    $o = ['dry' => false, 'to' => '', 'month' => '', 'out' => ''];
    foreach (array_slice($argv, 1) as $a) {
        if ($a === '--dry') $o['dry'] = true;
        elseif (preg_match('/^--(to|month|out)=(.+)$/', $a, $m)) $o[$m[1]] = trim($m[2]);
        else { fwrite(STDERR, "Unknown option: $a\n"); exit(2); }
    }
    if ($o['month'] !== '' && !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $o['month'])) { fwrite(STDERR, "--month must look like 2026-10\n"); exit(2); }
    if ($o['to'] !== '' && !filter_var($o['to'], FILTER_VALIDATE_EMAIL)) { fwrite(STDERR, "--to needs one email address\n"); exit(2); }
    return $o;
}

function rp_say(string $s): void { echo date('Y-m-d H:i:s') . '  ' . $s . "\n"; }

/* ---------- the month ---------- */

function rp_month_label(string $month): string { return date('F Y', strtotime($month . '-01')); }
function rp_month_slug(string $month): string { return strtolower(date('F-Y', strtotime($month . '-01'))); }

/** The report covers the 1st up to the day before the last day: it is built ON the last day, which is not over
    yet. Always the same window, also when a past month is rebuilt, so a rebuild matches what was checked. */
function rp_window(string $month): array {
    $tz = new DateTimeZone(RP_TZ);
    $first = new DateTime($month . '-01 00:00:00', $tz);
    $last = (clone $first)->modify('last day of this month');
    $endDay = (clone $last)->modify('-1 day');
    return [
        'month' => $month, 'label' => rp_month_label($month), 'name' => $first->format('F'),
        'start' => $first->format('Y-m-d'), 'end' => $endDay->format('Y-m-d'),
        'days' => (int)$endDay->format('j'),
        'local_start' => $first->format('Y-m-d\TH:i:s'), 'local_end' => $last->format('Y-m-d\TH:i:s'),   // for created_at (date('c'))
        'ts_start' => $first->getTimestamp(), 'ts_end' => $last->getTimestamp(),
    ];
}

/* ---------- small formatters ---------- */

function rp_n($v): string { return number_format((float)$v); }
function rp_plural($n, string $one, string $many): string { return rp_n($n) . ' ' . ((int)$n === 1 ? $one : $many); }
function rp_dur($sec): string { $sec = (int)round((float)$sec); return $sec >= 60 ? intdiv($sec, 60) . 'm ' . ($sec % 60) . 's' : $sec . 's'; }
function rp_size(int $b): string { return $b >= 1048576 ? number_format($b / 1048576, 1) . ' MB' : max(1, (int)round($b / 1024)) . ' KB'; }

/** Whole-number percentages that add up to exactly 100 (largest remainder). */
function rp_shares(array $values): array {
    $total = array_sum($values);
    if ($total <= 0) return array_map(fn() => 0, $values);
    $raw = []; $floor = []; $sum = 0;
    foreach ($values as $k => $v) { $raw[$k] = $v / $total * 100; $floor[$k] = (int)floor($raw[$k]); $sum += $floor[$k]; }
    $rem = []; foreach ($raw as $k => $v) $rem[$k] = $v - $floor[$k];
    arsort($rem);
    foreach (array_keys($rem) as $k) { if ($sum >= 100) break; $floor[$k]++; $sum++; }
    return $floor;
}

/** Segments of a stacked bar: rounded ends on the first and last cell only. */
function rp_segments(array $items): array {
    $n = count($items); $out = [];
    foreach (array_values($items) as $i => $it) {
        $r = $n === 1 ? '999px' : ($i === 0 ? '999px 0 0 999px' : ($i === $n - 1 ? '0 999px 999px 0' : '0'));
        $out[] = ['W' => $it['pct'], 'COLOR' => $it['color'], 'RADIUS' => $r];
    }
    return $out;
}

/** A ranking bar: the filled part, plus the empty rest of the track unless it is full. */
function rp_bar_row(float $pct, bool $last): array {
    $pct = max(2, min(100, (int)round($pct)));
    return ['W' => $pct, 'REST' => 100 - $pct, 'PAD' => $last ? '' : 'padding:0 0 13px;', '_if' => ['REST' => $pct < 100]];
}

/** A page's name for people: the title DFC gave it, without the brand part. */
function rp_page_name(string $title, string $path): string {
    if ($path === '/' || $path === '/index.html' || $path === '') return 'Homepage';
    $t = trim(preg_split('/\s+[|\x{2013}\x{2014}-]\s+/u', $title)[0] ?? '');
    if ($t === '' || stripos($t, 'not set') !== false) {
        $t = ucfirst(str_replace(['-', '_'], ' ', preg_replace('/\.html$/', '', basename($path))));
    }
    return $t;
}

/* ---------- the template ---------- */

/** Fill the template. $vals: slot => plain text (escaped here). $rows: ROW name => list of slot maps (each may
    carry '_if' => [name => bool] for IF blocks inside the row). $ifs: IF name => keep?
    Never find-and-replace sample numbers: only named slots exist. */
function rp_fill(string $tpl, array $vals, array $rows, array $ifs): string {
    $esc = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $doIfs = function (string $html, array $ifs): string {
        foreach ($ifs as $name => $keep) {
            $html = (string)preg_replace_callback('/<!--IF:' . $name . '-->(.*?)<!--\/IF:' . $name . '-->/s', fn($m) => $keep ? $m[1] : '', $html);
        }
        return $html;
    };
    $html = $doIfs($tpl, $ifs);
    foreach ($rows as $name => $items) {
        $html = (string)preg_replace_callback('/<!--ROW:' . $name . '-->(.*?)<!--\/ROW:' . $name . '-->/s',
            function ($m) use ($items, $esc, $doIfs, $name) {
                $cells = [];
                foreach ($items as $it) {
                    $one = $doIfs($m[1], $it['_if'] ?? []);
                    foreach ($it as $k => $v) if ($k !== '_if') $one = str_replace('{{' . $k . '}}', $esc($v), $one);
                    $cells[] = $one;
                }
                if ($name === 'SRCLEG') {          // legend: two per row; an odd last row gets an empty half
                    $trs = [];
                    foreach (array_chunk($cells, 2) as $pair) {
                        if (count($pair) === 1) $pair[] = '<td width="50%">&nbsp;</td>';
                        $trs[] = '<tr>' . implode('', $pair) . '</tr>';
                    }
                    return implode("\n", $trs);
                }
                return implode('', $cells);
            }, $html);
    }
    foreach ($vals as $k => $v) $html = str_replace('{{' . $k . '}}', $esc($v), $html);
    // THE CHECK: one leftover slot or marker and nothing is stored or sent
    if (preg_match('/\{\{[A-Z_]+\}\}|<!--(ROW|IF):|<!--\/(ROW|IF):/', $html, $m)) throw new Exception('Template still has an unfilled part: ' . $m[0]);
    return $html;
}

/* ---------- Google (the dashboard's DFC-only key) ---------- */

/** One Google call, no cache. Throws on any failure: a report never quietly shows a half answer. */
function rp_google(string $url, array $body, string $scope): array {
    $tok = ga_token($scope);
    if (!$tok) throw new Exception('Google sign-in failed (GA_SA_JSON).');
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 40,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $tok, 'Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($body)]);
    $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $data = is_string($res) ? json_decode($res, true) : null;
    if ($code !== 200 || !is_array($data)) throw new Exception("Google HTTP $code: " . mb_substr((string)$res, 0, 200));
    return $data;
}

function rp_ga(array $body): array {
    return rp_google('https://analyticsdata.googleapis.com/v1beta/properties/' . GA_PROPERTY . ':runReport', $body, 'https://www.googleapis.com/auth/analytics.readonly');
}

/** rows -> [[dims...], [metrics...]] */
function rp_ga_rows(array $r): array {
    $out = [];
    foreach ((array)($r['rows'] ?? []) as $row) {
        $out[] = [array_map(fn($d) => (string)$d['value'], (array)($row['dimensionValues'] ?? [])), array_map(fn($m) => $m['value'], (array)($row['metricValues'] ?? []))];
    }
    return $out;
}

/** Where a session came from, in the words the report uses. AI assistants only when the source says so. */
function rp_source_bucket(string $channel, string $source, string $medium): string {
    $s = strtolower($source); $c = strtolower($channel); $md = strtolower($medium);
    if (preg_match('/chatgpt|openai|perplexity|claude\.ai|anthropic|gemini\.google|bard\.google|copilot\.microsoft|copilot\.com|you\.com|phind|meta\.ai/', $s)) return 'AI assistants';
    if (strpos($md, 'googlemaps') !== false || strpos($md, 'gbp') !== false || strpos($s, 'maps.google') !== false) return 'Google Maps';
    if ($c === 'organic search') return strpos($s, 'google') !== false ? 'Google search' : 'Other search engines';
    if ($c === 'paid search') return strpos($s, 'google') !== false ? 'Google ads' : 'Paid ads';
    if ($c === 'direct') return 'Typed your address in';
    if (strpos($c, 'social') !== false) return 'Social media';
    if ($c === 'email') return 'Email';
    return 'Other sites';
}

function rp_gather_ga(array $w): array {
    $dr = [['startDate' => $w['start'], 'endDate' => $w['end']]];
    $m = fn(...$n) => array_map(fn($x) => ['name' => $x], $n);
    $tot = rp_ga_rows(rp_ga(['dateRanges' => $dr, 'metrics' => $m('totalUsers', 'screenPageViews', 'sessions', 'screenPageViewsPerSession', 'averageSessionDuration')]));
    $nvr = rp_ga_rows(rp_ga(['dateRanges' => $dr, 'dimensions' => $m('newVsReturning'), 'metrics' => $m('totalUsers')]));
    $daily = rp_ga_rows(rp_ga(['dateRanges' => $dr, 'dimensions' => $m('date'), 'metrics' => $m('totalUsers'), 'limit' => 40]));
    $pages = rp_ga_rows(rp_ga(['dateRanges' => $dr, 'dimensions' => $m('pagePath', 'pageTitle'), 'metrics' => $m('screenPageViews'),
        'orderBys' => [['metric' => ['metricName' => 'screenPageViews'], 'desc' => true]], 'limit' => 80]));
    $src = rp_ga_rows(rp_ga(['dateRanges' => $dr, 'dimensions' => $m('sessionDefaultChannelGroup', 'sessionSource', 'sessionMedium'), 'metrics' => $m('sessions'), 'limit' => 300]));
    $dev = rp_ga_rows(rp_ga(['dateRanges' => $dr, 'dimensions' => $m('deviceCategory'), 'metrics' => $m('sessions')]));
    $ev = rp_ga_rows(rp_ga(['dateRanges' => $dr, 'dimensions' => $m('eventName'), 'metrics' => $m('eventCount'),
        'dimensionFilter' => ['filter' => ['fieldName' => 'eventName', 'inListFilter' => ['values' => ['phone_call_click', 'text_click']]]]]));

    $t = $tot[0][1] ?? [0, 0, 0, 0, 0];
    $g = ['visitors' => (int)$t[0], 'views' => (int)$t[1], 'sessions' => (int)$t[2], 'ppv' => (float)$t[3], 'dur' => (float)$t[4]];

    $nr = ['new' => 0, 'returning' => 0];
    foreach ($nvr as $r) if (isset($nr[$r[0][0]])) $nr[$r[0][0]] += (int)$r[1][0];
    $g['newret'] = $nr;

    $week = array_fill(1, 7, 0);                                       // 1 = Monday
    foreach ($daily as $r) { $d = DateTime::createFromFormat('!Ymd', $r[0][0]); if ($d) $week[(int)$d->format('N')] += (int)$r[1][0]; }
    $g['week'] = $week;

    $byPath = [];
    foreach ($pages as $r) {
        [$path, $title] = $r[0]; $v = (int)$r[1][0];
        $path = preg_replace('/\?.*$/', '', $path);
        if ($path === '/index.html') $path = '/';
        if (preg_match('#^/(login|api|employee)(/|$)#', $path)) continue;          // the dashboard and staff pages are not the website
        if (!isset($byPath[$path])) $byPath[$path] = ['views' => 0, 'title' => $title, 'best' => 0];
        $byPath[$path]['views'] += $v;
        if ($v > $byPath[$path]['best']) { $byPath[$path]['best'] = $v; $byPath[$path]['title'] = $title; }
    }
    uasort($byPath, fn($a, $b) => $b['views'] <=> $a['views']);
    $g['titles'] = array_map(fn($p) => $p['title'], $byPath);
    $g['pages'] = [];
    foreach (array_slice($byPath, 0, 5, true) as $path => $p) if ($p['views'] > 0) $g['pages'][] = ['name' => rp_page_name($p['title'], (string)$path), 'path' => $path, 'views' => $p['views']];

    $b = [];
    foreach ($src as $r) { $k = rp_source_bucket($r[0][0], $r[0][1], $r[0][2] ?? ''); $b[$k] = ($b[$k] ?? 0) + (int)$r[1][0]; }
    $g['sources'] = $b;

    $dv = [];
    $names = ['mobile' => 'Phone', 'desktop' => 'Computer', 'tablet' => 'Tablet'];
    foreach ($dev as $r) { $k = $names[strtolower($r[0][0])] ?? null; if ($k) $dv[$k] = ($dv[$k] ?? 0) + (int)$r[1][0]; }
    $g['devices'] = $dv;

    $g['events'] = ['phone_call_click' => 0, 'text_click' => 0];
    foreach ($ev as $r) $g['events'][$r[0][0]] = (int)$r[1][0];
    return $g;
}

/** Search Console for the month, or null when it cannot be read (left out, never faked). */
function rp_gather_google(array $w): ?array {
    $url = 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode(GSC_SITE) . '/searchAnalytics/query';
    $scope = 'https://www.googleapis.com/auth/webmasters.readonly';
    try {
        $tot = rp_google($url, ['startDate' => $w['start'], 'endDate' => $w['end']], $scope);
        $q = rp_google($url, ['startDate' => $w['start'], 'endDate' => $w['end'], 'dimensions' => ['query'], 'rowLimit' => 25], $scope);
    } catch (Throwable $e) {
        rp_say('Found on Google left out: ' . $e->getMessage());
        return null;
    }
    $r = $tot['rows'][0] ?? null;
    if (!$r || (int)$r['impressions'] < 1) { rp_say('Found on Google left out: Search Console has nothing for the month'); return null; }
    $terms = [];
    foreach ((array)($q['rows'] ?? []) as $row) {
        if ((int)$row['clicks'] < 1) continue;                                   // a term with 0 clicks is not shown
        $terms[] = ['term' => (string)$row['keys'][0], 'clicks' => (int)$row['clicks'], 'pos' => (float)$row['position']];
    }
    usort($terms, fn($a, $b) => [$b['clicks'], $a['pos']] <=> [$a['clicks'], $b['pos']]);
    return ['impr' => (int)$r['impressions'], 'clicks' => (int)$r['clicks'], 'ctr' => (float)$r['ctr'], 'pos' => (float)$r['position'], 'terms' => array_slice($terms, 0, 5)];
}

/** Form enquiries: what the website's own forms (estimator, AI kitchen tool) sent to the dashboard's Messages.
    The Jobber form on the contact page is counted in Jobber, not here. */
function rp_gather_forms(array $w): int {
    $st = db()->prepare('SELECT COUNT(*) FROM messages WHERE created_at >= ? AND created_at < ?');
    $st->execute([$w['local_start'], $w['local_end']]);
    return (int)$st->fetchColumn();
}

/** The smart search log (/data/ask-log/YYYY-MM.jsonl, one line per question). null when nobody asked (card left
    out). Questions: a picks file wins (report-picks-YYYY-MM.json in the dashboard folder), else a careful auto-pick
    that skips anything carrying a phone, email, address or link. Check them before the 2nd (picked by hand). */
function rp_gather_smart(array $w, array $titles): ?array {
    $dir = (is_dir('/data') ? '/data' : sys_get_temp_dir()) . '/ask-log';
    $tz = new DateTimeZone(RP_TZ);
    $rows = [];
    foreach ([-1, 0, 1] as $off) {
        $f = $dir . '/' . date('Y-m', strtotime($w['start'] . " $off month")) . '.jsonl';
        if (!is_file($f)) continue;
        foreach (file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $j = json_decode($line, true);
            if (!is_array($j) || ($j['status'] ?? '') !== 'answered') continue;
            try { $ts = (new DateTime((string)($j['t'] ?? '')))->setTimezone($tz)->getTimestamp(); } catch (Exception $e) { continue; }
            if ($ts >= $w['ts_start'] && $ts < $w['ts_end']) $rows[] = $j;
        }
    }
    if (!$rows) return null;
    $people = []; $links = []; $qs = [];
    foreach ($rows as $r) {
        $people[(string)($r['v'] ?? '')] = 1;
        $u = (string)(($r['links'] ?? [])[0] ?? '');
        if ($u !== '') $links[$u] = ($links[$u] ?? 0) + 1;
        $t = trim((string)($r['q'] ?? ''));
        $k = mb_strtolower($t);
        if ($t !== '') { $qs[$k] = $qs[$k] ?? ['text' => $t, 'n' => 0]; $qs[$k]['n']++; }
    }
    $top = null;
    if ($links) {
        arsort($links); $u = (string)array_key_first($links);
        $path = (string)parse_url($u, PHP_URL_PATH);
        $top = ['url' => preg_match('#^https?://#', $u) ? $u : SITE_URL . '/' . ltrim($u, '/'), 'title' => rp_page_name((string)($titles[$path] ?? ''), $path), 'n' => $links[$u]];
    }
    $picks = dash_dir() . '/report-picks-' . $w['month'] . '.json';
    if (is_file($picks)) {
        $asked = array_values(array_filter(array_map('trim', (array)json_decode((string)file_get_contents($picks), true))));
    } else {
        $ok = array_filter($qs, function ($q) {
            $t = $q['text'];
            if (preg_match('/@|https?:|www\.|\[(email|number)\]|\d[\d\s().-]{6,}\d|\b\d{2,6}\s+\w+\s+(st|street|rd|road|ave|avenue|dr|drive|ln|lane|ct|court|blvd|way|pl|place|pike)\b/i', $t)) return false;
            return str_word_count($t) >= 4 && mb_strlen($t) <= 140;
        });
        uasort($ok, fn($a, $b) => [$b['n'], (int)(substr($b['text'], -1) === '?'), mb_strlen($b['text'])] <=> [$a['n'], (int)(substr($a['text'], -1) === '?'), mb_strlen($a['text'])]);
        $asked = array_map(fn($q) => $q['text'], array_slice(array_values($ok), 0, 4));
    }
    $asked = array_map(fn($t) => mb_strtoupper(mb_substr($t, 0, 1)) . mb_substr($t, 1), $asked);   // first letter only
    return ['questions' => count($rows), 'people' => count($people), 'top' => $top, 'asked' => $asked, 'picked_by_file' => is_file($picks)];
}

/** Looking after your site: checks, good checks from iCreate Monitoring, which checks around the clock (never the
    dashboard's own status checks). Signed with this site's own monitoring secret. null = not set up yet (card left
    out and the run says so loudly); a set-up that fails stops the build, so it is fixed before the 2nd. */
function rp_gather_care(array $w): ?array {
    $site = (string)getenv('MONITOR_SITE'); $secret = (string)getenv('MONITOR_SECRET');
    if ($site === '' || $secret === '') return null;
    $ts = time();
    $sig = hash_hmac('sha256', 'report|' . $site . '|' . $w['start'] . '|' . $w['end'] . '|' . $ts, $secret);
    $ch = curl_init(RP_MONITOR_URL . '?' . http_build_query(['site' => $site, 'from' => $w['start'], 'to' => $w['end'], 'ts' => $ts, 'sig' => $sig]));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 25, CURLOPT_USERAGENT => 'Mozilla/5.0 (DFCReport/1.0)']);
    $body = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $err = curl_error($ch);
    $j = json_decode((string)$body, true);
    if ($err || $code !== 200 || empty($j['ok'])) throw new Exception('Monitoring: HTTP ' . $code . ' ' . ($err ?: mb_substr((string)$body, 0, 200)));
    if ((int)$j['checks'] < 1) throw new Exception("Monitoring has no checks for {$w['start']} to {$w['end']}.");
    return ['checks' => (int)$j['checks'], 'good' => (int)$j['good']];
}

/** Issues we found and fixed: from the SITE LOG, never from monitoring. Entries dated inside the report's range with
    both "Kind: fix" and "Live: yes". Read only. null = no site log on the server (row left out). */
function rp_gather_fixes(array $w): ?int {
    $f = (string)(getenv('SITE_LOG') ?: dash_dir() . '/site-log.md');
    if (!is_file($f)) { rp_say('Fixes row left out: no site log at ' . $f); return null; }
    $text = (string)file_get_contents($f);
    $at = stripos($text, '## CHANGES');
    if ($at === false) { rp_say('Fixes row left out: the site log has no "## CHANGES" part'); return null; }
    $n = 0;
    foreach (preg_split('/\n(?=\d{4}-\d{2}-\d{2}[ \t])/', substr($text, $at)) as $entry) {
        if (!preg_match('/^(\d{4}-\d{2}-\d{2})/', $entry, $d) || $d[1] < $w['start'] || $d[1] > $w['end']) continue;
        if (preg_match('/^\s*Kind:\s*fix\b/mi', $entry) && preg_match('/^\s*Live:\s*yes\b/mi', $entry)) $n++;
    }
    return $n;
}

/** Uptime as a person reads it, rounded DOWN: 99.96% must never print as 100%. */
function rp_uptime(int $good, int $checks): string {
    if ($checks < 1) return '';
    if ($good >= $checks) return '100%';
    $u = 100 * $good / $checks;
    $s = number_format(floor($u * 10) / 10, 1);
    if ($s === '100.0') $s = number_format(floor($u * 100) / 100, 2);
    return $s . '%';
}

/* ---------- the report ---------- */

function rp_render(array $w, array $g, ?array $google, int $forms, ?array $smart, ?array $care, ?int $fixes): array {
    $vals = [
        'TITLE' => SITE_NAME . ': your website in ' . $w['label'],
        'PREHEADER' => rp_plural($g['visitors'], 'person', 'people') . ' visited your website in ' . $w['name'] . '.',
        'COMPANY' => SITE_NAME, 'MONTH_LABEL' => $w['label'], 'MONTH_NAME' => $w['name'], 'DOMAIN' => SITE_DOMAIN,
        'VISITORS' => rp_n($g['visitors']), 'PAGE_VIEWS' => rp_n($g['views']),
        'PPV' => number_format($g['ppv'], 1), 'TIME_ON_SITE' => rp_dur($g['dur']),
    ];
    $rows = []; $ifs = [];
    if ($g['visitors'] < 1) throw new Exception('Google Analytics shows no visitors for the month: check the GA connection before anything is stored.');

    // visitors: first time vs came back (a 0 share is left out of the bar and the legend)
    $sh = rp_shares(['new' => $g['newret']['new'], 'returning' => $g['newret']['returning']]);
    $vals['NEW_PCT'] = $sh['new']; $vals['RET_PCT'] = $sh['returning'];
    $ifs['NEWLEG'] = $sh['new'] > 0; $ifs['RETLEG'] = $sh['returning'] > 0;
    $split = [];
    if ($sh['new'] > 0) $split[] = ['pct' => $sh['new'], 'color' => '#1a6fa0'];
    if ($sh['returning'] > 0) $split[] = ['pct' => $sh['returning'], 'color' => '#a3c5d9'];
    if (!$split) $split[] = ['pct' => 100, 'color' => '#1a6fa0'];
    $rows['SPLIT'] = rp_segments($split);
    $perDay = $w['days'] ? $g['visitors'] / $w['days'] : 0;
    $vals['VISITORS_LINE'] = $perDay >= 1.5
        ? 'About ' . rp_plural(round($perDay), 'person', 'people') . ' a day found their way to your website.'
        : rp_plural($g['visitors'], 'person', 'people') . ' found their way to your website this month.';

    // contacts received: one column per channel above 0; the card only when one is
    $ch = [];
    if ($forms > 0) $ch[] = ['ICON' => 'form', 'LABEL' => 'Form enquiries', 'N' => $forms, 'word' => [$forms === 1 ? 'form enquiry' : 'form enquiries']];
    if ($g['events']['phone_call_click'] > 0) $ch[] = ['ICON' => 'phone', 'LABEL' => 'Taps to call', 'N' => $g['events']['phone_call_click'], 'word' => [$g['events']['phone_call_click'] === 1 ? 'tap to call' : 'taps to call']];
    if ($g['events']['text_click'] > 0) $ch[] = ['ICON' => 'chat', 'LABEL' => 'Texts', 'N' => $g['events']['text_click'], 'word' => [$g['events']['text_click'] === 1 ? 'tap to text' : 'taps to text']];
    $ifs['CONTACTS'] = (bool)$ch;
    $contactsTotal = array_sum(array_column($ch, 'N'));
    if ($ch) {
        $cw = (int)floor(100 / count($ch));
        $rows['CONTACT'] = [];
        foreach ($ch as $i => $c) $rows['CONTACT'][] = ['CW' => $cw, 'ICON' => $c['ICON'], 'LABEL' => $c['LABEL'], 'N' => rp_n($c['N']), '_if' => ['CGAP' => $i > 0]];
        $parts = array_map(fn($c) => rp_n($c['N']) . ' ' . $c['word'][0], $ch);
        $list = count($parts) > 1 ? implode(', ', array_slice($parts, 0, -1)) . ' and ' . end($parts) : $parts[0];
        $vals['CONTACTS_LINE'] = ucfirst($list) . ' came through your website.';
    }

    // busiest days (a day with no visits shows its bar empty and no figure)
    $short = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
    $full = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
    $max = max($g['week']); $rows['DAY'] = [];
    foreach ($g['week'] as $d => $v) {
        $bar = $max > 0 ? (int)round($v / $max * 84) : 0;
        $rows['DAY'][] = ['VALUE' => $v > 0 ? rp_n($v) : '', 'SPACE' => 84 - $bar, 'BAR' => $bar, 'NAME' => $short[$d]];
    }
    $best = (int)array_search($max, $g['week'], true);
    $vals['DAYS_LINE'] = $full[$best] . ' was your busiest day, with ' . rp_plural($max, 'visitor', 'visitors') . '.';

    // Found on Google (stats above 0 only; terms with clicks only)
    $ifs['GOOGLE'] = (bool)$google;
    if ($google) {
        $stats = [['Impressions', rp_n($google['impr'])]];
        if ($google['clicks'] > 0) { $stats[] = ['Clicks', rp_n($google['clicks'])]; $stats[] = ['Click rate', number_format($google['ctr'] * 100, 1) . '%']; }
        $stats[] = ['Avg position', number_format($google['pos'], 1)];
        $sw = (int)floor(100 / count($stats));
        $rows['GSTAT'] = [];
        foreach ($stats as $i => [$l, $v]) $rows['GSTAT'][] = ['SW' => $sw, 'LABEL' => $l, 'VAL' => $v, '_if' => ['SSP' => $i > 0]];
        $vals['GOOGLE_LINE'] = 'People saw you on Google ' . rp_n($google['impr']) . ' times' . ($google['clicks'] > 0 ? ' and clicked through ' . rp_plural($google['clicks'], 'time', 'times') : '') . '.';
        $ifs['TERMS'] = (bool)$google['terms'];
        $top = max(1, $google['terms'] ? max(array_column($google['terms'], 'clicks')) : 1);
        $rows['TERM'] = [];
        foreach ($google['terms'] as $i => $t) {
            $rows['TERM'][] = ['TERM' => $t['term'], 'CLICKS' => rp_plural($t['clicks'], 'click', 'clicks'), 'POS' => number_format($t['pos'], 1)]
                + rp_bar_row($t['clicks'] / $top * 100, $i === count($google['terms']) - 1);
        }
    }

    // Smart search (only when someone asked)
    $ifs['SMART'] = $smart !== null;
    if ($smart !== null) {
        $vals['S_QUESTIONS'] = rp_n($smart['questions']); $vals['S_PEOPLE'] = rp_n($smart['people']);
        $vals['SMART_LINE'] = rp_plural($smart['people'], 'person', 'people') . ' asked your website a question, ' . rp_plural($smart['questions'], 'question', 'questions') . ' in all.';
        $ifs['SMARTTOP'] = (bool)$smart['top'];
        if ($smart['top']) {
            $vals['S_TOP_URL'] = $smart['top']['url']; $vals['S_TOP_TITLE'] = $smart['top']['title'];
            $vals['S_TOP_LINE'] = rp_plural($smart['top']['n'], 'question', 'questions') . ' led people to your ' . $smart['top']['title'] . ' page.';
        }
        $ifs['ASKED'] = (bool)$smart['asked'];
        $rows['ASK'] = array_map(fn($t) => ['TEXT' => $t], $smart['asked']);
    }

    // most visited pages
    $topViews = max(1, $g['pages'] ? $g['pages'][0]['views'] : 1);
    $rows['PAGE'] = [];
    foreach ($g['pages'] as $i => $p) {
        $name = mb_strlen($p['name']) > 52 ? rtrim(mb_substr($p['name'], 0, 50)) . "\u{2026}" : $p['name'];
        $rows['PAGE'][] = ['NAME' => $name, 'VIEWS' => rp_n($p['views'])] + rp_bar_row($p['views'] / $topViews * 100, $i === count($g['pages']) - 1);
    }
    $p0 = $g['pages'][0];
    $vals['PAGES_LINE'] = $p0['name'] === 'Homepage'
        ? 'Your homepage was the most visited page, with ' . rp_plural($p0['views'], 'view', 'views') . '.'
        : "\u{201C}" . $p0['name'] . "\u{201D} was your most visited page, with " . rp_plural($p0['views'], 'view', 'views') . '.';

    // where visitors came from: AI keeps the gold; at most four blues (the rest join Other sites)
    $src = $g['sources']; arsort($src);
    $ai = $src['AI assistants'] ?? 0; unset($src['AI assistants']);
    $keep = array_slice($src, 0, 3, true); $rest = array_slice($src, 3, null, true);
    if ($rest) { $other = array_sum($rest) + ($keep['Other sites'] ?? 0); unset($keep['Other sites']); if ($other > 0) $keep['Other sites'] = $other; }
    if ($ai > 0) $keep['AI assistants'] = $ai;
    arsort($keep);
    $pcts = rp_shares($keep); $bi = 0; $items = [];
    foreach ($keep as $k => $v) {
        if ($pcts[$k] <= 0) continue;
        $items[] = ['name' => $k, 'pct' => $pcts[$k], 'color' => $k === 'AI assistants' ? RP_GOLD : RP_BLUES[min($bi++, 3)]];
    }
    $rows['SRCSEG'] = rp_segments($items);
    $rows['SRCLEG'] = array_map(fn($it) => ['LW' => 50, 'COLOR' => $it['color'], 'NAME' => $it['name'], 'PCT' => $it['pct']], $items);
    $lead = $items[0] ?? null;
    $phrase = ['Google search' => 'a Google search', 'Google Maps' => 'your Google Maps listing', 'Typed your address in' => 'typing your address in',
               'AI assistants' => 'an AI assistant', 'Social media' => 'social media', 'Other sites' => 'links on other sites',
               'Other search engines' => 'other search engines', 'Google ads' => 'your Google ads', 'Paid ads' => 'your ads', 'Email' => 'email'];
    $vals['SOURCES_LINE'] = !$lead ? 'Your visitors found you in many ways.'
        : ($lead['pct'] > 50 ? 'Most of your visitors found you through ' : 'More of your visitors found you through ') . $phrase[$lead['name']] . ($lead['pct'] > 50 ? '.' : ' than any other way.');

    // devices
    arsort($g['devices']); $dp = rp_shares($g['devices']); $dItems = []; $di = 0;
    foreach ($g['devices'] as $k => $v) if ($dp[$k] > 0) $dItems[] = ['name' => $k, 'pct' => $dp[$k], 'color' => RP_BLUES[min($di++, 2)]];
    $rows['DEVSEG'] = rp_segments($dItems);
    $rows['DEVLEG'] = array_map(fn($it) => ['LW' => 33, 'COLOR' => $it['color'], 'NAME' => $it['name'], 'PCT' => $it['pct']], $dItems);

    // Looking after your site: filled by code only, no AI. Rows at 0 are left out.
    $ifs['CARE'] = (bool)$care;
    if ($care) {
        $up = rp_uptime($care['good'], $care['checks']);
        $vals['C_CHECKS'] = rp_n($care['checks']); $vals['C_UPTIME'] = $up;
        $fx = (int)($fixes ?? 0);
        $ifs['CARE_FIXED'] = $fx > 0; $vals['C_FIXED'] = rp_n($fx);
        $vals['UP_STYLE'] = $fx > 0 ? 'border-bottom:1px solid #202b3b;padding:12px 0;' : 'padding:12px 0 0;';   // the last row has no rule
        $vals['CARE_LINE'] = 'We checked your website ' . rp_n($care['checks']) . ' times' . ($up === '100%' ? ' and it stayed online all month.' : '. It was online ' . $up . ' of the month.');
    }

    // What happened this month: fill once without it to learn every number the report prints, write it (Gemini,
    // checked) or fall back to the code line, then fill for real.
    $tpl = (string)file_get_contents(__DIR__ . '/template.html');
    $vals['SUMMARY'] = '';
    $printed = rp_numbers(strip_tags(rp_fill($tpl, $vals, $rows, $ifs)));
    $facts = ['Visitors: ' . $vals['VISITORS'], 'Page views: ' . $vals['PAGE_VIEWS'], 'Pages per visit: ' . $vals['PPV'], 'Average time on the website: ' . $vals['TIME_ON_SITE']];
    if ($sh['new'] > 0) $facts[] = 'First time here: ' . $sh['new'] . '%';
    if ($sh['returning'] > 0) $facts[] = 'Came back: ' . $sh['returning'] . '%';
    foreach ($ch as $c) $facts[] = $c['LABEL'] . ': ' . rp_n($c['N']);
    $facts[] = 'Busiest day of the week: ' . $full[$best] . ', with ' . rp_n($max) . ' visitors';
    $facts[] = 'Most visited page: ' . $p0['name'] . ', with ' . rp_n($p0['views']) . ' views';
    if ($items) $facts[] = 'How visitors found your website (shares of all visits): ' . implode(', ', array_map(fn($it) => 'by ' . $phrase[$it['name']] . ': ' . $it['pct'] . '%', $items));
    if ($items && $items[0]['pct'] <= 50) $facts[] = 'No single way brought most visitors: the largest, ' . $phrase[$items[0]['name']] . ', was ' . $items[0]['pct'] . '%, so never say "most" about where visitors came from';
    if ($dItems) $facts[] = 'Devices: ' . implode(', ', array_map(fn($it) => $it['name'] . ' ' . $it['pct'] . '%', $dItems));
    if ($google) {
        $facts[] = 'Times seen on Google: ' . rp_n($google['impr']);
        if ($google['clicks'] > 0) $facts[] = 'Clicks from Google: ' . rp_n($google['clicks']);
        if ($google['terms']) $facts[] = 'Top Google search term: "' . $google['terms'][0]['term'] . '", ' . rp_plural($google['terms'][0]['clicks'], 'click', 'clicks');
    }
    if ($smart !== null) {
        $facts[] = 'Questions asked in the smart search: ' . $vals['S_QUESTIONS'];
        $facts[] = 'People who asked the smart search: ' . $vals['S_PEOPLE'];
        if ($smart['top']) $facts[] = 'Page the smart search sent people to most: ' . $smart['top']['title'];
        foreach ($smart['asked'] as $q) $facts[] = 'A question someone asked: "' . $q . '"';
    }
    $fallback = 'Your website had ' . rp_plural($g['visitors'], 'visitor', 'visitors') . ($contactsTotal > 0 ? ', and ' . rp_n($contactsTotal) . ' of them got in touch.' : '.');
    $sum = rp_summary($w, $facts, $printed, $fallback, ['sources' => array_column($items, 'pct', 'name'), 'devices' => array_column($dItems, 'pct', 'name')]);
    $vals['SUMMARY'] = $sum['text'];

    $html = rp_fill($tpl, $vals, $rows, $ifs);
    if (preg_match_all('/\ssrc="(?!https:\/\/)([^"]*)"/', $html, $m)) throw new Exception('Image without a full https address: ' . $m[1][0]);
    return ['html' => $html, 'subject' => $vals['TITLE'], 'summary' => $sum, 'contacts' => $contactsTotal];
}

/** Every number as a token ("1,697", "91%", "1.3"), the same way for the report and the summary. */
function rp_numbers(string $text): array {
    preg_match_all('/\d[\d,]*(?:\.\d+)?%?/', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $m);
    return array_values(array_unique(array_map(fn($t) => rtrim($t, ',.'), $m[0])));
}

/** The summary at the top (Report Setup: THE SUMMARY AT THE TOP). Gemini Flash, thinking off, given this month's
    printed numbers only; the text is thrown away if it breaks a rule, and the code line is used instead. The report
    never waits on the AI and never goes out without a summary. Returns [text, source ai|fallback, why]. */
function rp_summary(array $w, array $facts, array $printed, string $fallback, array $top = []): array {
    $key = (string)getenv('GOOGLE_AI_KEY');
    if ($key === '') return ['text' => $fallback, 'source' => 'fallback', 'why' => 'no GOOGLE_AI_KEY'];
    $system = <<<EOT
You write the opening lines of a monthly website report, sent to the owner of a small business.
Write 1 or 2 sentences, 45 words at most, plain and warm, speaking to the owner as "you" and "your website".
Rules:
- Use only the facts given. Copy every number exactly as it is written in the facts, with its commas and % sign.
- Never write "X of Y" unless X really is a part of Y.
- Never compare with any other month or period, and do not use words like up, grew, increase, record or compared.
- Give no advice: never write should, consider, recommend or try.
- Never mention a figure that is 0.
- Say "most" visitors or people only for a share over 50%. A smaller share is "more than any other" or just its %.
- Write every share as its % figure exactly as given, never in words (no "half", "a third", "two thirds").
- Never name the business, and never write "the site": always "your website".
- No exclamation marks and no dashes between clauses.
- Plain text only, no quotes around the answer.
An example of the tone, for a different business with made-up numbers:
Your website welcomed 812 visitors in March, and Tuesday was your busiest day, with more people finding you through a Google search than any other way.
EOT;
    $user = "Month: {$w['label']}\nFacts:\n- " . implode("\n- ", $facts);
    $model = (string)(getenv('REPORT_SUMMARY_MODEL') ?: 'gemini-2.5-flash');
    $whys = [];
    for ($try = 1; $try <= 3; $try++) {
        $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent");
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-goog-api-key: ' . $key],
            CURLOPT_POSTFIELDS => json_encode(['systemInstruction' => ['parts' => [['text' => $system]]],
                'contents' => [['role' => 'user', 'parts' => [['text' => $user]]]],
                'generationConfig' => ['temperature' => 0.4, 'maxOutputTokens' => 200, 'thinkingConfig' => ['thinkingBudget' => 0]]])]);
        $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch);
        $text = json_decode((string)$res, true)['candidates'][0]['content']['parts'][0]['text'] ?? '';
        if ($res === false || $code !== 200 || trim((string)$text) === '') {
            return ['text' => $fallback, 'source' => 'fallback', 'why' => 'Gemini did not answer (' . ($err ?: "HTTP $code") . ')' . ($whys ? '; earlier: ' . implode(' | ', $whys) : '')];
        }
        $text = trim((string)preg_replace('/\s+/', ' ', trim((string)$text, " \t\n\r\"\u{201C}\u{201D}")));
        $why = rp_summary_problem($text, $printed, $top);
        if ($why === '') return ['text' => $text, 'source' => 'ai', 'why' => $whys ? 'used try ' . $try . ' (thrown away before: ' . implode(' | ', $whys) . ')' : ''];
        $whys[] = "$why: $text";
    }
    return ['text' => $fallback, 'source' => 'fallback', 'why' => 'AI text thrown away 3 times: ' . implode(' | ', $whys)];
}

/** Why a summary may not be used ('' = fine). */
function rp_summary_problem(string $text, array $printed, array $top = []): string {
    foreach (rp_numbers($text) as $n) if (!in_array($n, $printed, true)) return "number $n is not in the report as printed";
    if (str_word_count((string)preg_replace('/[\d,.%]+/', 'n', $text)) > 45) return 'over 45 words';
    if (preg_match('/[\x{2014}\x{2013}!]|\s-\s/u', $text)) return 'dash or exclamation mark';
    if (preg_match('/\b(up|grew|grow|growth|increase[sd]?|record|compared|comparison|rose|fell|down|drop(ped)?|decline[sd]?|higher|lower|last month|previous)\b/i', (string)preg_replace('/\b(made|making|makes|make) up\b/i', 'made', $text), $m)) return "comparison word \"{$m[0]}\"";
    if (preg_match('/\b(should|consider|recommend\w*|try|might want)\b/i', $text, $m)) return "advice word \"{$m[0]}\"";
    if (preg_match('/\bthe (web)?site\b/i', $text) || stripos($text, 'DFC') !== false) return 'names the site or business instead of "your website"';
    if (preg_match_all('/\bmost (?:of (?:your|the|them|those) )?(?:visitors|people|visits)\b([^.;,]*)/i', $text, $mm)) {
        $map = ['/computer|desktop|laptop/i' => ['devices', 'Computer'], '/phone|mobile/i' => ['devices', 'Phone'], '/tablet|ipad/i' => ['devices', 'Tablet'],
                '/\bai\b|assistant|chatgpt/i' => ['sources', 'AI assistants'], '/social/i' => ['sources', 'Social media'],
                '/maps/i' => ['sources', 'Google Maps'], '/typ(ed|ing)|address|directly/i' => ['sources', 'Typed your address in'],
                '/other sites|links/i' => ['sources', 'Other sites'], '/google/i' => ['sources', 'Google search']];
        foreach ($mm[1] as $clause) {
            $share = !empty($top['sources']) ? max($top['sources']) : 0;
            foreach ($map as $re => [$group, $name]) if (preg_match($re, $clause)) { $share = $top[$group][$name] ?? 0; break; }
            if ($share <= 50) return '"most" for a share under half';
        }
    }
    if (preg_match('/\b(two|three|four|five|six|seven|eight|nine|ten|eleven|twelve|twenty|thirty|forty|fifty|hundred|thousand|dozen|double|twice|half)\b/i', $text, $m)) return "number in words \"{$m[0]}\"";
    return '';
}

/** The PDF, from the SAME filled HTML. Images from disk (the email icons in assets/emails/icons, DFC's logo and our
    logos in img/), Gelasio standing in for Georgia, US Letter, no card split across pages. */
function rp_pdf(string $html): string {
    $vendor = __DIR__ . '/vendor/autoload.php';
    if (!is_file($vendor)) throw new Exception('dompdf is not installed (report/vendor). The Dockerfile installs it.');
    require_once $vendor;
    $icons = realpath(__DIR__ . '/../assets/emails/icons');
    $img = __DIR__ . '/img';
    $fonts = __DIR__ . '/fonts';
    $cache = dash_dir('report-fontcache');
    $pdfHtml = str_replace([RP_ASSET . 'icons/', RP_ASSET, 'https://icreateyoursite.com/email/'], [$icons . '/', $img . '/', $img . '/'], $html);
    // dompdf applies every @media block whatever its condition: it would print the dark-mode and phone styles.
    $pdfHtml = (string)preg_replace('/@media\s*\([^)]*\)\s*\{(?:[^{}]*\{[^{}]*\})*[^{}]*\}/', '', $pdfHtml);
    // the whole report sits in one table cell, and dompdf will not page-break inside a cell: for the PDF that outer
    // wrapper becomes a plain block (same background and padding)
    $pdfHtml = str_replace('<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" class="paper" style="background:#f5f6f8;">' . "\n" . '<tr><td align="center" style="padding:28px 12px 40px;">',
        '<div class="paper" style="background:#f5f6f8;padding:28px 12px 40px;">', $pdfHtml, $c1);
    $pdfHtml = (string)preg_replace('/<\/td><\/tr>\s*<\/table>\s*<\/body>/', '</div></body>', $pdfHtml, 1, $c2);
    if ($c1 !== 1 || $c2 !== 1) throw new Exception('PDF: the report wrapper is not the expected one.');
    // dompdf keeps a block on one page but not a table row: each card becomes its own table inside a block
    $open = '<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;">';
    $gap = '<tr><td class="cardgap" height="14" style="font-size:0;line-height:0;">&nbsp;</td></tr>';
    if (substr_count($pdfHtml, $open) !== 1 || !substr_count($pdfHtml, $gap)) throw new Exception('PDF: the report layout is not the expected one.');
    $pdfHtml = str_replace($open, '<div class="keep">' . $open, $pdfHtml);
    $pdfHtml = str_replace($gap, '</table></div><div style="height:14px;font-size:0;line-height:0;">&nbsp;</div><div class="keep">' . $open, $pdfHtml);
    $cta = '<tr><td class="pad" align="center" style="padding:32px 26px 30px;">';   // the button and footer travel together
    if (substr_count($pdfHtml, $cta) !== 1) throw new Exception('PDF: could not find the button.');
    $pdfHtml = str_replace($cta, '</table></div><div class="keep">' . $open . $cta, $pdfHtml);
    $pdfHtml = (string)preg_replace('/<\/table>(\s*<div style="font:400 13px\/1\.6[^>]*>\s*You receive this)/', '</table></div>$1', $pdfHtml, 1, $n);
    if ($n !== 1) throw new Exception('PDF: could not find the end of the report.');
    // the arrow is not in dompdf's Helvetica: the PDF draws it as a small image instead
    $pdfHtml = str_replace('&rarr;', '<img src="' . $img . '/arrow.png" width="15" height="15" alt="" style="width:15px;height:15px;vertical-align:-1px;">', $pdfHtml);
    $css = "<style>
    @font-face{font-family:'Georgia';font-style:normal;font-weight:400;src:url('$fonts/Gelasio-Regular.ttf') format('truetype');}
    @font-face{font-family:'Georgia';font-style:normal;font-weight:600;src:url('$fonts/Gelasio-SemiBold.ttf') format('truetype');}
    @page{margin:.3in .25in;}
    .keep{page-break-inside:avoid;}
    td[width='34'],table[width='34']{width:34px;max-width:34px;}
    td[align='center'] > table{margin:0 auto;}
  </style>";
    $pdfHtml = str_replace('</head>', $css . "\n</head>", $pdfHtml);
    $k = 0;
    $pdfHtml = (string)preg_replace_callback('/<div class="keep"><table /', function () use (&$k) { $k++; return '<div class="keep" data-k="' . $k . '"><table id="keep-' . $k . '" '; }, $pdfHtml);

    // Keep every card on one page. dompdf ignores page-break-inside:avoid here, so render, see which card landed on
    // two pages, start that card on a new page, and render again. A card taller than a page is left to split.
    $broken = [];
    $dompdf = null;
    for ($pass = 0; $pass < 12; $pass++) {
        $opt = new Dompdf\Options();
        $opt->setChroot([$icons, __DIR__]);
        $opt->setIsRemoteEnabled(false);
        $opt->setFontCache($cache); $opt->setTempDir($cache);
        $opt->setDefaultFont('helvetica');
        $opt->setDefaultPaperSize('letter');
        $dompdf = new Dompdf\Dompdf($opt);
        $pages = [];
        $dompdf->setCallbacks([['event' => 'begin_frame', 'f' => function ($frame, $canvas) use (&$pages) {
            for ($el = $frame->get_node(); $el instanceof DOMElement; $el = $el->parentNode) {
                $id = $el->getAttribute('id');
                if (strpos($id, 'keep-') === 0) { $pages[$id][$canvas->get_page_number()] = 1; return; }
            }
        }]]);
        $dompdf->loadHtml($pdfHtml, 'UTF-8');
        $dompdf->setPaper('letter', 'portrait');
        $dompdf->render();
        $split = null;
        for ($i = 1; $i <= $k; $i++) if (count($pages["keep-$i"] ?? []) > 1 && !isset($broken[$i])) { $split = $i; break; }
        if ($split === null) return (string)$dompdf->output();
        $broken[$split] = 1;
        $pdfHtml = str_replace('<div class="keep" data-k="' . $split . '">', '<div class="keep" data-k="' . $split . '" style="page-break-before:always;">', $pdfHtml);
    }
    return (string)$dompdf->output();
}
