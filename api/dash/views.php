<?php
/* The tabs. Markup follows each tab's example HTML in the Dashboard 3.0 spec; only DFC's data
   changes. Anything that needs Google's numbers loads them through the dashboard's own API. */
declare(strict_types=1);

function a2hs_banner(): string {
    return '<div class="ics-a2hs" id="ics-a2hs" hidden>
  <span class="ics-a2hs__icon"><span data-a2hs-icon="phone">' . icon('phone') . '</span><span data-a2hs-icon="desktop" hidden>' . icon('monitor') . '</span></span>
  <span class="ics-a2hs__body"><strong id="ics-a2hs-title">Keep this on your phone.</strong>
    <span id="ics-a2hs-ios" hidden>Tap Share, then &ldquo;Add to Home Screen&rdquo;. It opens like an app.</span>
    <span id="ics-a2hs-desk" hidden>It opens in its own window, with no browser tab to dig for.</span></span>
  <button class="ics-btn ics-btn--sm" id="ics-a2hs-btn" type="button" hidden>' . icon('download', 16) . '<span>Install</span></button>
  <button class="ics-a2hs__x" type="button" aria-label="Dismiss">' . icon('close', 16) . '</button>
</div>';
}

function ask_log_rows(string $fromIso, string $toIso): array {
    $rows = [];
    foreach (glob('/data/ask-log/*.jsonl') ?: [] as $f) {
        foreach (file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $r = json_decode($line, true);
            if (!is_array($r) || ($r['status'] ?? '') !== 'answered') continue;
            if ($r['t'] >= $fromIso && $r['t'] < $toIso) $rows[] = $r;
        }
    }
    return $rows;
}

function enquiry_count(string $from, string $to): int {
    $st = db()->prepare('SELECT COUNT(*) FROM messages WHERE created_at >= ? AND created_at < ?'); $st->execute([$from, $to]);
    return (int)$st->fetchColumn();
}

function stat_card(string $label, string $num, string $foot, ?int $pct = null): string {
    $pill = '';
    if ($pct !== null) $pill = '<span class="ics-pill ics-pill--' . ($pct > 0 ? 'up' : ($pct < 0 ? 'down' : 'flat')) . '">' . ($pct > 0 ? '&#9650; ' : ($pct < 0 ? '&#9660; ' : '')) . abs($pct) . '%</span>';
    return '<div class="ics-stat"><div class="ics-stat__label">' . $label . '</div><div class="ics-stat__num">' . $num . '</div><div class="ics-stat__foot">' . $pill . '<span>' . $foot . '</span></div></div>';
}

