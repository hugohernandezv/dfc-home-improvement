<?php
/* BUILD the monthly report (the last day of the month, 6:00 New York time, started by /dash/cron.php). Gathers the
   month, writes the summary at the top (Gemini, checked, or the code line), fills the template, makes the PDF and
   stores both, so the report is in the dashboard's Reports tab from today. The email goes out on the 2nd (send.php)
   with this same PDF. A report that has been sent is locked and never rebuilt.

   Test switches:  --dry (nothing stored; prints the numbers)   --out=DIR (with --dry: also write the HTML and PDF there)
                   --month=2026-11 (build a past month) */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/lib.php';

$o = rp_args($argv);
$month = $o['month'];
if ($month === '') {
    $now = new DateTime('now', new DateTimeZone(RP_TZ));
    if ((clone $now)->modify('+1 day')->format('j') !== '1') { rp_say('Not the last day of the month: nothing to build.'); exit(0); }
    $month = $now->format('Y-m');
}

try {
    $st = db()->prepare('SELECT * FROM reports WHERE month=?'); $st->execute([$month]);
    $row = $st->fetch();
    if ($row && $row['sent_at']) throw new Exception("$month was sent on {$row['sent_at']} and is locked. Nothing rebuilt.");

    $w = rp_window($month);
    rp_say("Building {$w['label']} ({$w['start']} to {$w['end']})");
    $warn = [];
    $g = rp_gather_ga($w);
    $google = rp_gather_google($w);
    if (!$google) $warn[] = 'Found on Google card left out';
    $forms = rp_gather_forms($w);
    $smart = rp_gather_smart($w, $g['titles']);
    $care = rp_gather_care($w);
    if (!$care) $warn[] = 'care card left out: MONITOR_SITE / MONITOR_SECRET not set (register DFC in iCreate Monitoring)';
    $fixes = rp_gather_fixes($w);
    $r = rp_render($w, $g, $google, $forms, $smart, $care, $fixes);
    $pdf = rp_pdf($r['html']);

    rp_say("Visitors {$g['visitors']}, views {$g['views']}, forms $forms, call taps {$g['events']['phone_call_click']}, text taps {$g['events']['text_click']}"
        . ', Google ' . ($google ? "{$google['impr']} impr / {$google['clicks']} clicks / " . count($google['terms']) . ' terms' : 'left out')
        . ', smart search ' . ($smart === null ? 'none' : "{$smart['questions']} questions by {$smart['people']}")
        . ', care ' . ($care ? "{$care['checks']} checks / {$care['good']} good" : 'off')
        . ', fixes ' . ($fixes === null ? 'no site log' : $fixes));
    if ($smart && $smart['asked']) rp_say('Questions shown (' . ($smart['picked_by_file'] ? 'from the picks file' : 'auto-picked, CHECK THEM') . '): ' . implode(' | ', $smart['asked']));
    rp_say('Summary (' . $r['summary']['source'] . '): ' . $r['summary']['text']);
    if ($r['summary']['why'] !== '') rp_say(($r['summary']['source'] === 'ai' ? 'Summary note: ' : 'Summary fell back: ') . $r['summary']['why']);
    rp_say('PDF ' . rp_size(strlen($pdf)));

    $slug = rp_month_slug($month);
    if ($o['dry']) {
        if ($o['out'] !== '') {
            $d = rtrim($o['out'], '/');
            file_put_contents("$d/$slug.html", $r['html']);
            file_put_contents("$d/$slug.pdf", $pdf);
            rp_say("Dry run: written to $d");
        } else rp_say('Dry run: nothing stored.');
        foreach ($warn as $x) rp_say('WARNING: ' . $x);
        exit(0);
    }

    $dir = dash_dir('reports');
    foreach (['html' => $r['html'], 'pdf' => $pdf, 'json' => json_encode(['subject' => $r['subject'], 'summary' => $r['summary'], 'built' => now()], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)] as $ext => $data) {
        file_put_contents("$dir/$slug.$ext.tmp", $data); rename("$dir/$slug.$ext.tmp", "$dir/$slug.$ext"); @chmod("$dir/$slug.$ext", 0600);
    }
    db()->prepare('INSERT INTO reports(month,html_file,pdf_file,size,built_at) VALUES(?,?,?,?,?)
        ON CONFLICT(month) DO UPDATE SET html_file=excluded.html_file, pdf_file=excluded.pdf_file, size=excluded.size, built_at=excluded.built_at')
        ->execute([$month, "$slug.html", "$slug.pdf", strlen($pdf), now()]);
    foreach ($warn as $x) rp_say('WARNING: ' . $x);
    rp_say("Stored $slug.pdf. It is in the Reports tab now; the email goes out on the 2nd.");
    exit(0);
} catch (Throwable $e) {
    rp_say('FAILED: ' . $e->getMessage());
    exit(1);
}
