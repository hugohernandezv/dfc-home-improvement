<?php
/* SEND the monthly report (the 2nd at 9:00 New York time, started by /dash/cron.php). Mails the report that is
   ALREADY stored, with its stored PDF, through DFC's own Resend key: one email per person on "Who gets the report"
   (the Reports tab). Rebuilds nothing. Once everyone has it the month is locked, and the oldest report beyond twelve
   is deleted (row and files).

   Test switches:  --dry (prints who would get it)   --to=me@x.com (only that address; nothing is locked; never a client)
                   --month=2026-11 (another month than last month) */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/lib.php';

$o = rp_args($argv);
$month = $o['month'] !== '' ? $o['month'] : (new DateTime('first day of last month', new DateTimeZone(RP_TZ)))->format('Y-m');
$test = $o['to'] !== '';

try {
    $st = db()->prepare('SELECT * FROM reports WHERE month=?'); $st->execute([$month]);
    $rep = $st->fetch();
    if (!$rep) throw new Exception("No report was built for $month.");
    if ($rep['sent_at'] && !$test) { rp_say("$month already went out on {$rep['sent_at']}."); exit(0); }

    $dir = dash_dir('reports');
    $html = @file_get_contents("$dir/" . basename((string)$rep['html_file']));
    $pdf = @file_get_contents("$dir/" . basename((string)$rep['pdf_file']));
    if (!$html || !$pdf) throw new Exception("The stored files for $month are missing.");
    if (preg_match('/\{\{[A-Z_]+\}\}/', $html)) throw new Exception("The stored report for $month has an unfilled slot. Rebuild it.");
    $meta = json_decode((string)@file_get_contents("$dir/" . rp_month_slug($month) . '.json'), true) ?: [];
    $subject = (string)($meta['subject'] ?? (SITE_NAME . ': your website in ' . rp_month_label($month)));

    $key = (string)getenv('RESEND_KEY');
    if ($key === '' && !$o['dry']) throw new Exception('No RESEND_KEY. Nothing sent.');

    $list = $test ? [$o['to']] : array_column(report_recipients(), 'email');
    if (!$list) throw new Exception('Nobody is on the list.');
    $done = [];
    if (!$test) {
        $q = db()->prepare("SELECT lower(email) FROM report_sends WHERE month=? AND status='sent'"); $q->execute([$month]);
        $done = array_flip($q->fetchAll(PDO::FETCH_COLUMN));
    }
    $attach = SITE_NAME . ' - ' . rp_month_label($month) . ' report.pdf';
    $ok = 0; $bad = 0;
    foreach ($list as $email) {
        if (isset($done[strtolower($email)])) { rp_say("$email already has it"); continue; }
        if ($o['dry']) { rp_say("Would send to $email"); continue; }
        $ch = curl_init('https://api.resend.com/emails');
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $key, 'Content-Type: application/json',
                'Idempotency-Key: dfc-report-' . $month . '-' . md5(strtolower($email) . ($test ? '-test-' . time() : ''))],
            CURLOPT_POSTFIELDS => json_encode(['from' => RP_FROM, 'to' => [$email], 'reply_to' => SUPPORT_TO, 'subject' => $subject, 'html' => $html,
                'attachments' => [['filename' => $attach, 'content' => base64_encode($pdf)]]], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]);
        $resp = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $id = (string)(json_decode((string)$resp, true)['id'] ?? '');
        $good = $code >= 200 && $code < 300 && $id !== '';
        db()->prepare('INSERT INTO report_sends(month,email,at,provider_id,status,error) VALUES(?,?,?,?,?,?)')
            ->execute([$month, $email, now(), $id, $good ? ($test ? 'test' : 'sent') : 'failed', $good ? null : "HTTP $code " . mb_substr((string)$resp, 0, 200)]);
        rp_say("$email: " . ($good ? "sent ($id)" : "FAILED HTTP $code " . mb_substr((string)$resp, 0, 200)));
        $good ? $ok++ : $bad++;
    }
    if ($o['dry']) exit(0);

    // locked only once everyone has it; after a failure a rerun sends to the rest only
    if (!$test && $bad === 0 && ($ok > 0 || $done)) {
        db()->prepare('UPDATE reports SET sent_at=?, locked=1 WHERE month=? AND sent_at IS NULL')->execute([now(), $month]);
        $old = db()->query('SELECT * FROM reports WHERE sent_at IS NOT NULL ORDER BY month DESC LIMIT -1 OFFSET 12')->fetchAll();
        foreach ($old as $x) {
            foreach ([$x['html_file'], $x['pdf_file'], rp_month_slug($x['month']) . '.json'] as $f) if ($f) @unlink("$dir/" . basename((string)$f));
            db()->prepare('DELETE FROM reports WHERE id=?')->execute([$x['id']]);
            rp_say("Dropped {$x['month']} (rolling twelve)");
        }
    }
    $res = "sent $month: $ok ok, $bad failed" . ($test ? ' (test, nothing locked)' : '');
    rp_say($res . ($ok ? '. Check Resend shows them delivered: a 200 is not delivery.' : ''));
    exit($bad ? 1 : 0);
} catch (Throwable $e) {
    rp_say('FAILED: ' . $e->getMessage());
    exit(1);
}
