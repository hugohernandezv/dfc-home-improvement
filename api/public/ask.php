<?php
/**
 * "Ask anything" AI search in the site header: server side.
 *
 *   POST /api/ask   {"question": "..."}  ->  {answer, details, links[], suggestions[]}
 *
 * Answers come ONLY from DFC's own website. Per question we rank sections of the
 * site's pages against the question, hand the best few to Gemini as the only
 * sources, and keep the reply short and in a fixed shape. Ported from the
 * McManus Kitchen and Bath build, adapted for Railway:
 *  - the key is the GOOGLE_AI_KEY Railway variable (same key as the AI tool);
 *  - the site index is built from the live site itself: sitemap.xml lists the
 *    pages, they are fetched from the same host the visitor is on (so preview
 *    answers from preview, production from production) and cached on the /data
 *    volume for a few hours. New blog posts are picked up without a rebuild.
 *  - questions are logged to /data/ask-log/YYYY-MM.jsonl (no IP address kept).
 */
declare(strict_types=1);

const ASK_INDEX_TTL = 6 * 3600;          // rebuild the site index at most every 6 hours
const ASK_SITE_NAME = 'DFC Home Improvement';

function ask_out(array $body, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function ask_client_ip(): string {
    $real = trim((string)($_SERVER['HTTP_X_REAL_IP'] ?? ''));
    if ($real !== '') return $real;
    $xff = (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
    if ($xff !== '') return trim(explode(',', $xff)[0]);
    return (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

function ask_dir(string $name): string {
    $root = is_dir('/data') && is_writable('/data') ? '/data' : sys_get_temp_dir();
    $dir = $root . '/' . $name;
    @mkdir($dir, 0700, true);
    return $dir;
}

/* ---------- protections (this endpoint costs money per question) ----------
   1. Only DFC's own pages may ask: the Origin (or Referer) host must be on the allowlist, and a
      browser's Sec-Fetch-Site must say same-origin. No CORS headers are ever sent, so other
      websites' scripts cannot call it from a visitor's browser.
   2. Only a JSON POST, with a small body (4 KB) and a question of at most 500 characters.
   3. Per visitor: 6 a minute, 20 an hour, 60 a day. Site-wide: 400 a day (Smart Search product numbers).
   ASK_ALLOWED_HOSTS (comma separated) can replace the default allowlist from Railway. */
const ASK_HOSTS_DEFAULT = 'www.dfchomeimprovement.com,dfchomeimprovement.com,web-preview-3973.up.railway.app';

function ask_allowed_hosts(): array {
    $env = trim((string)getenv('ASK_ALLOWED_HOSTS'));
    return array_values(array_filter(array_map('trim', explode(',', strtolower($env !== '' ? $env : ASK_HOSTS_DEFAULT)))));
}

/* host of the page that sent the question: Origin first, Referer when a browser leaves Origin out */
function ask_page_host(): string {
    foreach (['HTTP_ORIGIN', 'HTTP_REFERER'] as $h) {
        $v = trim((string)($_SERVER[$h] ?? ''));
        if ($v === '' || $v === 'null') continue;
        $host = strtolower((string)parse_url($v, PHP_URL_HOST));
        if ($host !== '') return $host;
    }
    return '';
}

function ask_guard(): void {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') ask_out(['error' => 'POST only'], 405);
    if (!in_array(ask_page_host(), ask_allowed_hosts(), true)) ask_out(['error' => 'Not allowed.'], 403);
    $site = strtolower((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? ''));
    if ($site !== '' && $site !== 'same-origin') ask_out(['error' => 'Not allowed.'], 403);
    if (!str_contains(strtolower((string)($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json')) ask_out(['error' => 'Not allowed.'], 415);
    if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 4096) ask_out(['error' => 'Question is too long.'], 413);
}

function ask_throttle(): void {
    $dir = sys_get_temp_dir() . '/dfc-ask';
    @mkdir($dir, 0700, true);
    $ip = ask_client_ip();
    $windows = [
        ['m', date('Y-m-d-H-i'), 6,  'Please wait a moment before asking another question.'],
        ['h', date('Y-m-d-H'),   20, 'You have asked a lot of questions this hour. Please try again a little later, or give us a call at (703) 596-8375.'],
        ['d', date('Y-m-d'),     60, 'You have reached today\'s limit for questions. Please give us a call at (703) 596-8375.'],
    ];
    $hits = [];
    foreach ($windows as [$k, $win, $max, $msg]) {
        $f = $dir . '/' . $k . '-' . hash('sha256', $ip . '|' . $win) . '.cnt';
        $n = (int)@file_get_contents($f);
        if ($n >= $max) ask_out(['error' => $msg], 429);
        $hits[$f] = $n;
    }
    $all = $dir . '/all-' . date('Y-m-d') . '.cnt';
    $t = (int)@file_get_contents($all);
    if ($t >= 400) ask_out(['error' => 'Our assistant is very busy today. Please give us a call at (703) 596-8375.'], 429);
    foreach ($hits as $f => $n) @file_put_contents($f, (string)($n + 1), LOCK_EX);
    @file_put_contents($all, (string)($t + 1), LOCK_EX);
    if (random_int(1, 50) === 1) {   // now and then, clear counters older than two days
        foreach (glob($dir . '/*.cnt') ?: [] as $f) if (@filemtime($f) < time() - 2 * 86400) @unlink($f);
    }
}

/* The site to read: the allowlisted page the question came from (preview answers from preview),
   otherwise production. SITE_ORIGIN overrides it for local testing. */
function ask_origin(): string {
    $env = trim((string)getenv('SITE_ORIGIN'));
    if ($env !== '') return rtrim($env, '/');
    $host = ask_page_host();
    if (in_array($host, ask_allowed_hosts(), true)) return 'https://' . ($host === 'dfchomeimprovement.com' ? 'www.dfchomeimprovement.com' : $host);
    return 'https://www.dfchomeimprovement.com';
}

/* ---------- site index ---------- */

function ask_fetch_many(array $urls, int $timeout = 10): array {
    $mh = curl_multi_init();
    $hs = [];
    foreach ($urls as $k => $u) {
        $ch = curl_init($u);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
            CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_USERAGENT => 'DFC-site-assistant/1.0 (+indexing its own site)',
        ]);
        curl_multi_add_handle($mh, $ch);
        $hs[$k] = $ch;
    }
    do { $st = curl_multi_exec($mh, $running); if ($running) curl_multi_select($mh, 1.0); } while ($running && $st === CURLM_OK);
    $out = [];
    foreach ($hs as $k => $ch) {
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $out[$k] = $code === 200 ? (string)curl_multi_getcontent($ch) : '';
        curl_multi_remove_handle($mh, $ch);
    }
    curl_multi_close($mh);
    return $out;
}

/* One page -> sections split at h1/h2/h3 (and FAQ questions), text only. Skips the header, menus,
   footer, scripts and anything hidden from people. */
function ask_page_sections(string $html, string $path): array {
    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"?>' . $html, LIBXML_NOWARNING | LIBXML_NOERROR);
    libxml_clear_errors();
    $xp = new DOMXPath($doc);
    $title = trim((string)($xp->query('//title')->item(0)?->textContent ?? ''));
    // "About Us | DFC Home Improvement" -> "About Us"; "DFC Home Improvement — See Your..." -> "See Your..."
    $parts = array_values(array_filter(array_map('trim', preg_split('/\s+[|\x{2014}]\s+/u', $title)), fn($t) => $t !== '' && strcasecmp($t, ASK_SITE_NAME) !== 0));
    $title = $parts[0] ?? $title;
    if ($path === '/') $title = 'Home';
    $root = $xp->query('//main')->item(0) ?? $xp->query('//body')->item(0);
    if (!$root) return [];
    $skipTags = ['script' => 1, 'style' => 1, 'svg' => 1, 'noscript' => 1, 'template' => 1, 'header' => 1, 'nav' => 1, 'footer' => 1, 'iframe' => 1, 'form' => 1, 'button' => 1];
    $sections = [];
    $cur = ['h' => $title, 'parts' => []];
    $walk = function (DOMNode $n) use (&$walk, &$sections, &$cur, $skipTags) {
        foreach ($n->childNodes as $c) {
            if ($c instanceof DOMText) { $t = trim($c->textContent); if ($t !== '') $cur['parts'][] = $t; continue; }
            if (!($c instanceof DOMElement)) continue;
            $tag = strtolower($c->tagName);
            if (isset($skipTags[$tag])) continue;
            if ($c->hasAttribute('hidden') || $c->getAttribute('aria-hidden') === 'true' || $c->hasAttribute('inert')) continue;
            $cls = ' ' . $c->getAttribute('class') . ' ';
            if (preg_match('/ (mobile-menu|breadcrumb|cta-band|pband--cta|review-rail|footer-bottom) /', $cls)) continue;
            if (in_array($tag, ['h1', 'h2', 'h3', 'summary'], true)) {
                if ($cur['parts']) $sections[] = $cur;
                $cur = ['h' => trim(preg_replace('/\s+/u', ' ', $c->textContent)), 'parts' => []];
                continue;
            }
            $walk($c);
            if (in_array($tag, ['p', 'li', 'div', 'figure', 'blockquote', 'section', 'article', 'dd', 'dt', 'td'], true)) $cur['parts'][] = "\n";
        }
    };
    $walk($root);
    if ($cur['parts']) $sections[] = $cur;
    $rows = [];
    foreach ($sections as $s) {
        $text = preg_replace('/[ \t]*\n[\s\n]*/u', ' ', implode(' ', $s['parts']));
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        if (mb_strlen($text) < 40) continue;
        // long sections are cut into ~1,100 character pieces so one page cannot crowd out the rest
        foreach (mb_str_split($text, 1100) as $i => $piece) {
            $rows[] = ['url' => $path, 'title' => $title, 'h' => $s['h'] . ($i ? ' (continued)' : ''), 'text' => $piece];
        }
    }
    return $rows;
}

function ask_build_index(string $origin): ?array {
    $sm = ask_fetch_many(['sm' => $origin . '/sitemap.xml'], 10)['sm'] ?? '';
    if (!preg_match_all('#<loc>\s*([^<]+?)\s*</loc>#', $sm, $m)) return null;
    $paths = [];
    foreach ($m[1] as $u) {
        $p = parse_url(html_entity_decode($u), PHP_URL_PATH) ?: '/';
        if (preg_match('#^/(privacy|terms)(\.html)?$#', $p)) continue;   // legal pages answer nothing a homeowner asks
        $paths[$p] = $origin . $p;
    }
    if (!$paths) return null;
    $pages = ask_fetch_many($paths, 12);
    $rows = [];
    foreach ($pages as $p => $html) if ($html !== '') foreach (ask_page_sections($html, $p) as $r) $rows[] = $r;
    return $rows ? ['origin' => $origin, 'built' => time(), 'pages' => count(array_filter($pages)), 'rows' => $rows] : null;
}

function ask_index(string $origin): array {
    $file = ask_dir('ask') . '/site-index-' . preg_replace('/[^a-z0-9.-]+/', '_', parse_url($origin, PHP_URL_HOST) ?: 'site') . '.json';
    $idx = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;
    if (is_array($idx) && !empty($idx['rows']) && time() - (int)($idx['built'] ?? 0) < ASK_INDEX_TTL) return $idx['rows'];
    $fresh = ask_build_index($origin);
    if ($fresh) { @file_put_contents($file, json_encode($fresh, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), LOCK_EX); return $fresh['rows']; }
    return is_array($idx) ? (array)($idx['rows'] ?? []) : [];    // the site could not be read: keep the last good copy
}

/* ---------- retrieval ---------- */

const ASK_STOP = 'the and for are you your our can how what when where which who why does did do is it its this that with from have has had will would should could about into than then them they their there these those just also any some much many more most very too not but get got make take want need like know tell me my we us an a of to in on at by or be as if so up out over dfc home improvement';
const ASK_SYN = [
    'cost' => ['price', 'budget', 'pricing'], 'price' => ['cost', 'budget', 'pricing'], 'budget' => ['cost', 'price'],
    'long' => ['weeks', 'timeline', 'schedule'], 'timeline' => ['weeks', 'schedule'], 'bathroom' => ['bath'], 'bath' => ['bathroom'],
    'kitchen' => ['kitchens'], 'warranty' => ['guarantee', 'warranties'], 'permit' => ['permits', 'inspections'], 'estimate' => ['consultation', 'quote'],
    'quote' => ['estimate', 'consultation'], 'consultation' => ['consult', 'estimate'], 'addition' => ['additions'], 'financing' => ['finance', 'payments', 'loan'],
    'finance' => ['financing', 'payments'], 'license' => ['licensed', 'class'], 'licensed' => ['license', 'class'], 'insured' => ['insurance'],
    'area' => ['serve', 'serving', 'areas'], 'serve' => ['areas', 'serving'], 'basement' => ['basements'], 'deck' => ['decks', 'patio'],
    'render' => ['rendering', '3d'], 'design' => ['3d', 'designs'], 'faith' => ['integrity', 'values'], 'owner' => ['brian'],
];

function ask_terms(string $q): array {
    $q = mb_strtolower(str_replace(['-', "\u{2013}", "\u{2014}", "'", "\u{2019}"], [' ', ' ', ' ', '', ''], $q));
    $stop = array_flip(explode(' ', ASK_STOP));
    $out = [];
    // "how much is a kitchen remodel" is a cost question even without the word cost
    if (preg_match('/\bhow much\b|\bafford|\bexpensive\b|\bcheap/', $q)) foreach (['cost' => 1.0, 'price' => .5, 'budget' => .5] as $t => $w) $out[$t] = $w;
    foreach (preg_split('/[^a-z0-9]+/', $q, -1, PREG_SPLIT_NO_EMPTY) as $w) {
        if ((strlen($w) < 3 && $w !== '3d') || isset($stop[$w])) continue;
        if (strlen($w) > 4 && str_ends_with($w, 's') && !str_ends_with($w, 'ss')) $w = substr($w, 0, -1);
        $out[$w] = 1.0;
        foreach (ASK_SYN[$w] ?? [] as $s) $out[$s] = $out[$s] ?? 0.5;   // synonyms count half
    }
    return $out;
}

function ask_rank(array $rows, string $question, int $take = 7): array {
    $terms = ask_terms($question);
    if (!$rows || !$terms) return [];
    $N = count($rows);
    $low = []; $df = array_fill_keys(array_keys($terms), 0);
    foreach ($rows as $i => $r) {
        $low[$i] = [mb_strtolower($r['title']), mb_strtolower($r['h']), mb_strtolower($r['text'])];
        foreach ($terms as $t => $_) if (str_contains($low[$i][0] . ' ' . $low[$i][1] . ' ' . $low[$i][2], (string)$t)) $df[$t]++;
    }
    // a misspelled word no page uses ("finacing") is swapped for the closest word the site does use
    $fix = array_filter($terms, fn($w, $t) => $df[$t] === 0 && strlen((string)$t) >= 5, ARRAY_FILTER_USE_BOTH);
    if ($fix) {
        $vocab = [];
        foreach ($low as $l) foreach (preg_split('/[^a-z0-9]+/', implode(' ', $l), -1, PREG_SPLIT_NO_EMPTY) as $v) if (strlen($v) >= 4) $vocab[$v] = 1;
        foreach ($fix as $t => $w) {
            $best = null; $bd = strlen((string)$t) >= 7 ? 3 : 2;
            foreach ($vocab as $v => $_) {
                if (abs(strlen((string)$v) - strlen((string)$t)) > 2) continue;
                $d = levenshtein((string)$t, (string)$v);
                if ($d < $bd) { $bd = $d; $best = (string)$v; }
            }
            if ($best === null) continue;
            unset($terms[$t], $df[$t]);
            $terms[$best] = max($terms[$best] ?? 0, $w); $df[$best] = 0;
            foreach ($low as $l) if (str_contains(implode(' ', $l), $best)) $df[$best]++;
        }
    }
    $money = (bool)array_intersect_key($terms, ['cost' => 1, 'price' => 1, 'budget' => 1, 'pricing' => 1, 'expensive' => 1, 'afford' => 1]);
    $main = array_keys(array_filter($terms, fn($w) => $w >= 1.0));
    $scores = [];
    foreach ($rows as $i => $r) {
        [$tl, $hl, $tx] = $low[$i];
        $len = max(1, strlen($tx));
        $s = 0.0; $cov = 0;
        foreach ($terms as $t => $w) {
            $t = (string)$t;
            $idf = log(($N + 1) / ($df[$t] + 1));
            $c = min(6, substr_count($tx, $t));
            $s += $w * $idf * ((str_contains($hl, $t) ? 3 : 0) + (str_contains($tl, $t) ? 2 : 0) + $c / sqrt(max(1, $len / 600)));
        }
        if ($s <= 0) continue;
        // pages whose title or heading carries every main word of the question are the ones the question is about
        foreach ($main as $t) if (str_contains($tl . ' ' . $hl, (string)$t)) $cov++;
        if ($main) $s *= 1 + $cov / count($main);
        if (str_starts_with($r['url'], '/blog/')) $s *= 0.85;   // service and company pages first, blog posts as support
        if ($money && preg_match('/\$\s?\d/', $r['h'] . ' ' . $r['text'])) $s *= 1.6;   // cost questions: sections with real figures
        $scores[$i] = $s;
    }
    if (!$scores) return [];
    // rank pages by their three best sections, then take up to 4 sections from the best page and 2 from the next ones
    $byPage = [];
    foreach ($scores as $i => $s) $byPage[$rows[$i]['url']][$i] = $s;
    $pageScore = [];
    foreach ($byPage as $u => $list) { arsort($list); $byPage[$u] = $list; $pageScore[$u] = array_sum(array_slice($list, 0, 3)); }
    arsort($pageScore);
    $picked = [];
    $first = true;
    foreach ($pageScore as $u => $_) {
        foreach (array_slice(array_keys($byPage[$u]), 0, $first ? 4 : 2) as $i) {
            $picked[] = $rows[$i];
            if (count($picked) >= $take) return $picked;
        }
        $first = false;
    }
    return $picked;
}

/* ---------- the question ---------- */

/* Command line test: ASK_JSON='{"question":"..."}' SITE_ORIGIN=https://... GOOGLE_AI_KEY=... php ask.php */
$CLI = PHP_SAPI === 'cli';
if (!$CLI) ask_guard();
$in = json_decode($CLI ? (string)getenv('ASK_JSON') : (string)file_get_contents('php://input', false, null, 0, 4096), true) ?: [];
$question = trim(preg_replace('/\s+/u', ' ', (string)($in['question'] ?? '')));
if ($question === '') ask_out(['error' => 'Please enter a question.'], 400);
if (mb_strlen($question) > 500) $question = mb_substr($question, 0, 500);
$src = in_array($in['src'] ?? '', ['header', 'faq'], true) ? $in['src'] : 'header';

$key = (string)getenv('GOOGLE_AI_KEY');
if ($key === '') ask_out(['error' => 'The assistant is not connected yet.'], 503);
if (!$CLI) ask_throttle();

$t0 = microtime(true);
$origin = ask_origin();
$rows = ask_index($origin);
$sources = ask_rank($rows, $question);
$srcText = '';
foreach ($sources as $n => $s) {
    $srcText .= "\n[" . ($n + 1) . "] " . $s['title'] . ($s['h'] && $s['h'] !== $s['title'] ? ' > ' . $s['h'] : '') . "\nURL: " . $s['url'] . "\n" . $s['text'] . "\n";
}
if ($srcText === '') $srcText = "\n(no closely matching pages)\n";

// the live Google rating, from the review pill's own cache (google.php), when it is there
$reviewLine = '';
$gp = @json_decode((string)@file_get_contents('/tmp/google-place.json'), true);
if (is_array($gp) && !empty($gp['userRatingCount'])) {
    $reviewLine = '- Google reviews: rated ' . rtrim(rtrim(number_format((float)($gp['rating'] ?? 0), 1), '0'), '.') . ' out of 5 from ' . (int)$gp['userRatingCount']
        . ' Google reviews. This is the only review count or rating to give.';
}

/* Answer rules: written by iCreate from the client's "change this answer" notes, never by the client directly.
   /data/ask-rules.json = [{"about": "a topic, not the exact question", "answer": "Make the answer: ... Put /page in links."}] */
$rulesBlock = '';
$rules = @json_decode((string)@file_get_contents(ask_dir('ask') . '/../ask-rules.json'), true);
if (is_array($rules)) {
    foreach ($rules as $r) {
        $about = trim((string)($r['about'] ?? '')); $how = trim((string)($r['answer'] ?? ''));
        if ($about !== '' && $how !== '') $rulesBlock .= "- When the question is about {$about}: {$how}\n";
    }
    if ($rulesBlock !== '') $rulesBlock = "Answer rules from the company (follow these over the sources and the guidance below whenever a question is about the same thing, in any wording):\n" . $rulesBlock . "\n";
}

$systemPrompt = <<<EOT
You are the website assistant for DFC Home Improvement, a Class A licensed design-build firm led by owner Brian Stone. Answer homeowners' questions using ONLY the facts below and the sources from DFC's own website.

Always-true facts:
- Class A licensed contractor in Virginia and licensed in Washington DC. Bonded and insured. BBB Accredited Business with an A+ rating.
- Design-build: one team takes the project from the first conversation through 3D design and planning, permits, construction and the final walkthrough, so the homeowner is not coordinating designers, contractors and trades on their own.
- Serves Northern Virginia (including Fairfax, Vienna, McLean, Reston, Arlington, Alexandria and Falls Church), Washington DC, Fredericksburg, Stafford and the Richmond area.
- Services: kitchens, bathrooms, basements, attics and whole-home renovations; home additions, custom homes and new construction; roofing, siding, decks and patios, garages and foundations; and the systems behind the walls (plumbing, electrical, HVAC).
- Photoreal 3D design before construction, so homeowners see the finished space first.
- Work is backed by a one-year workmanship warranty.
- Getting started: a free consultation. Request it at /contact.html or call or text (703) 596-8375. DFC follows up on new requests within 24 hours. Email admin@dfchomeimprovement.com. Office: 3060 Williams Drive Suite 300, Fairfax, VA 22031.
- Financing through Express Financing Solutions: monthly payments, and checking your options is a soft credit check that does not affect your credit score.
- Free tools on the website (give their URL in "links" when a question is about them): AI Kitchen Inspiration, which shows a photo of your own kitchen remodeled (/ai-kitchen-inspiration.html); a remodel price range estimator (/estimate); 3D design examples (/portfolio-3d.html); the step by step process with real projects (/our-process.html).
{$reviewLine}

{$rulesBlock}Sources from DFC's website for this question:
{$srcText}
How to answer:
- "answer": 1 to 2 short sentences (about 30 words max) that directly answer the question. Lead with the actual answer, a number or a yes/no where possible. No greeting, no "great question".
- "details": 1 to 2 short sentences (about 35 words max) of the most useful supporting detail from the facts or sources. Leave it empty if the answer says enough. Do not repeat the answer and do not tell them to call or book: a consultation button sits under every answer already.
- "links": the URL of the 1 or 2 pages that best let the homeowner read more about this exact question. Copy URLs exactly from the sources list or the tools above. Prefer a specific service or company page over a blog post. Use an empty list if nothing fits.
- "suggestions": 2 to 3 natural follow-up questions in the homeowner's voice, under about 9 words each.
- Company facts (prices, timelines, policies, services, warranty, process, people) come only from the facts above and the sources. Never invent a price, timeline, policy, person, number or service.
- When the facts and sources do not cover a question, give the helpful general guidance an experienced design-build remodeler would give (what usually drives the answer, such as scope, size, materials or structure), framed as general guidance, and point them to the free consultation for their specific project. Never say you are not sure or that the website does not say.
- Speak as the company ("we", "our").
- Plain conversational text on one line: no markdown, no bullet points, no line breaks, no em dashes. Write number ranges with "to" (for example "8 to 10 weeks"). Write prices and numbers as figures ("$18,000 to $35,000"), never spelled out in words.
- Never state a number (reviews, ratings, projects, years, prices, percentages, team size) unless it is in the facts above or the sources.
- A one or two word message (like "basement" or "financing") is a topic: say briefly what we offer on it and link the most useful page.
- A greeting or small talk: one friendly sentence, then ask what they are thinking of remodeling. Leave "details" empty.
- If the question is not about home remodeling, building or DFC, gently steer back to their home project.
- Asked to compare us with another company: never criticize or rank anyone. Say homeowners should compare contractors on their process, licensing, warranty and reviews, then say what sets DFC apart and link /about.html.
- Read misspellings and shorthand for what they mean.
EOT;

$model = (string)(getenv('GOOGLE_TEXT_MODEL') ?: 'gemini-2.5-flash');
$payload = json_encode([
    'systemInstruction' => ['parts' => [['text' => $systemPrompt]]],
    'contents' => [['role' => 'user', 'parts' => [['text' => $question]]]],
    'generationConfig' => [
        'temperature' => 0.4,
        'maxOutputTokens' => 700,
        'thinkingConfig' => ['thinkingBudget' => 0],
        'responseMimeType' => 'application/json',
        'responseSchema' => [
            'type' => 'OBJECT',
            'properties' => [
                'answer' => ['type' => 'STRING'], 'details' => ['type' => 'STRING'],
                'links' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'suggestions' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
            ],
            'required' => ['answer', 'details', 'links', 'suggestions'],
        ],
    ],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

$ch = curl_init('https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 45,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-goog-api-key: ' . $key],
    CURLOPT_POSTFIELDS => $payload,
]);
$res = curl_exec($ch);
$http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);

/* One line per question, for "what people ask" (Smart Search: HOW-IT-WORKS.md, Logging). No IP: a salted daily
   visitor hash only. The command-line ask (our tests) never logs. */
function ask_log(string $q, string $status, array $reply, int $http, float $t0, string $src): void {
    if (PHP_SAPI === 'cli') return;
    $scrub = fn($t) => preg_replace(['/[^\s@]+@[^\s@]+/', '/\d{7,}/'], ['[email]', '[number]'], (string)$t);
    $row = ['t' => date('c'), 'src' => $src, 'q' => $scrub($q),
            'page' => (string)parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_PATH),
            'answer' => (string)($reply['answer'] ?? ''), 'details' => (string)($reply['details'] ?? ''),
            'links' => array_values(array_map(fn($l) => $l['url'] ?? '', (array)($reply['links'] ?? []))),
            'status' => $status, 'http' => $http, 'ms' => (int)round((microtime(true) - $t0) * 1000),
            'v' => substr(hash('sha256', date('Y-m-d') . '|' . ask_client_ip()), 0, 12)];
    @file_put_contents(ask_dir('ask-log') . '/' . date('Y-m') . '.jsonl', json_encode($row, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n", FILE_APPEND | LOCK_EX);
}

$data = is_string($res) ? json_decode($res, true) : null;
$raw = $data['candidates'][0]['content']['parts'][0]['text'] ?? null;
if (!$raw) {
    ask_log($question, 'error', [], $http, $t0, $src);
    ask_out(['error' => 'No answer returned.'], 502);
}
$parsed = json_decode(trim($raw), true);
if (!is_array($parsed) || empty($parsed['answer'])) {
    $plain = ['answer' => trim(preg_replace('/\s+/u', ' ', $raw)), 'details' => '', 'links' => [], 'suggestions' => []];
    ask_log($question, 'answered', $plain, $http, $t0, $src);
    ask_out($plain);
}

$clean = function ($s): string {
    $s = str_replace(["\u{2014}", "\u{2013}"], [', ', ' to '], (string)$s);
    $s = preg_replace('/(\d)\s*[\r\n]+\s*(\$?\d)/', '$1 to $2', $s);
    return trim(preg_replace('/\s+/u', ' ', $s));
};

/* Links: only pages that really exist on the site (or the fixed tools), titled from the site, max 2. */
$titles = [];
foreach ($rows as $r) $titles[$r['url']] = $titles[$r['url']] ?? $r['title'];
$titles += ['/contact.html' => 'Contact', '/ai-kitchen-inspiration.html' => 'AI Kitchen Inspiration', '/estimate' => 'Remodel price range estimator',
            '/portfolio-3d.html' => '3D Designs', '/our-process.html' => 'Our Process', '/about.html' => 'About Us'];
$norm = function (string $u) use ($titles): ?string {
    $p = (string)(parse_url(trim($u), PHP_URL_PATH) ?? '');
    if ($p === '') return null;
    if ($p[0] !== '/') $p = '/' . $p;
    foreach ([$p, rtrim($p, '/'), rtrim($p, '/') . '/', preg_replace('/\.html$/', '', $p), rtrim($p, '/') . '.html'] as $c) if (isset($titles[$c])) return $c;
    return null;
};
$links = [];
foreach ((array)($parsed['links'] ?? []) as $u) {
    $p = $norm((string)$u);
    if ($p !== null && !isset($links[$p])) $links[$p] = ['title' => $titles[$p], 'url' => $p];
    if (count($links) >= 2) break;
}
$suggestions = [];
foreach ((array)($parsed['suggestions'] ?? []) as $s) { $s = $clean($s); if ($s !== '') $suggestions[] = $s; }

$out = [
    'answer' => $clean($parsed['answer']),
    'details' => $clean($parsed['details'] ?? ''),
    'links' => array_values($links),
    'suggestions' => array_slice($suggestions, 0, 3),
];
ask_log($question, 'answered', $out, $http, $t0, $src);
ask_out($out);
