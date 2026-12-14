<?php
/* Analytics tab data (Analytics/How it works.txt). Enquiries come from our own database (the
   accurate count). DFC publishes no prices, so there is no money figure: enquiries carry that
   section on their own. Traffic from GA4; AI assistants get their own line (GA4's own channel
   when it has sessions, otherwise referrer hosts taken OUT of Referral, never both). */
declare(strict_types=1);

const AI_HOSTS = ['chatgpt.com', 'chat.openai.com', 'perplexity.ai', 'www.perplexity.ai', 'claude.ai', 'gemini.google.com', 'copilot.microsoft.com', 'chat.deepseek.com', 'grok.com'];

function rows_html(array $pairs, bool $money = false): string {
    $o = '<div class="ics-rows">';
    foreach ($pairs as [$label, $val]) $o .= '<div class="ics-rows__row"><span class="ics-rows__label" title="' . h($label) . '">' . $label . '</span><span class="ics-rows__val">' . $val . '</span></div>';
    return $o . '</div>';
}

function page_label(string $path, string $title): string {
    if ($path === '/' || $path === '') return 'Home';
    $t = trim(preg_split('/\s+[|\x{2014}]\s+/u', $title)[0] ?? '');
    return h($t !== '' && stripos($t, 'not set') === false ? $t : $path);
}