/* ---------------------------------------------------------------- Overview */
function view_overview(array $u): string {
    $from = date('c', strtotime('-30 days')); $to = date('c');
    $pfrom = date('c', strtotime('-60 days'));
    $enq = enquiry_count($from, $to); $penq = enquiry_count($pfrom, $from);
    $t = ga_ready() ? ga_totals(30) : null;
    $na = '<span class="ics-dim">&mdash;</span>';
    $stats = '<div class="ics-stats" id="ov-stats">'
        . stat_card('Visitors', $t ? number_format($t['visitors']) : $na, $t ? 'vs previous 30 days' : 'Analytics is being connected', $t ? pct_change($t['visitors'], $t['prev']['visitors']) : null)
        . stat_card('Page views', $t ? number_format($t['views']) : $na, $t ? 'vs previous 30 days' : 'Analytics is being connected', $t ? pct_change($t['views'], $t['prev']['views']) : null)
        . stat_card('Sessions', $t ? number_format($t['sessions']) : $na, $t ? 'vs previous 30 days' : 'Analytics is being connected', $t ? pct_change($t['sessions'], $t['prev']['sessions']) : null)
        . stat_card('Enquiries', number_format($enq), 'vs previous 30 days', pct_change($enq, $penq))
        . '</div>';

    // No bookings: the "Coming up" card shows this month at a glance instead (Overview spec).
    $m0 = date('Y-m-01'); $pm0 = date('Y-m-01', strtotime('first day of last month'));
    $dayN = (int)date('j'); $pmSame = date('c', strtotime($pm0 . ' +' . $dayN . ' days'));
    $mEnq = enquiry_count(date('c', strtotime($m0)), $to); $pEnq = enquiry_count(date('c', strtotime($pm0)), $pmSame);
    $ask = count(ask_log_rows(date('c', strtotime($m0)), $to));
    $taps = ga_ready() ? ga_events($dayN, ['phone_call_click', 'text_click']) : null;
    $row = fn($title, $sub, $side) => '<li class="ics-row"><div class="ics-row__main"><div class="ics-row__title">' . $title . '</div><div class="ics-row__sub">' . $sub . '</div></div><div class="ics-row__side"><span class="ics-muted">' . $side . '</span></div></li>';
    $month = date('F');
    $list = $row(number_format($mEnq) . ' ' . ($mEnq === 1 ? 'enquiry' : 'enquiries'), 'Sent through your website forms in ' . $month, 'last month by now: ' . $pEnq);
    if ($taps) $list .= $row(number_format($taps['phone_call_click']) . ' phone taps &middot; ' . number_format($taps['text_click']) . ' text taps', 'People who tapped to call or text you from the website', 'this month');
    $list .= $row(number_format($ask) . ' ' . ($ask === 1 ? 'question' : 'questions') . ' to your AI search', 'Homeowners asking about your services on the website', 'this month');
    $month_card = '<div class="ics-card ics-card--flush"><div class="ics-card__head" style="padding:20px 24px 12px"><h3>This month so far</h3><p>' . h($month) . ' at a glance. Tap Analytics for the full picture.</p></div><ul class="ics-list">' . $list . '</ul><div style="padding:14px 24px 20px"><button class="ics-btn ics-btn--ghost ics-btn--sm" type="button" data-goto="analytics">See your numbers</button></div></div>';

    $quick = '';
    foreach ([['reviews', 'star', 'Ask for a review'], ['messages', 'inbox', 'Read messages'], ['analytics', 'chart', 'See your numbers'], ['support', 'lifebuoy', 'Get help']] as [$tab, $ico, $label]) {
        if (can($u, $tab)) $quick .= '<button class="ics-quick" type="button" data-goto="' . $tab . '">' . icon($ico, 17) . '<span>' . $label . '</span></button>';
    }
    return a2hs_banner()
        . '<section class="ics-hero"><h2>Welcome back, ' . h(first_name($u['name'])) . '</h2><p>Here&rsquo;s how ' . SITE_NAME . ' is doing. The numbers below cover the last 30 days.</p></section>'
        . $stats . $month_card
        . '<div class="ics-card"><div class="ics-card__head"><h3>Quick actions</h3></div><div class="ics-quickrow">' . $quick . '</div></div>';
}

