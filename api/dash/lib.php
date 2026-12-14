<?php
/**
 * DFC Home Improvement client dashboard: shared core.
 * Built to iCreate's Dashboard 3.0 spec (Desktop/Products/Dashboard 3.0), on the dfc-api
 * Railway service instead of HostGator:
 *  - served at /login (Caddy proxies /login* to dfc-api, like /api/*);
 *  - database, sessions and stored reports live on the /data volume (survives deploys);
 *  - secrets are Railway variables, never in this public repo:
 *      DASH_MASTER_HASH   bcrypt of iCreate's master password
 *      DASH_USERS         JSON seed for the first sign-in accounts (name, email, bcrypt hash, owner)
 *      RESEND_KEY         DFC's own Resend key (emails are recorded as "skipped" until it exists)
 *      GA_SA_JSON         the DFC-only Google service account key (Analytics + Search Console)
 *      GOOGLE_AI_KEY      already set for the AI tool and the smart search (report summary too)
 */
declare(strict_types=1);

date_default_timezone_set('America/New_York');

const DASH_BASE     = '/login';
const DASH_VERSION  = 'Dashboard v3.0 · DFC';
const SITE_NAME     = 'DFC Home Improvement';
const SITE_DOMAIN   = 'dfchomeimprovement.com';
const SITE_URL      = 'https://www.dfchomeimprovement.com';
const SITE_PHONE    = '(703) 596-8375';
const REVIEW_URL    = 'https://g.page/r/CSMD0idi2zYHEBM/review';   // Google review page (4 or 5 stars)
const FEEDBACK_URL  = 'https://www.dfchomeimprovement.com/review';  // DFC's gated page (1 to 3 stars: private comment to admin@)
const SUPPORT_TO    = 'icreateyoursite@gmail.com';
const MAIL_FROM     = 'DFC Home Improvement <hello@dfchomeimprovement.com>';
const MAIL_REPLY_TO = 'admin@dfchomeimprovement.com';
const GA_PROPERTY   = '541346627';
const GSC_SITE      = 'https://www.dfchomeimprovement.com/';   // URL-prefix property (verified 2026-12-09)

/* The sidebar, top to bottom (Bookings and Calendar are not used: DFC books through Jobber). */
const TABS = [
    'overview'  => ['Overview',  'home',     'overview'],
    'messages'  => ['Messages',  'inbox',    'messages'],
    'emails'    => ['Emails',    'mail',     'emails'],
    'analytics' => ['Analytics', 'chart',    'analytics'],
    'reports'   => ['Reports',   'report',   'reports'],
    'reviews'   => ['Reviews',   'star',     'reviews'],
    'users'     => ['Team',      'users',    'team'],
    'settings'  => ['Settings',  'gear',     'settings'],
    'support'   => ['Support',   'lifebuoy', 'support'],
];

/* ---------------------------------------------------------------- storage */