function analytics_payload(int $days): array {
    $label = $days === 365 ? 'last 12 months' : 'last ' . $days . ' days';
    $from = date('c', strtotime('-' . $days . ' days'));

    // ---- enquiries (our database)
    $st = db()->prepare("SELECT COALESCE(NULLIF(source,''),'Website form') AS s, COUNT(*) AS n FROM messages WHERE created_at >= ? GROUP BY s ORDER BY n DESC"); $st->execute([$from]);
    $by = $st->fetchAll(); $total = array_sum(array_column($by, 'n'));
    $ask = count(ask_log_rows($from, date('c')));
    $val = '<div class="ics-grid--v"><div class="ics-card"><div class="ics-stat__label">Enquiries</div><div class="ics-value__num" style="color:var(--ics-ink)">' . number_format($total) . '</div><div class="ics-stat__foot"><span>through the forms on your website</span></div></div>'
        . '<div class="ics-card"><div class="ics-stat__label">Questions to your AI search</div><div class="ics-value__num" style="color:var(--ics-ink)">' . number_format($ask) . '</div><div class="ics-stat__foot"><span>answered from your website</span></div></div>'
        . '<div class="ics-card"><div class="ics-card__head"><h3>Enquiries by form</h3></div>' . ($by ? rows_html(array_map(fn($r) => [h($r['s']), number_format((int)$r['n'])], $by)) : '<p class="ics-dim ics-sm" style="margin:0">None in this period yet.</p>') . '</div></div>'
        . '<p class="ics-dim ics-sm" style="margin:0">Counted from the messages your website forms send here. Requests made through the Jobber form on your contact page are counted in Jobber.</p>';

    if (!ga_ready()) {
        $wait = '<div class="ics-card"><div class="ics-empty">' . icon('chart', 28) . '<h4>Your Google Analytics is being connected</h4><p>Visitors, pages, where people come from and Google search numbers will show here as soon as the connection is finished.</p></div></div>';
        return ['ok' => true, 'label' => $label, 'val' => $val, 'traffic' => $wait, 'gsc' => ''];
    }

    // ---- traffic
    $t = ga_totals($days);
    if ($t === null) {   // key is set but Google refuses it (access not granted yet) or is not answering: say so, never blank panels
        $wait = '<div class="ics-card"><div class="ics-empty">' . icon('chart', 28) . '<h4>Your Google Analytics is being connected</h4><p>Visitors, pages, where people come from and Google search numbers will show here as soon as the connection is finished.</p></div></div>';
        return ['ok' => true, 'label' => $label, 'val' => $val, 'traffic' => $wait, 'gsc' => ''];
    }
    $taps = ga_events($days, ['phone_call_click', 'text_click']);
    $pill = function (int $cur, int $prev): string {
        $p = pct_change($cur, $prev); if ($p === null) return '';
        return '<span class="ics-pill ics-pill--' . ($p > 0 ? 'up' : ($p < 0 ? 'down' : 'flat')) . '">' . ($p > 0 ? '&#9650; ' : ($p < 0 ? '&#9660; ' : '&#9644; ')) . abs($p) . '%</span>';
    };
    $stat = fn($l, $n, $foot, $p = '') => '<div class="ics-stat"><div class="ics-stat__label">' . $l . '</div><div class="ics-stat__num">' . $n . '</div><div class="ics-stat__foot">' . $p . '<span>' . $foot . '</span></div></div>';
    $traffic = '';
    if ($t) {
        $traffic .= '<div class="ics-stats">' . $stat('Visitors', number_format($t['visitors']), 'vs previous period', $pill($t['visitors'], $t['prev']['visitors']))
            . $stat('Sessions', number_format($t['sessions']), 'visits in total', $pill($t['sessions'], $t['prev']['sessions']))
            . $stat('Page views', number_format($t['views']), 'pages opened', $pill($t['views'], $t['prev']['views'])) . '</div>';
    }
    $traffic .= '<div class="ics-stats">' . $stat('Phone taps', number_format($taps['phone_call_click']), 'in this period') . $stat('Text taps', number_format($taps['text_click']), 'in this period') . '</div>';

    // visitors over time (one bar per day; weeks for the 12 month view)
    $dim = $days > 90 ? 'yearWeek' : 'date';
    $series = ga_rows(ga_report(['dateRanges' => [['startDate' => $days . 'daysAgo', 'endDate' => 'yesterday']], 'dimensions' => [['name' => $dim]], 'metrics' => [['name' => 'totalUsers']], 'orderBys' => [['dimension' => ['dimensionName' => $dim]]]]));
    if ($series) {
        $peak = max(1, max(array_map(fn($r) => (int)$r[1], $series)));
        $bars = '';
        foreach ($series as [$d, $v]) {
            $pct = round((int)$v * 100 / $peak, 1);
            $lab = $dim === 'date' ? date('m/d', strtotime($d)) : 'Week ' . substr($d, 4);
            $in = $pct > 80;
            $bars .= '<div class="ics-bars__col" title="' . $lab . ': ' . (int)$v . ' visitors"><span class="ics-bars__v' . ($in ? ' ics-bars__v--in' : '') . '" style="bottom:calc(' . $pct . '% ' . ($in ? '- 17px' : '+ 4px') . ')">' . (int)$v . '</span><div class="ics-bars__fill" style="height:' . $pct . '%"></div></div>';
        }
        $first = $dim === 'date' ? date('m/d', strtotime($series[0][0])) : 'Week ' . substr($series[0][0], 4);
        $last = $dim === 'date' ? date('m/d', strtotime(end($series)[0])) : 'Week ' . substr(end($series)[0], 4);
        $traffic .= '<div class="ics-card"><div class="ics-card__head"><h3>Visitors over time</h3><p>Each bar is one ' . ($dim === 'date' ? 'day' : 'week') . '. Peak: ' . $peak . '.</p></div><div class="ics-bars">' . $bars . '</div><div class="ics-bars__x"><span>' . $first . '</span><span>' . $last . '</span></div></div>';
    }

    $range = [['startDate' => $days . 'daysAgo', 'endDate' => 'yesterday']];
    $pages = ga_rows(ga_report(['dateRanges' => $range, 'dimensions' => [['name' => 'pagePath'], ['name' => 'pageTitle']], 'metrics' => [['name' => 'screenPageViews']], 'orderBys' => [['metric' => ['metricName' => 'screenPageViews'], 'desc' => true]], 'limit' => 40]));
    $agg = [];
    foreach ($pages as [$p, $title, $v]) { $k = page_label($p, $title); $agg[$k] = ($agg[$k] ?? 0) + (int)$v; }
    arsort($agg);
    $pagesHtml = rows_html(array_map(fn($k, $v) => [$k, number_format($v)], array_keys(array_slice($agg, 0, 6, true)), array_slice($agg, 0, 6, true)));

    $ch = ga_rows(ga_report(['dateRanges' => $range, 'dimensions' => [['name' => 'sessionDefaultChannelGroup']], 'metrics' => [['name' => 'sessions']], 'orderBys' => [['metric' => ['metricName' => 'sessions'], 'desc' => true]]]));
    $src = [];
    foreach ($ch as [$c, $n]) $src[$c === 'AI Assistant' ? 'AI assistants' : $c] = (int)$n;
    if (empty($src['AI assistants'])) {   // GA4's own channel is empty: take AI referrers out of Referral ourselves
        $ref = ga_rows(ga_report(['dateRanges' => $range, 'dimensions' => [['name' => 'sessionSource']], 'metrics' => [['name' => 'sessions']],
            'dimensionFilter' => ['filter' => ['fieldName' => 'sessionSource', 'inListFilter' => ['values' => AI_HOSTS]]]]));
        $ai = array_sum(array_map(fn($r) => (int)$r[1], $ref));
        if ($ai > 0) { $src['AI assistants'] = $ai; if (isset($src['Referral'])) $src['Referral'] = max(0, $src['Referral'] - $ai); }
    }
    arsort($src);
    $srcHtml = rows_html(array_map(fn($k, $v) => [h($k), number_format($v)], array_keys(array_slice($src, 0, 6, true)), array_slice($src, 0, 6, true)));

    $dev = ga_rows(ga_report(['dateRanges' => $range, 'dimensions' => [['name' => 'deviceCategory']], 'metrics' => [['name' => 'totalUsers']], 'orderBys' => [['metric' => ['metricName' => 'totalUsers'], 'desc' => true]]]));
    $devHtml = rows_html(array_map(fn($r) => [h(ucfirst($r[0])), number_format((int)$r[1])], $dev));
    $traffic .= '<div class="ics-grid"><div class="ics-card"><div class="ics-card__head"><h3>Top pages</h3><p>By page views</p></div>' . $pagesHtml . '</div>'
        . '<div class="ics-card"><div class="ics-card__head"><h3>Where visitors come from</h3><p>By sessions</p></div>' . $srcHtml . '</div>'
        . '<div class="ics-card"><div class="ics-card__head"><h3>Phone or computer</h3><p>By visitors</p></div>' . $devHtml . '</div></div>';

    // ---- Search Console (once the site is verified and data arrives)
    $end = date('Y-m-d', strtotime('-3 days')); $start = date('Y-m-d', strtotime('-' . ($days + 2) . ' days'));
    $pstart = date('Y-m-d', strtotime('-' . (2 * $days + 2) . ' days')); $pend = date('Y-m-d', strtotime('-' . ($days + 3) . ' days'));
    $cur = gsc_query(['startDate' => $start, 'endDate' => $end]);
    $gsc = '';
    if ($cur && !empty($cur['rows'])) {
        $prev = gsc_query(['startDate' => $pstart, 'endDate' => $pend]);
        $c = $cur['rows'][0]; $p = $prev['rows'][0] ?? null;
        $gp = function ($a, $b, $lowerIsBetter = false) {
            if ($b === null || (float)$b == 0.0) return '';
            $d = round((float)$a - (float)$b, 1); $better = $lowerIsBetter ? $d < 0 : $d > 0;
            return '<span class="ics-pill ics-pill--' . ($d == 0 ? 'flat' : ($better ? 'up' : 'down')) . '">' . ($d < 0 ? '&#9660; ' : ($d > 0 ? '&#9650; ' : '&#9644; ')) . abs($d) . '</span>';
        };
        $gsc .= '<div class="ics-card__head" style="margin-top:8px"><h3>Search Console</h3><p>What people typed into Google to find you, and where your site came up. ' . ucfirst($label) . '.</p></div><div class="ics-stats">'
            . $stat('Impressions', number_format((int)$c['impressions']), 'times you showed up in Google')
            . $stat('Clicks', number_format((int)$c['clicks']), 'visits from Google search')
            . $stat('Click rate', round((float)$c['ctr'] * 100, 1) . '%', 'of people who saw you clicked')
            . $stat('Average position', (string)round((float)$c['position'], 1), 'lower is better', $gp($c['position'], $p['position'] ?? null, true)) . '</div>';
        $q = gsc_query(['startDate' => $start, 'endDate' => $end, 'dimensions' => ['query'], 'rowLimit' => 10]);
        $rows = '<div class="ics-q__row ics-q__row--head"><span>Search term</span><span class="ics-q__n">Impressions</span><span class="ics-q__n">Clicks</span><span class="ics-q__n">Position</span></div>';
        foreach ((array)($q['rows'] ?? []) as $r) $rows .= '<div class="ics-q__row"><span class="ics-q__term" title="' . h($r['keys'][0]) . '">' . h($r['keys'][0]) . '</span><span class="ics-q__n"><span class="ics-q__k">Impressions</span>' . number_format((int)$r['impressions']) . '</span><span class="ics-q__n"><span class="ics-q__k">Clicks</span>' . number_format((int)$r['clicks']) . '</span><span class="ics-q__n"><span class="ics-q__k">Position</span>' . round((float)$r['position'], 1) . '</span></div>';
        $gsc .= '<div class="ics-card"><div class="ics-card__head"><h3>Top search terms</h3><p>Ranked by impressions. Position is the average place your site appeared.</p></div>' . $rows . '</div>';
    } else {
        $gsc = '<div class="ics-card__head" style="margin-top:8px"><h3>Search Console</h3></div><div class="ics-card"><div class="ics-empty">' . icon('search', 28) . '<h4>Google search numbers are on the way</h4><p>Your site is being connected to Google Search Console. The first numbers usually arrive a few days after.</p></div></div>';
    }
    return ['ok' => true, 'label' => $label, 'val' => $val, 'traffic' => $traffic, 'gsc' => $gsc];
}