/* ---------------------------------------------------------------- Messages */
function view_messages(array $u): string {
    $arch = ($_GET['f'] ?? '') === 'archived' ? 1 : 0;
    $st = db()->prepare('SELECT * FROM messages WHERE archived=? ORDER BY created_at DESC LIMIT 300'); $st->execute([$arch]);
    $rows = $st->fetchAll();
    $list = '';
    foreach ($rows as $m) {
        $sub = [];
        if ($m['email']) $sub[] = '<a href="mailto:' . h($m['email']) . '">' . h($m['email']) . '</a>';
        if ($m['phone']) $sub[] = '<a href="tel:' . h(preg_replace('/[^0-9+]/', '', $m['phone'])) . '">' . h($m['phone']) . '</a>';
        $sub[] = fmt_date($m['created_at']);
        $list .= '<li class="ics-row' . ($m['is_read'] ? '' : ' ics-row--unread') . '" data-id="' . (int)$m['id'] . '"><div class="ics-row__main"><div class="ics-row__title">' . h($m['name'] ?: 'Website visitor')
            . ($m['service'] ? ' <span class="ics-tag ics-tag--brand">' . h($m['service']) . '</span>' : '') . '</div><div class="ics-row__sub">' . implode(' &middot; ', $sub) . '</div>'
            . '<div class="ics-row__body">' . nl2br(h($m['message'])) . ($m['source'] ? '<br><span class="ics-dim ics-sm">From ' . h($m['source']) . '</span>' : '') . '</div></div><div class="ics-row__side">'
            . ($m['email'] ? '<a class="ics-btn ics-btn--ghost ics-btn--sm" href="mailto:' . h($m['email']) . '" data-act="read">Reply</a>' : '')
            . '<button class="ics-btn ics-btn--ghost ics-btn--sm" data-act="' . ($arch ? 'unarchive' : 'archive') . '">' . ($arch ? 'Move to inbox' : 'Archive') . '</button></div></li>';
    }
    if ($list === '') $list = '<li><div class="ics-empty">' . icon('inbox', 28) . '<h4>' . ($arch ? 'Nothing archived' : 'No messages yet') . '</h4><p>'
        . ($arch ? 'Messages you archive will wait here.' : 'Enquiries sent through the forms on your website will appear here, even if an email goes missing.') . '</p></div></li>';
    $sel = '<select class="ics-select" id="msg-filter" aria-label="Filter"><option value="inbox"' . ($arch ? '' : ' selected') . '>Inbox</option><option value="archived"' . ($arch ? ' selected' : '') . '>Archived</option></select>';
    return head_block('Messages', 'Every enquiry sent through your website, kept here in case an email ever goes missing.', $sel)
        . '<div class="ics-card ics-card--flush" id="msg-box"><ul class="ics-list">' . $list . '</ul></div>'
        . '<p class="ics-note">Requests sent through the Jobber form on your contact page go straight into Jobber, so they are in Jobber rather than here.</p>';
}

/* ---------------------------------------------------------------- Emails */
function view_emails(array $u): string {
    $card = fn($title, $p, $src, $tall = false) => '<div class="ics-card"><div class="ics-card__head"><h3>' . $title . '</h3><p>' . $p . '</p></div><iframe class="ics-mailframe' . ($tall ? ' ics-mailframe--tall' : '') . '" src="' . $src . '" title="' . h($title) . ' preview" loading="lazy"></iframe></div>';
    return head_block('Your emails', 'The messages your website sends on your behalf. These are the real thing, not mock-ups.')
        . $card('Review request', 'Sent to a customer when you ask for a review. 4 or 5 stars opens Google; 1 to 3 sends you a private comment.', DASH_BASE . '/preview/review')
        . $card('Monthly report', 'Emailed to you on the 2nd with last month&rsquo;s website numbers.', DASH_BASE . '/preview/report', true)
        . '<div class="ics-note">Want any of the wording changed? Send us a note on the <a href="' . DASH_BASE . '/support">Support</a> tab and we will update it for you.</div>';
}

/* ---------------------------------------------------------------- Analytics (numbers load through /login/api/analytics) */
function view_analytics(array $u): string {
    $sel = '<select class="ics-select" id="an-days" aria-label="Time period"><option value="7">Last 7 days</option><option value="30" selected>Last 30 days</option><option value="90">Last 90 days</option><option value="365">Last 12 months</option></select>'
        . '<button class="ics-btn ics-btn--ghost ics-btn--sm" id="an-refresh" type="button">' . icon('refresh', 16) . '<span>Refresh</span></button>';
    $wait = '<div class="ics-card"><div class="ics-empty">' . icon('chart', 28) . '<h4>Loading your numbers&hellip;</h4></div></div>';
    return head_block('How your website is doing', 'Last 30 days · updated within the hour', $sel)
        . '<div class="ics-sect"><h3>Enquiries from your website</h3><span class="ics-chip" id="val-chip">last 30 days</span></div><div id="val-block" class="ics-flow">' . $wait . '</div>'
        . '<div class="ics-sect"><h3>Website traffic</h3><span class="ics-chip" id="an-chip">last 30 days</span></div><div id="an-body" class="ics-flow">' . $wait . '</div>'
        . '<div id="gsc-body" class="ics-flow"></div>';
}