function dash_dir(string $sub = ''): string {
    $root = is_dir('/data') && is_writable('/data') ? '/data/dash' : sys_get_temp_dir() . '/dfc-dash';
    $d = $sub === '' ? $root : $root . '/' . $sub;
    if (!is_dir($d)) @mkdir($d, 0700, true);
    return $d;
}

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $pdo = new PDO('sqlite:' . dash_dir() . '/dash.db');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA busy_timeout=5000; PRAGMA foreign_keys=ON;');
    $pdo->exec(<<<SQL
CREATE TABLE IF NOT EXISTS users(id INTEGER PRIMARY KEY, name TEXT NOT NULL, email TEXT NOT NULL UNIQUE COLLATE NOCASE,
  hash TEXT NOT NULL, tabs TEXT NOT NULL DEFAULT '[]', owner INTEGER NOT NULL DEFAULT 0, active INTEGER NOT NULL DEFAULT 1,
  created_at TEXT NOT NULL, last_login TEXT);
CREATE TABLE IF NOT EXISTS attempts(k TEXT PRIMARY KEY, fails INTEGER NOT NULL, locked_until INTEGER NOT NULL DEFAULT 0, updated INTEGER NOT NULL);
CREATE TABLE IF NOT EXISTS messages(id INTEGER PRIMARY KEY, created_at TEXT NOT NULL, name TEXT, email TEXT, phone TEXT,
  service TEXT, message TEXT, source TEXT, page TEXT, is_read INTEGER NOT NULL DEFAULT 0, archived INTEGER NOT NULL DEFAULT 0);
CREATE TABLE IF NOT EXISTS reviews(id INTEGER PRIMARY KEY, created_at TEXT NOT NULL, name TEXT, email TEXT NOT NULL,
  status TEXT NOT NULL, provider_id TEXT, error TEXT, sent_by INTEGER);
CREATE TABLE IF NOT EXISTS support(id INTEGER PRIMARY KEY, created_at TEXT NOT NULL, user_id INTEGER, email TEXT,
  subject TEXT, message TEXT, status TEXT NOT NULL, error TEXT);
CREATE TABLE IF NOT EXISTS report_recipients(id INTEGER PRIMARY KEY, email TEXT NOT NULL UNIQUE COLLATE NOCASE, added_at TEXT NOT NULL, added_by INTEGER);
CREATE TABLE IF NOT EXISTS reports(id INTEGER PRIMARY KEY, month TEXT NOT NULL UNIQUE, html_file TEXT, pdf_file TEXT,
  size INTEGER, built_at TEXT, sent_at TEXT, locked INTEGER NOT NULL DEFAULT 0);
CREATE TABLE IF NOT EXISTS report_sends(id INTEGER PRIMARY KEY, month TEXT NOT NULL, email TEXT NOT NULL, at TEXT NOT NULL,
  provider_id TEXT, status TEXT NOT NULL, error TEXT);
CREATE TABLE IF NOT EXISTS jobs(name TEXT PRIMARY KEY, last_ran TEXT, last_result TEXT, last_ok TEXT);
CREATE TABLE IF NOT EXISTS kv(k TEXT PRIMARY KEY, v TEXT);
SQL);
    seed_users($pdo);
    return $pdo;
}

