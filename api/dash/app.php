<?php
/* /login router (reached from dfc-api's index.php for every /login* request). */
declare(strict_types=1);

require __DIR__ . '/lib.php';
require __DIR__ . '/layout.php';
require __DIR__ . '/status.php';
require __DIR__ . '/ga.php';
require __DIR__ . '/views.php';

$path = rtrim((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
$sub = substr($path, strlen(DASH_BASE));          // '' | '/overview' | '/api/x' | '/assets/...'
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
header('X-Content-Type-Options: nosniff');

/* ---------------------------------------------------------------- static assets */
if (str_starts_with($sub, '/assets/')) {
    $rel = substr($sub, 8);
    $file = realpath(__DIR__ . '/assets/' . $rel);
    if (!$file || !str_starts_with($file, realpath(__DIR__ . '/assets') . '/') || !is_file($file)) { http_response_code(404); exit; }
    $types = ['css' => 'text/css', 'js' => 'application/javascript', 'png' => 'image/png', 'svg' => 'image/svg+xml', 'ico' => 'image/x-icon', 'html' => 'text/html; charset=utf-8', 'json' => 'application/json'];
    header('Content-Type: ' . ($types[strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? 'application/octet-stream'));
    header('Cache-Control: public, max-age=' . (isset($_GET['v']) ? '31536000, immutable' : '3600'));
    readfile($file);
    exit;
}
if ($sub === '/manifest.webmanifest') {
    header('Content-Type: application/manifest+json');
    echo json_encode(['name' => SITE_NAME . ' Dashboard', 'short_name' => 'DFC Dashboard', 'start_url' => DASH_BASE . '/overview', 'scope' => DASH_BASE . '/',
        'display' => 'standalone', 'background_color' => '#f5f6f8', 'theme_color' => '#0a1628',
        'icons' => [['src' => asset('brand/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png'], ['src' => asset('brand/icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png'],
                    ['src' => asset('brand/icon-maskable-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable']]], JSON_UNESCAPED_SLASHES);
    exit;
}

start_session();

/* ---------------------------------------------------------------- sign in / out */
if ($sub === '' || $sub === '/index.html') {
    if ($method === 'POST') {
        $in = body_json();
        $err = attempt_login((string)($in['email'] ?? ''), (string)($in['password'] ?? ''));
        if ($err) json_out(['ok' => false, 'error' => $err], 401);
        json_out(['ok' => true, 'go' => DASH_BASE . '/overview']);
    }
    if (current_user()) { header('Location: ' . DASH_BASE . '/overview'); exit; }
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Frame-Options: DENY');
    echo head_tags(SITE_NAME . ' — Dashboard', 'login.css') . '<script src="' . asset('login.js') . '" defer></script></head><body>
<form class="ics-login" id="f" autocomplete="off" novalidate>
  <span class="ics-login__mark" style="background:#ffffff"><img src="' . asset('brand/logo.png') . '" alt="' . SITE_NAME . '"></span>
  <span class="ics-login__word">' . SITE_NAME . '</span>
  <h1 class="ics-sr">' . SITE_NAME . ' dashboard</h1>
  <label for="em">Email</label>
  <div class="ics-login__field" style="margin-bottom:16px"><input type="email" id="em" name="email" required autofocus autocomplete="username" enterkeyhint="next" placeholder="you@dfchomeimprovement.com"></div>
  <label for="pw">Password</label>
  <div class="ics-login__field">
    <input type="password" id="pw" name="password" required autocomplete="current-password" enterkeyhint="go">
    <button type="button" class="ics-login__eye" id="eye" aria-label="Show password"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"></path><circle cx="12" cy="12" r="3"></circle></svg></button>
  </div>
  <div class="ics-login__err" id="err" role="alert"></div>
  <button type="submit" id="go">Sign in</button>
  <div class="ics-login__foot">' . by_icreate('light') . '</div>
</form></body></html>';
    exit;
}
if ($sub === '/logout') {
    $_SESSION = [];
    session_destroy();
    setcookie('dfcdash', '', ['expires' => time() - 3600, 'path' => DASH_BASE, 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
    header('Location: ' . DASH_BASE);
    exit;
}

/* ---------------------------------------------------------------- everything below needs a sign-in */
$u = current_user();
if (!$u) {
    if (str_starts_with($sub, '/api/')) json_out(['ok' => false, 'error' => 'Please sign in again.'], 401);
    header('Location: ' . DASH_BASE);
    exit;
}

/* email previews (the same templates the sends use) */
if ($sub === '/preview/review') {
    header('Content-Type: text/html; charset=utf-8');
    echo review_email_html('Sam');
    exit;
}
if ($sub === '/preview/report') {
    header('Content-Type: text/html; charset=utf-8');
    $last = db()->query('SELECT html_file FROM reports ORDER BY month DESC LIMIT 1')->fetchColumn();
    $f = $last ? dash_dir('reports') . '/' . basename((string)$last) : '';
    readfile($f && is_file($f) ? $f : __DIR__ . '/assets/emails/report.html');
    exit;
}
/* stored report PDFs: only through a sign-in, never from a guessable public folder */
if (preg_match('#^/reports/file/(\d{4}-\d{2})\.pdf$#', $sub, $m)) {
    if (!can($u, 'reports')) { http_response_code(403); exit; }
    $st = db()->prepare('SELECT pdf_file FROM reports WHERE month=?'); $st->execute([$m[1]]);
    $f = dash_dir('reports') . '/' . basename((string)$st->fetchColumn());
    if (!is_file($f)) { http_response_code(404); exit; }
    header('Content-Type: application/pdf');
    header('Content-Disposition: ' . (isset($_GET['dl']) ? 'attachment' : 'inline') . '; filename="' . SITE_NAME . ' - ' . date('F Y', strtotime($m[1] . '-01')) . ' report.pdf"');
    header('Cache-Control: private, no-store');
    readfile($f);
    exit;
}

/* ---------------------------------------------------------------- JSON actions */
if (str_starts_with($sub, '/api/')) {
    $act = substr($sub, 5);
    if ($method !== 'GET') check_csrf();
    $in = $method === 'GET' ? $_GET : body_json();
    $need = fn(string $tab) => can($u, $tab) ?: json_out(['ok' => false, 'error' => 'You do not have access to this.'], 403);

    switch ($act) {
        case 'status':
            $st = status_get($u, true);
            json_out(['ok' => true, 'state' => $st['state'], 'title' => $st['title'], 'sub' => $st['sub'], 'rows_html' => status_rows_html($st)]);

        case 'messages':   // read | archive | unarchive
            $need('messages');
            $id = (int)($in['id'] ?? 0); $do = (string)($in['do'] ?? '');
            $sql = ['read' => 'UPDATE messages SET is_read=1 WHERE id=?', 'unread' => 'UPDATE messages SET is_read=0 WHERE id=?',
                    'archive' => 'UPDATE messages SET archived=1, is_read=1 WHERE id=?', 'unarchive' => 'UPDATE messages SET archived=0 WHERE id=?'][$do] ?? null;
            if (!$sql || !$id) json_out(['ok' => false, 'error' => 'Unknown action'], 400);
            db()->prepare($sql)->execute([$id]);
            json_out(['ok' => true, 'counts' => badge_counts()]);

        case 'review':
            $need('reviews');
            $email = strtolower(trim((string)($in['email'] ?? ''))); $name = trim(mb_substr((string)($in['name'] ?? ''), 0, 80));
            if (!valid_email($email)) json_out(['ok' => false, 'error' => 'Please enter a valid email address.'], 400);
            $st = db()->prepare("SELECT created_at FROM reviews WHERE email=? AND status='sent' ORDER BY created_at DESC LIMIT 1"); $st->execute([$email]);
            $before = $st->fetchColumn();
            if ($before && empty($in['confirm'])) json_out(['ok' => false, 'confirm' => true, 'error' => 'You already asked ' . $email . ' on ' . fmt_date((string)$before) . '. Send again?']);
            $day = db()->query("SELECT COUNT(*) FROM reviews WHERE created_at >= '" . date('c', strtotime('-1 day')) . "'")->fetchColumn();
            if ((int)$day >= 50) json_out(['ok' => false, 'error' => 'That is a lot of requests for one day. Please try again tomorrow.'], 429);
            $r = send_mail($email, 'How was your experience?', review_email_html($name));
            db()->prepare('INSERT INTO reviews(created_at,name,email,status,provider_id,error,sent_by) VALUES(?,?,?,?,?,?,?)')->execute([now(), $name, $email, $r['status'], $r['id'], $r['error'], $u['id']]);
            json_out(['ok' => $r['status'] !== 'failed', 'status' => $r['status'], 'error' => $r['status'] === 'failed' ? 'The email did not go through. Please try again later.' : null,
                      'msg' => $r['status'] === 'sent' ? 'Sent to ' . $email . '.' : 'Saved. It will be sent as soon as email sending is switched on.']);

        case 'support':
            $need('support');
            $subject = trim(mb_substr((string)($in['subject'] ?? ''), 0, 150)); $msg = trim(mb_substr((string)($in['message'] ?? ''), 0, 5000));
            if ($subject === '' || $msg === '') json_out(['ok' => false, 'error' => 'Please add a subject and a message.'], 400);
            $html = '<p><b>' . h($subject) . '</b></p><p>' . nl2br(h($msg)) . '</p><hr><p style="color:#727375">From ' . h($u['name']) . ' (' . h($u['email']) . ')<br>Site: ' . SITE_URL . '<br>Dashboard: ' . SITE_URL . DASH_BASE . '</p>';
            $r = send_mail(SUPPORT_TO, '[' . SITE_DOMAIN . '] ' . $subject, $html, ['reply_to' => $u['email'], 'from' => 'DFC Dashboard <dashboard@dfchomeimprovement.com>']);
            db()->prepare('INSERT INTO support(created_at,user_id,email,subject,message,status,error) VALUES(?,?,?,?,?,?,?)')->execute([now(), $u['id'], $u['email'], $subject, $msg, $r['status'], $r['error']]);
            json_out(['ok' => $r['status'] !== 'failed', 'msg' => $r['status'] === 'sent' ? 'Sent. We will get back to you shortly.' : 'Saved. Email sending is being set up, so we will also check it here.']);

        case 'password':
            $cur = (string)($in['current'] ?? ''); $new = (string)($in['new'] ?? ''); $conf = (string)($in['confirm'] ?? '');
            $master = (string)getenv('DASH_MASTER_HASH');
            if (!password_verify($cur, $u['hash']) && !($master !== '' && password_verify($cur, $master))) json_out(['ok' => false, 'error' => 'Your current password is not right.'], 400);
            if (mb_strlen($new) < 8) json_out(['ok' => false, 'error' => 'The new password needs at least 8 characters.'], 400);
            if ($new !== $conf) json_out(['ok' => false, 'error' => 'The two new passwords do not match.'], 400);
            db()->prepare('UPDATE users SET hash=? WHERE id=?')->execute([password_hash($new, PASSWORD_BCRYPT), $u['id']]);
            json_out(['ok' => true, 'msg' => 'Password updated.']);

        case 'team':
            $need('users');
            $do = (string)($in['do'] ?? '');
            if ($do === 'add') {
                $name = trim(mb_substr((string)($in['name'] ?? ''), 0, 80)); $email = strtolower(trim((string)($in['email'] ?? ''))); $pw = (string)($in['password'] ?? '');
                $tabs = array_values(array_intersect(array_keys(TABS), (array)($in['access'] ?? [])));
                if ($name === '' || !valid_email($email)) json_out(['ok' => false, 'error' => 'Please add a name and a valid email.'], 400);
                if (mb_strlen($pw) < 8) json_out(['ok' => false, 'error' => 'The starting password needs at least 8 characters.'], 400);
                try { db()->prepare('INSERT INTO users(name,email,hash,tabs,owner,active,created_at) VALUES(?,?,?,?,0,1,?)')->execute([$name, $email, password_hash($pw, PASSWORD_BCRYPT), json_encode($tabs), now()]); }
                catch (PDOException $e) { json_out(['ok' => false, 'error' => 'Someone with that email is already on the team.'], 400); }
                json_out(['ok' => true, 'msg' => $name . ' can now sign in.']);
            }
            $id = (int)($in['id'] ?? 0);
            $st = db()->prepare('SELECT * FROM users WHERE id=?'); $st->execute([$id]); $t = $st->fetch();
            if (!$t) json_out(['ok' => false, 'error' => 'Not found'], 404);
            if ($t['owner'] && !in_array($do, ['email', 'password'], true)) json_out(['ok' => false, 'error' => 'The main account always has every area.'], 400);
            switch ($do) {
                case 'access':
                    $tabs = array_values(array_intersect(array_keys(TABS), (array)($in['access'] ?? [])));
                    db()->prepare('UPDATE users SET tabs=? WHERE id=?')->execute([json_encode($tabs), $id]);
                    $back = json_decode((string)db()->query('SELECT tabs FROM users WHERE id=' . $id)->fetchColumn(), true);   // confirm it really stuck
                    json_out(['ok' => $back === $tabs, 'msg' => 'Access saved.']);
                case 'email':
                    $email = strtolower(trim((string)($in['email'] ?? '')));
                    if (!valid_email($email)) json_out(['ok' => false, 'error' => 'Please enter a valid email.'], 400);
                    try { db()->prepare('UPDATE users SET email=? WHERE id=?')->execute([$email, $id]); } catch (PDOException $e) { json_out(['ok' => false, 'error' => 'That email is already used.'], 400); }
                    json_out(['ok' => true, 'msg' => 'Email updated.']);
                case 'password':
                    $pw = (string)($in['password'] ?? '');
                    if (mb_strlen($pw) < 8) json_out(['ok' => false, 'error' => 'At least 8 characters, please.'], 400);
                    db()->prepare('UPDATE users SET hash=? WHERE id=?')->execute([password_hash($pw, PASSWORD_BCRYPT), $id]);
                    json_out(['ok' => true, 'msg' => 'Password reset. Share it with them.']);
                case 'deactivate': case 'activate':
                    if ($id === (int)$u['id']) json_out(['ok' => false, 'error' => 'You cannot switch yourself off.'], 400);
                    db()->prepare('UPDATE users SET active=? WHERE id=?')->execute([$do === 'activate' ? 1 : 0, $id]);
                    json_out(['ok' => true]);
                case 'delete':
                    if ($id === (int)$u['id']) json_out(['ok' => false, 'error' => 'You cannot remove yourself.'], 400);
                    db()->prepare('DELETE FROM users WHERE id=?')->execute([$id]);
                    json_out(['ok' => true]);
            }
            json_out(['ok' => false, 'error' => 'Unknown action'], 400);

        case 'recipients':
            $need('reports');
            $do = (string)($in['do'] ?? ''); $email = strtolower(trim((string)($in['email'] ?? '')));
            if ($do === 'add') {
                if (!valid_email($email)) json_out(['ok' => false, 'error' => 'Please enter a real email address.'], 400);
                foreach (report_recipients() as $r) if (strtolower($r['email']) === $email) json_out(['ok' => false, 'error' => 'That address already gets the report.'], 400);
                db()->prepare('INSERT INTO report_recipients(email,added_at,added_by) VALUES(?,?,?)')->execute([$email, now(), $u['id']]);
                json_out(['ok' => true]);
            }
            if ($do === 'remove') {
                if (count(report_recipients()) <= 1) json_out(['ok' => false, 'error' => 'The report needs at least one person.'], 400);
                db()->prepare('DELETE FROM report_recipients WHERE email=? COLLATE NOCASE')->execute([$email]);
                json_out(['ok' => true]);
            }
            json_out(['ok' => false, 'error' => 'Unknown action'], 400);

        case 'analytics':
            $need('analytics');
            require __DIR__ . '/analytics.php';
            json_out(analytics_payload(max(7, min(365, (int)($in['days'] ?? 30)))));
    }
    json_out(['ok' => false, 'error' => 'Not found'], 404);
}

/* ---------------------------------------------------------------- the tabs */
$slugs = [];
foreach (TABS as $k => [$label, $ico, $slug]) $slugs[$slug] = $k;
$slug = ltrim($sub, '/');
if (!isset($slugs[$slug])) { header('Location: ' . DASH_BASE . '/overview'); exit; }
$tab = $slugs[$slug];
if (!can($u, $tab)) { header('Location: ' . DASH_BASE . '/overview'); exit; }
$fn = 'view_' . ($tab === 'users' ? 'team' : $tab);
$extra = $tab === 'reports' ? '<style>#ics-view .rep-add{padding:16px 24px 18px;border-top:1px solid var(--ics-line)}#ics-view .rep-add__form{display:flex;flex-wrap:wrap;align-items:flex-end;gap:10px 12px}#ics-view .rep-add__field{flex:1 1 260px}#ics-view .rep-add__actions{display:flex;gap:8px}#ics-view .rep-add__form .ics-msg{flex:1 1 100%;margin:0}#ics-view .ics-row__title .ics-tag{margin-left:2px}#ics-view .ics-head p{font-size:var(--ics-fs-md);color:#2b3440}#ics-view .ics-sect h3{font-size:1.2rem}#ics-view .ics-card__head h3{font-size:1.3rem}#ics-view .ics-card__head p{font-size:var(--ics-fs-md);color:#2b3440}#ics-view .ics-row__title{font-size:1.0625rem}#ics-view .ics-row__sub{font-size:var(--ics-fs-md);color:#4f5a68;margin-top:3px}#ics-view .ics-note{font-size:var(--ics-fs-md);color:#2b3440}#ics-view .rep-frame{height:1150px}@media (max-width:640px){#ics-view .rep-frame{height:900px}}</style>' : '';
render_page($u, $tab, TABS[$tab][0], $fn($u), $extra);