/* ---------------------------------------------------------------- Reports */
function report_recipients(): array {
    $list = [];
    foreach (db()->query('SELECT * FROM users WHERE active=1 ORDER BY owner DESC, id')->fetchAll() as $usr) {
        $tabs = $usr['owner'] ? array_keys(TABS) : (array)json_decode($usr['tabs'], true);
        if (in_array('analytics', $tabs, true)) $list[strtolower($usr['email'])] = ['email' => $usr['email'], 'team' => true, 'sub' => $usr['owner'] ? 'Main contact' : 'Can open Analytics. Change this in Team.'];
    }
    foreach (db()->query('SELECT * FROM report_recipients ORDER BY id')->fetchAll() as $r) {
        if (!isset($list[strtolower($r['email'])])) $list[strtolower($r['email'])] = ['email' => $r['email'], 'team' => false, 'sub' => 'Added ' . date('j F', strtotime($r['added_at']))];
    }
    return array_values($list);
}

function view_reports(array $u): string {
    $reps = db()->query('SELECT * FROM reports ORDER BY month DESC LIMIT 12')->fetchAll();
    $monthName = fn($m) => date('F Y', strtotime($m . '-01'));
    $size = fn($b) => 'PDF, ' . max(1, (int)round($b / 1024)) . ' KB';
    $sent = fn($r) => $r['sent_at'] ? 'Sent ' . date('j F Y', strtotime($r['sent_at'])) : 'Ready, emails on the 2nd';
    $out = head_block('Your reports', 'Every monthly report we have sent you, kept in one place so you can look back without digging through your inbox.');
    if (!$reps) {
        $out .= '<div class="ics-card"><div class="ics-empty">' . icon('report', 28) . '<h4>Your first report is on its way</h4><p>Reports go out on the 2nd of each month, covering the month before. Once the first one is ready it will appear here.</p></div></div>';
    } else {
        $l = array_shift($reps); $url = DASH_BASE . '/reports/file/' . $l['month'] . '.pdf';
        $out .= '<div class="ics-sect"><h3>Latest report</h3><span class="ics-chip">' . $monthName($l['month']) . '</span></div><div class="ics-card"><div class="ics-card__head"><h3>' . $monthName($l['month']) . '</h3><p>' . $sent($l) . ' &middot; ' . $size((int)$l['size']) . '</p></div>'
            . '<iframe class="ics-mailframe ics-mailframe--tall rep-frame" src="' . $url . '" title="' . $monthName($l['month']) . ' report" loading="lazy"></iframe>'
            . '<div class="ics-quickrow" style="margin-top:16px"><a class="ics-btn" href="' . $url . '?dl=1">' . icon('download', 16) . 'Download PDF</a><a class="ics-btn ics-btn--ghost" href="' . $url . '" target="_blank" rel="noopener">Open in a new tab</a></div></div>';
        if ($reps) {
            $out .= '<div class="ics-sect"><h3>Earlier reports</h3><span class="ics-chip">' . count($reps) . ' kept</span></div><div class="ics-card ics-card--flush"><ul class="ics-list">';
            foreach ($reps as $r) $out .= '<li><div class="ics-row"><div class="ics-row__main"><div class="ics-row__title">' . $monthName($r['month']) . '</div><div class="ics-row__sub">' . $sent($r) . ' &middot; ' . $size((int)$r['size']) . '</div></div><div class="ics-row__side"><a class="ics-btn ics-btn--ghost ics-btn--sm" href="' . DASH_BASE . '/reports/file/' . $r['month'] . '.pdf?dl=1">' . icon('download', 16) . 'Download</a></div></div></li>';
            $out .= '</ul></div>';
        }
        $out .= '<p class="ics-note">We keep your last <strong>12 reports</strong> here. When a new one is sent the oldest drops off the list, so there is always a rolling year to look back on.</p>';
    }
    $rec = report_recipients();
    $rows = '';
    foreach ($rec as $r) {
        $rows .= '<li data-rep-email="' . h($r['email']) . '"><div class="ics-row"><div class="ics-row__main"><div class="ics-row__title">' . h($r['email']) . ($r['team'] ? ' <span class="ics-tag">Team</span>' : '') . '</div><div class="ics-row__sub">' . h($r['sub']) . '</div></div><div class="ics-row__side">'
            . (!$r['team'] && count($rec) > 1 ? '<button class="ics-btn ics-btn--ghost ics-btn--sm" type="button" data-rep-remove>Remove</button>' : '') . '</div></div></li>';
    }
    $out .= '<div class="ics-sect"><h3>Who gets the report</h3><span class="ics-chip" id="rep-count">' . count($rec) . ' ' . (count($rec) === 1 ? 'person' : 'people') . '</span></div>'
        . '<div class="ics-card ics-card--flush"><ul class="ics-list" id="rep-list">' . $rows . '</ul><div class="rep-add"><button class="ics-btn ics-btn--ghost ics-btn--sm" type="button" id="rep-add-btn">' . icon('plus', 16) . 'Add someone</button>'
        . '<form class="rep-add__form" id="rep-add-form" hidden autocomplete="off" novalidate><label class="ics-field rep-add__field"><span>Email</span><input class="ics-input" type="email" name="email" required placeholder="name@dfchomeimprovement.com"></label>'
        . '<div class="rep-add__actions"><button class="ics-btn ics-btn--sm" type="submit">Add</button><button class="ics-btn ics-btn--ghost ics-btn--sm" type="button" id="rep-add-cancel">Cancel</button></div><p class="ics-msg ics-msg--err" id="rep-add-msg" role="alert"></p></form></div></div>';
    return $out;
}