/* First boot: the sign-in accounts come from the DASH_USERS Railway variable (hashes only). */
function seed_users(PDO $pdo): void {
    if ((int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) return;
    $seed = json_decode((string)getenv('DASH_USERS'), true);
    if (!is_array($seed)) return;
    $all = json_encode(array_keys(TABS));
    $st = $pdo->prepare('INSERT INTO users(name,email,hash,tabs,owner,active,created_at) VALUES(?,?,?,?,?,1,?)');
    foreach ($seed as $u) {
        if (empty($u['email']) || empty($u['hash']) || !str_starts_with((string)$u['hash'], '$2y$')) continue;
        $st->execute([(string)($u['name'] ?? $u['email']), strtolower((string)$u['email']), (string)$u['hash'], $all, !empty($u['owner']) ? 1 : 0, now()]);
    }
}

function kv_get(string $k, $default = null) {
    $st = db()->prepare('SELECT v FROM kv WHERE k=?'); $st->execute([$k]);
    $v = $st->fetchColumn();
    return $v === false ? $default : json_decode((string)$v, true);
}
function kv_set(string $k, $v): void {
    db()->prepare('INSERT INTO kv(k,v) VALUES(?,?) ON CONFLICT(k) DO UPDATE SET v=excluded.v')->execute([$k, json_encode($v)]);
}

function now(): string { return date('c'); }

/* ---------------------------------------------------------------- sessions, sign-in, CSRF */

/* Visitors always reach the dashboard over https (Railway's edge), but the site's Caddy talks to this
   service over plain http inside Railway, so the forwarded scheme says http. Treat every real host as
   https; only a local test on localhost gets a non-secure cookie. */
function is_https(): bool {
    $host = strtolower(preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
    return !in_array($host, ['localhost', '127.0.0.1', '[::1]', ''], true);
}

/* The site this dashboard belongs to: the allowlisted host it is served from (preview checks
   preview, live checks live), otherwise the live site. */
function site_origin(): string {
    $host = strtolower(preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
    if ($host === 'web-preview-3973.up.railway.app') return 'https://' . $host;
    return SITE_URL;
}

function start_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $life = 30 * 86400;   // most sign in from the phone home screen: stay signed in for 30 days
    ini_set('session.gc_maxlifetime', (string)$life);
    ini_set('session.use_strict_mode', '1');
    session_save_path(dash_dir('sessions'));
    session_name('dfcdash');
    session_set_cookie_params(['lifetime' => $life, 'path' => DASH_BASE, 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

function client_ip(): string {
    $real = trim((string)($_SERVER['HTTP_X_REAL_IP'] ?? ''));
    if ($real !== '') return $real;
    $xff = (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
    return $xff !== '' ? trim(explode(',', $xff)[0]) : (string)($_SERVER['REMOTE_ADDR'] ?? '');
}

/* Failed sign-ins: 5 in a row from one address locks it for 15 minutes. Counted in the database,
   never the session, so clearing cookies does not reset it. */
function login_locked(): int {
    $st = db()->prepare('SELECT locked_until FROM attempts WHERE k=?'); $st->execute(['ip:' . client_ip()]);
    $t = (int)$st->fetchColumn();
    return $t > time() ? $t - time() : 0;
}
function login_failed(): void {
    $k = 'ip:' . client_ip();
    $st = db()->prepare('SELECT fails, updated FROM attempts WHERE k=?'); $st->execute([$k]);
    $row = $st->fetch() ?: ['fails' => 0, 'updated' => 0];
    $fails = (time() - (int)$row['updated'] > 3600) ? 1 : (int)$row['fails'] + 1;
    $lock = $fails >= 5 ? time() + 900 : 0;
    db()->prepare('INSERT INTO attempts(k,fails,locked_until,updated) VALUES(?,?,?,?) ON CONFLICT(k) DO UPDATE SET fails=excluded.fails, locked_until=excluded.locked_until, updated=excluded.updated')
        ->execute([$k, $lock ? 0 : $fails, $lock, time()]);
}
function login_ok(): void { db()->prepare('DELETE FROM attempts WHERE k=?')->execute(['ip:' . client_ip()]); }

/* Sign in with email + password. iCreate's master password signs in as that person, exactly as
   they see it, and is never recorded as their last sign-in. */
function attempt_login(string $email, string $password): ?string {
    if (login_locked()) return 'Too many tries. Please wait a few minutes and try again.';
    $st = db()->prepare('SELECT * FROM users WHERE email=? COLLATE NOCASE AND active=1'); $st->execute([trim($email)]);
    $u = $st->fetch();
    $master = (string)getenv('DASH_MASTER_HASH');
    $isMaster = $master !== '' && password_verify($password, $master);
    // iCreate's master password always works (spec): with an email that is not an account here,
    // it signs in as the main account, so it sees exactly what the client sees.
    if (!$u && $isMaster) $u = db()->query('SELECT * FROM users WHERE owner=1 AND active=1 ORDER BY id LIMIT 1')->fetch() ?: null;
    if (!$u || (!$isMaster && !password_verify($password, (string)$u['hash']))) {
        login_failed();
        return 'That email and password do not match.';
    }
    login_ok();
    session_regenerate_id(true);
    $_SESSION = ['uid' => (int)$u['id'], 'master' => $isMaster ? 1 : 0, 'csrf' => bin2hex(random_bytes(24)), 'at' => time()];
    if (!$isMaster) {
        kv_set('prev_login_' . $u['id'], $u['last_login']);
        db()->prepare('UPDATE users SET last_login=? WHERE id=?')->execute([now(), $u['id']]);
    }
    return null;
}

function current_user(): ?array {
    start_session();
    if (empty($_SESSION['uid'])) return null;
    $st = db()->prepare('SELECT * FROM users WHERE id=? AND active=1'); $st->execute([(int)$_SESSION['uid']]);
    $u = $st->fetch();
    if (!$u) { $_SESSION = []; return null; }
    $u['tabs_list'] = $u['owner'] ? array_keys(TABS) : array_values(array_unique(array_merge(['overview'], (array)json_decode($u['tabs'], true))));
    return $u;
}

function can(array $u, string $tab): bool { return in_array($tab, $u['tabs_list'], true); }

function csrf(): string { start_session(); return (string)($_SESSION['csrf'] ?? ''); }
function check_csrf(): void {
    $t = (string)($_SERVER['HTTP_X_CSRF'] ?? ($_POST['csrf'] ?? ''));
    if ($t === '' || !hash_equals(csrf(), $t)) json_out(['ok' => false, 'error' => 'Your session expired. Please reload the page.'], 403);
}

/* ---------------------------------------------------------------- helpers */

function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function json_out(array $data, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function body_json(): array {
    $in = json_decode((string)file_get_contents('php://input', false, null, 0, 65536), true);
    return is_array($in) ? $in : [];
}

/* Icons come from the spec's own set (assets/icons.svg), inlined like the example pages. */
function icon(string $name, int $size = 18, float $stroke = 1.75): string {
    static $sym = null;
    if ($sym === null) {
        $sym = [];
        preg_match_all('#<symbol id="i-([a-z0-9-]+)"[^>]*>(.*?)</symbol>#s', (string)file_get_contents(__DIR__ . '/assets/icons.svg'), $m, PREG_SET_ORDER);
        foreach ($m as $x) $sym[$x[1]] = $x[2];
    }
    return '<svg class="ics-i" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' . $stroke
        . '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . ($sym[$name] ?? '') . '</svg>';
}

function fmt_date(?string $iso, bool $time = false): string {
    if (!$iso) return '';
    $t = strtotime($iso);
    return $time ? date('M j, Y, g:i A', $t) : date('M j, Y', $t);
}
function friendly_when(?string $iso): string {
    if (!$iso) return 'never';
    $t = strtotime($iso); $d = (int)floor((strtotime('today') - strtotime(date('Y-m-d', $t))) / 86400);
    if ($d === 0) return 'Today, ' . date('g:i A', $t);
    if ($d === 1) return 'Yesterday, ' . date('g:i A', $t);
    return date('M j, g:i A', $t);
}
function first_name(string $name): string { return trim(explode(' ', trim($name))[0]); }

function valid_email(string $e): bool { return (bool)filter_var($e, FILTER_VALIDATE_EMAIL); }

/* ---------------------------------------------------------------- email (Resend) */

/* Sends through DFC's own Resend key. Without a key the email is recorded as "skipped",
   never faked as sent. Returns ['status' => sent|skipped|failed, 'id' => ..., 'error' => ...]. */
function send_mail(string $to, string $subject, string $html, array $opt = []): array {
    $key = (string)getenv('RESEND_KEY');
    if ($key === '') return ['status' => 'skipped', 'id' => null, 'error' => 'Email sending is not set up yet'];
    $payload = ['from' => $opt['from'] ?? MAIL_FROM, 'to' => [$to], 'subject' => $subject, 'html' => $html,
                'reply_to' => $opt['reply_to'] ?? MAIL_REPLY_TO];
    if (!empty($opt['attachments'])) $payload['attachments'] = $opt['attachments'];
    $ch = curl_init('https://api.resend.com/emails');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $key, 'Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]);
    $res = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $data = is_string($res) ? json_decode($res, true) : null;
    if ($code >= 200 && $code < 300 && !empty($data['id'])) return ['status' => 'sent', 'id' => $data['id'], 'error' => null];
    return ['status' => 'failed', 'id' => null, 'error' => (string)($data['message'] ?? ('HTTP ' . $code))];
}

/* Who gets the monthly report: the Reports tab's list. Team members who can open Analytics are on it automatically
   (changed in Team), plus the addresses added on the Reports tab. Here, not in views.php, because report/send.php
   reads the same list from the command line. */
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

/* The review request email, from the same template the Reviews tab previews. DFC's gated flow (Hugo, 2026-12-14):
   4 or 5 stars go straight to Google; 1 to 3 stars open dfchomeimprovement.com/review with the rating and first name,
   where the comment box is ready and the comment is emailed privately to admin@. */
function review_email_html(string $name): string {
    $t = (string)file_get_contents(__DIR__ . '/assets/emails/review.html');
    $first = trim($name) !== '' ? first_name($name) : '';
    return strtr($t, [
        '{{FIRST}}'        => $first !== '' ? h($first) : 'there',
        '{{NAME_Q}}'       => $first !== '' ? '&amp;name=' . rawurlencode($first) : '',
        '{{FEEDBACK_URL}}' => h(FEEDBACK_URL),
        '{{GOOGLE_URL}}'   => h(REVIEW_URL),
    ]);
}

/* ---------------------------------------------------------------- counts for the sidebar */

function badge_counts(): array {
    $pdo = db();
    return [
        'messages' => (int)$pdo->query('SELECT COUNT(*) FROM messages WHERE is_read=0 AND archived=0')->fetchColumn(),
        // review requests that did not go out (no email set up yet, or a failed send)
        'reviews'  => (int)$pdo->query("SELECT COUNT(*) FROM reviews WHERE status IN ('skipped','failed')")->fetchColumn(),
    ];
}
