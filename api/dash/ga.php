<?php
/* Google Analytics 4 (property 541346627) and Search Console, read with a DFC-only service account
   (Railway variable GA_SA_JSON: the key JSON, raw or base64). The agency key never lives here.
   Results are cached for an hour so the dashboard stays quick and inside Google's quotas. */
declare(strict_types=1);

function ga_sa(): ?array {
    $raw = trim((string)getenv('GA_SA_JSON'));
    if ($raw === '') return null;
    if ($raw[0] !== '{') $raw = (string)base64_decode($raw, true);
    $j = json_decode($raw, true);
    return is_array($j) && !empty($j['private_key']) && !empty($j['client_email']) ? $j : null;
}
function ga_ready(): bool { return ga_sa() !== null; }

function ga_token(string $scope): ?string {
    static $cache = [];
    if (isset($cache[$scope]) && $cache[$scope][1] > time() + 60) return $cache[$scope][0];
    $sa = ga_sa(); if (!$sa) return null;
    $b64 = fn($s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    $now = time();
    $head = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
    $claim = $b64(json_encode(['iss' => $sa['client_email'], 'scope' => $scope, 'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 3600]));
    if (!openssl_sign("$head.$claim", $sig, $sa['private_key'], 'sha256WithRSAEncryption')) return null;
    $ch = curl_init('https://oauth2.googleapis.com/token');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 20,
        CURLOPT_POSTFIELDS => http_build_query(['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => "$head.$claim." . $b64($sig)])]);
    $res = json_decode((string)curl_exec($ch), true);
    if (empty($res['access_token'])) return null;
    $cache[$scope] = [$res['access_token'], $now + (int)($res['expires_in'] ?? 3600)];
    return $res['access_token'];
}

function google_post(string $url, array $body, string $scope): ?array {
    $ck = 'g_' . md5($url . json_encode($body));
    $hit = kv_get($ck);
    if (is_array($hit) && time() - (int)$hit['at'] < 3600) return $hit['data'];
    $tok = ga_token($scope); if (!$tok) return null;
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 25,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $tok, 'Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($body)]);
    $res = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $data = is_string($res) ? json_decode($res, true) : null;
    if ($code !== 200 || !is_array($data)) { error_log('google ' . $code . ' ' . substr((string)$res, 0, 300)); return null; }
    kv_set($ck, ['at' => time(), 'data' => $data]);
    return $data;
}

/* GA4 Data API runReport. Never list "dateRange" as a dimension: GA adds it itself for two ranges. */
function ga_report(array $body): ?array {
    return google_post('https://analyticsdata.googleapis.com/v1beta/properties/' . GA_PROPERTY . ':runReport', $body, 'https://www.googleapis.com/auth/analytics.readonly');
}

function gsc_query(array $body): ?array {
    return google_post('https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode(GSC_SITE) . '/searchAnalytics/query', $body, 'https://www.googleapis.com/auth/webmasters.readonly');
}

/* rows -> [[dims..., metrics...]] as plain values */
function ga_rows(?array $r): array {
    $out = [];
    foreach ((array)($r['rows'] ?? []) as $row) {
        $out[] = array_merge(array_map(fn($d) => $d['value'], (array)($row['dimensionValues'] ?? [])), array_map(fn($m) => $m['value'], (array)($row['metricValues'] ?? [])));
    }
    return $out;
}

/* Headline totals for a period and the one before it (Overview + Analytics). */
function ga_totals(int $days): ?array {
    $r = ga_report([
        'dateRanges' => [['startDate' => $days . 'daysAgo', 'endDate' => 'yesterday', 'name' => 'cur'], ['startDate' => (2 * $days) . 'daysAgo', 'endDate' => ($days + 1) . 'daysAgo', 'name' => 'prev']],
        'metrics' => [['name' => 'totalUsers'], ['name' => 'sessions'], ['name' => 'screenPageViews']],
    ]);
    if ($r === null) return null;
    $t = ['cur' => [0, 0, 0], 'prev' => [0, 0, 0]];
    foreach ((array)($r['rows'] ?? []) as $row) {
        $k = $row['dimensionValues'][0]['value'] ?? 'cur';
        $t[$k === 'prev' ? 'prev' : 'cur'] = array_map(fn($m) => (int)$m['value'], $row['metricValues']);
    }
    return ['visitors' => $t['cur'][0], 'sessions' => $t['cur'][1], 'views' => $t['cur'][2],
            'prev' => ['visitors' => $t['prev'][0], 'sessions' => $t['prev'][1], 'views' => $t['prev'][2]]];
}

function ga_events(int $days, array $names): array {
    $r = ga_report(['dateRanges' => [['startDate' => $days . 'daysAgo', 'endDate' => 'yesterday']], 'dimensions' => [['name' => 'eventName']],
        'metrics' => [['name' => 'eventCount']], 'dimensionFilter' => ['filter' => ['fieldName' => 'eventName', 'inListFilter' => ['values' => $names]]]]);
    $out = array_fill_keys($names, 0);
    foreach (ga_rows($r) as [$n, $c]) $out[$n] = (int)$c;
    return $out;
}

function pct_change(int $cur, int $prev): ?int { return $prev > 0 ? (int)round(($cur - $prev) * 100 / $prev) : null; }