/* ---------------------------------------------------------------- Reviews */
function view_reviews(array $u): string {
    $sent = db()->query('SELECT * FROM reviews ORDER BY created_at DESC LIMIT 40')->fetchAll();
    $asked = [];
    foreach ($sent as $r) $asked[strtolower($r['email'])] = $asked[strtolower($r['email'])] ?? $r;
    $people = db()->query("SELECT name, email, service, MAX(created_at) AS at FROM messages WHERE email IS NOT NULL AND email<>'' GROUP BY lower(email) ORDER BY at DESC LIMIT 12")->fetchAll();
    $pl = '';
    foreach ($people as $p) {
        $a = $asked[strtolower($p['email'])] ?? null;
        $side = $a && $a['status'] === 'sent' ? '<span class="ics-tag ics-tag--ok">Asked ' . date('M j', strtotime($a['created_at'])) . '</span>'
            : '<button class="ics-btn ics-btn--sm" data-ask data-email="' . h($p['email']) . '" data-name="' . h($p['name']) . '">Ask</button>';
        $pl .= '<li class="ics-row"><div class="ics-row__main"><div class="ics-row__title">' . h($p['name'] ?: $p['email']) . '</div><div class="ics-row__sub">' . h($p['email']) . ($p['service'] ? ' &middot; ' . h($p['service']) : '') . ' &middot; Enquired ' . fmt_date($p['at']) . '</div></div><div class="ics-row__side">' . $side . '</div></li>';
    }
    if ($pl === '') $pl = '<li><div class="ics-empty">' . icon('users', 28) . '<h4>No one yet</h4><p>People who get in touch through your website will show up here, ready to ask.</p></div></li>';
    $log = '';
    foreach (array_slice($sent, 0, 15) as $r) {
        $tag = ['sent' => ['ok', 'Sent'], 'skipped' => ['warn', 'Not sent yet'], 'failed' => ['danger', 'Failed']][$r['status']] ?? ['warn', $r['status']];
        $log .= '<li class="ics-row"><div class="ics-row__main"><div class="ics-row__title">' . h($r['name'] ?: $r['email']) . '</div><div class="ics-row__sub">' . h($r['email']) . ' &middot; ' . fmt_date($r['created_at']) . '</div></div><div class="ics-row__side"><span class="ics-tag ics-tag--' . $tag[0] . '">' . $tag[1] . '</span></div></li>';
    }
    if ($log === '') $log = '<li><div class="ics-empty"><p>Requests you send will be listed here.</p></div></li>';
    return head_block('Ask a customer for a review', 'Reviews are the single biggest thing that makes new customers choose you. Send a request right after a good job.')
        . '<div class="ics-grid--2"><div><div class="ics-card"><div class="ics-card__head"><h3>Send a request</h3><p>They get a short email and tap a star. 4 or 5 stars opens your Google review page. 1 to 3 stars opens a private comment box, and the comment is emailed to admin@dfchomeimprovement.com.</p></div>'
        . '<form class="ics-form" id="rev-form"><label class="ics-field"><span>Customer name <span class="ics-opt">(optional)</span></span><input class="ics-input" type="text" name="name" placeholder="e.g. Sam" autocomplete="off" maxlength="80"></label>'
        . '<label class="ics-field"><span>Customer email</span><input class="ics-input" type="email" name="email" placeholder="customer@email.com" required autocomplete="off" maxlength="160"></label>'
        . '<button class="ics-btn" type="submit">Send review request</button><p class="ics-msg" id="rev-msg" role="status"></p></form></div>'
        . '<div class="ics-card ics-card--flush"><div class="ics-card__head"><h3>People you could ask</h3><p>Anyone who got in touch through your website. One tap sends them the request.</p></div><div id="rev-people"><ul class="ics-list">' . $pl . '</ul></div></div>'
        . '<div class="ics-card ics-card--flush"><div class="ics-card__head"><h3>Recently sent</h3></div><div id="rev-log"><ul class="ics-list">' . $log . '</ul></div></div></div>'
        . '<div class="ics-card"><div class="ics-card__head"><h3>What they receive</h3><p>This is the actual email, not a mock-up.</p></div><iframe class="ics-mailframe" src="' . DASH_BASE . '/preview/review" title="Review request preview" loading="lazy"></iframe></div></div>';
}

/* ---------------------------------------------------------------- Team */
function access_boxes(string $name, array $on, bool $disabledOverview = true): string {
    $out = '<div class="ics-access">';
    foreach (TABS as $key => [$label, $ico]) {
        $chk = in_array($key, $on, true) || $key === 'overview';
        $out .= '<label class="ics-access__opt"><input type="checkbox" name="' . $name . '" value="' . $key . '"' . ($chk ? ' checked' : '') . ($key === 'overview' && $disabledOverview ? ' disabled' : '') . '><span>' . icon($ico, 15) . h($label) . '</span></label>';
    }
    return $out . '</div>';
}

function view_team(array $u): string {
    $list = '';
    foreach (db()->query('SELECT * FROM users ORDER BY owner DESC, id')->fetchAll() as $m) {
        $me = (int)$m['id'] === (int)$u['id'];
        $tabs = (array)json_decode($m['tabs'], true);
        $tags = $m['owner'] ? '<span class="ics-tag ics-tag--brand">All areas</span>' : implode(' ', array_map(fn($k) => '<span class="ics-tag">' . h(TABS[$k][0] ?? $k) . '</span>', array_values(array_intersect(array_keys(TABS), array_merge(['overview'], $tabs)))));
        $sub = h($m['email']) . ' &middot; ' . ($m['last_login'] ? 'last signed in ' . fmt_date($m['last_login']) : 'never signed in') . ($m['active'] ? '' : ' &middot; <b>switched off</b>');
        $btn = fn($act, $label) => '<button class="ics-btn ics-btn--ghost ics-btn--sm" data-act="' . $act . '">' . $label . '</button>';
        $side = $m['owner'] ? $btn('email', 'Change email') . $btn('password', 'Reset password')
            : $btn('access', 'Change access') . $btn('email', 'Change email') . $btn('password', 'Reset password') . $btn($m['active'] ? 'deactivate' : 'activate', $m['active'] ? 'Switch off' : 'Switch on') . ($me ? '' : $btn('delete', 'Remove'));
        $edit = $m['owner'] ? '' : '<div class="ics-access-edit" hidden>' . access_boxes('access-' . $m['id'], $tabs) . '<div class="ics-access-edit__foot"><button class="ics-btn ics-btn--sm" type="button" data-act="save-access">Save access</button><button class="ics-btn ics-btn--ghost ics-btn--sm" type="button" data-act="cancel-access">Cancel</button></div></div>';
        $list .= '<li class="ics-row" data-id="' . (int)$m['id'] . '" data-email="' . h($m['email']) . '"><div class="ics-row__main"><div class="ics-row__title">' . h($m['name']) . ($me ? ' <span class="ics-tag ics-tag--ok">You</span>' : '') . '</div><div class="ics-row__sub">' . $sub . '</div><div class="ics-row__access">' . $tags . '</div>' . $edit . '</div><div class="ics-row__side">' . $side . '</div></li>';
    }
    return head_block('Your team', 'Everyone who can sign in, and which parts of the dashboard each person can open.')
        . '<div class="ics-teamgrid"><div class="ics-card"><div class="ics-card__head"><h3>Add someone</h3><p>They&rsquo;ll sign in with the email address you enter here.</p></div>'
        . '<form class="ics-form" id="u-form" autocomplete="off"><label class="ics-field"><span>Name</span><input class="ics-input" type="text" name="name" required maxlength="80" placeholder="e.g. Sam Whitfield"></label>'
        . '<label class="ics-field"><span>Email</span><input class="ics-input" type="email" name="email" required placeholder="sam@dfchomeimprovement.com"></label>'
        . '<div class="ics-field"><span>What can they open?</span>' . access_boxes('access-new', ['messages']) . '<span class="ics-hint">Overview is always on. It&rsquo;s where everyone lands after signing in.</span></div>'
        . '<label class="ics-field"><span>Starting password</span><span class="ics-pw"><input class="ics-input" type="text" name="password" required minlength="8" id="u-pw"><button class="ics-eye" type="button" id="u-gen" title="Suggest a password" aria-label="Suggest a password">' . icon('refresh', 18) . '</button></span><span class="ics-hint">Share this with them. They can change it in Settings.</span></label>'
        . '<button class="ics-btn" type="submit">Add to team</button><p class="ics-msg" id="u-msg" role="status"></p></form></div>'
        . '<div class="ics-card ics-card--flush" id="u-list"><ul class="ics-list">' . $list . '</ul></div></div>';
}

/* ---------------------------------------------------------------- Settings */
function eye_btn(): string {
    return '<button class="ics-eye" type="button" data-eye aria-label="Show password"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"></path><circle cx="12" cy="12" r="3"></circle></svg></button>';
}
function view_settings(array $u): string {
    $pwField = fn($label, $name, $ac, $hint = '') => '<label class="ics-field"><span>' . $label . '</span><span class="ics-pw"><input class="ics-input" type="password" name="' . $name . '" required' . ($name === 'current' ? '' : ' minlength="8"') . ' autocomplete="' . $ac . '">' . eye_btn() . '</span>' . ($hint ? '<span class="ics-hint">' . $hint . '</span>' : '') . '</label>';
    return head_block('Settings', 'Your site details, and the password you use to sign in here.')
        . '<div class="ics-card ics-card--narrow"><div class="ics-card__head"><h3>Your site</h3></div><ul class="ics-kv">'
        . '<li><span>Website</span><b><a href="' . SITE_URL . '" target="_blank" rel="noopener">' . SITE_DOMAIN . '</a></b></li>'
        . '<li><span>Your email</span><b>' . h($u['email']) . '</b></li>'
        . '<li><span>Analytics</span><b>' . (ga_ready() ? 'Connected' : 'Being connected') . '</b></li>'
        . '<li><span>Monthly report</span><b>Emailed on the 2nd of each month</b></li>'
        . '<li><span>Phone</span><b>' . SITE_PHONE . '</b></li></ul></div>'
        . '<div class="ics-card ics-card--narrow"><div class="ics-card__head"><h3>Change your password</h3><p>This is the password you use to open this dashboard.</p></div>'
        . '<form class="ics-form" id="pw-form" autocomplete="off">' . $pwField('Current password', 'current', 'current-password') . $pwField('New password', 'new', 'new-password', 'At least 8 characters.') . $pwField('Confirm new password', 'confirm', 'new-password')
        . '<button class="ics-btn" type="submit">Update password</button><p class="ics-msg" id="pw-msg" role="status"></p></form></div>'
        . '<div class="ics-card ics-card--narrow"><div class="ics-card__head"><h3>Sign out</h3><p>You&rsquo;ll need your password to get back in.</p></div><a class="ics-btn ics-btn--ghost" href="' . DASH_BASE . '/logout">' . icon('logout', 16) . 'Sign out</a></div>';
}

/* ---------------------------------------------------------------- Support */
function view_support(array $u): string {
    $st = db()->prepare('SELECT * FROM support ORDER BY created_at DESC LIMIT 20'); $st->execute();
    $hist = '';
    foreach ($st->fetchAll() as $s) {
        $tag = $s['status'] === 'sent' ? '<span class="ics-tag ics-tag--ok">Sent</span>' : '<span class="ics-tag ics-tag--warn">Not emailed</span>';
        $hist .= '<li class="ics-row"><div class="ics-row__main"><div class="ics-row__title">' . h($s['subject']) . '</div><div class="ics-row__sub">' . fmt_date($s['created_at']) . '</div><div class="ics-row__body">' . nl2br(h(mb_strimwidth((string)$s['message'], 0, 300, '…'))) . '</div></div><div class="ics-row__side">' . $tag . '</div></li>';
    }
    if ($hist === '') $hist = '<li><div class="ics-empty"><p>Anything you send us will be listed here.</p></div></li>';
    return head_block('Need a hand?', 'Tell us what&rsquo;s up and we&rsquo;ll sort it. No need to explain who you are, we know it&rsquo;s you.')
        . '<div class="ics-grid--2"><div class="ics-card"><form class="ics-form" id="sup-form">'
        . '<label class="ics-field"><span>We&rsquo;ll reply to</span><input class="ics-input" type="email" name="email" value="' . h($u['email']) . '" readonly><span class="ics-hint">Want replies somewhere else? Just say so in the message.</span></label>'
        . '<label class="ics-field"><span>Subject</span><input class="ics-input" type="text" name="subject" placeholder="How can we help?" required maxlength="150"></label>'
        . '<label class="ics-field"><span>Message</span><textarea class="ics-textarea" name="message" rows="6" placeholder="Describe the issue you&rsquo;re facing&hellip;" required maxlength="5000"></textarea></label>'
        . '<button class="ics-btn" type="submit">Send message</button><p class="ics-msg" id="sup-msg" role="status"></p></form></div>'
        . '<div class="ics-card ics-card--flush" id="sup-history"><div class="ics-card__head"><h3>What you&rsquo;ve sent us</h3></div><ul class="ics-list">' . $hist . '</ul></div></div>'
        . '<p class="ics-dim ics-sm" style="text-align:center;margin:0">' . DASH_VERSION . '</p>';
}
