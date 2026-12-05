<?php
/* Page shell for every tab: the spec's rail, top bar, status chip and footer (markup and class
   names exactly as the Dashboard 3.0 example pages, so dash.css styles it unchanged). */
declare(strict_types=1);

const THEME = ":root{--ics-brand:#1a6fa0;--ics-brand-2:#c9a84c;--ics-ink:#14181f;--ics-canvas:#f5f6f8;--ics-surface:#ffffff;--ics-rail:#0a1628;--ics-brand-fill:#1a6fa0;--ics-brand-strong:#165d86;--ics-brand-text:#1a6fa0;--ics-brand-lift:#1a6fa0;--ics-brand-soft:#e8f1f6;--ics-brand-line:#b1cedf;--ics-brand-ink:#ffffff;--ics-brand-2-ink:#14181f;--ics-brand-2-soft:#f9f5ea;--ics-ink-2:#64676b;--ics-ink-3:#727375;--ics-line:#e3e3e4;--ics-line-2:#cbccce;--ics-canvas-2:#ecedef;--ics-rail-ink:#e2e3e5;--ics-rail-ink-dim:#91969e;--ics-rail-hover:#202b3b;--ics-rail-line:#2c3746;--ics-rail-active:#1a6fa0;--ics-rail-active-ink:#ffffff;--ics-font:'Hanken Grotesk',system-ui,-apple-system,'Segoe UI',sans-serif;}";

function asset(string $path): string { return DASH_BASE . '/assets/' . $path . '?v=' . substr(md5((string)@filemtime(__DIR__ . '/assets/' . $path)), 0, 8); }

function head_tags(string $title, string $css): string {
    return '<!DOCTYPE html><html lang="en"><head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title>' . h($title) . '</title>
<meta name="robots" content="noindex,nofollow">
<meta name="theme-color" content="#0a1628">
<link rel="icon" type="image/png" sizes="32x32" href="' . asset('brand/favicon-32.png') . '">
<link rel="icon" href="' . asset('brand/favicon.ico') . '">
<link rel="apple-touch-icon" href="' . asset('brand/apple-touch-icon.png') . '">
<link rel="manifest" href="' . DASH_BASE . '/manifest.webmanifest">
<meta name="apple-mobile-web-app-capable" content="yes"><meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="DFC Dashboard">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Hanken+Grotesk:wght@400;500;600;700;800&amp;display=swap"><link rel="stylesheet" href="' . asset($css) . '">
<style id="ics-theme">' . THEME . '</style>';
}

function by_icreate(string $variant): string {
    return '<a class="ics-by" href="https://icreateyoursite.com" target="_blank" rel="noopener" title="Website by iCreate Your Site"><span class="ics-by__label">Powered by</span><img src="'
        . asset('icreate-' . $variant . '.png') . '" alt="iCreate Your Site" width="420" height="60"></a>';
}

function status_rows_html(array $st): string {
    $out = '';
    foreach ($st['rows'] as $r) {
        $ok = $r['state'] === 'ok';
        $col = $r['state'] === 'down' ? 'var(--ics-danger)' : 'var(--ics-warn)';
        $ico = $ok ? icon('check', 15, 2.4) : str_replace('<svg class="ics-i"', '<svg class="ics-i" style="color:inherit"', icon('alert', 15, 2));
        $out .= '<li><b>' . h($r['name']) . '</b><span class="ics-statuslist__val"' . ($ok ? '' : ' style="color:' . $col . '"') . '>' . $ico . h($r['text']) . '</span></li>';
    }
    $out .= '<li class="is-info"><b>Last Login</b><span class="ics-statuslist__val">' . h($st['last_login']) . '</span></li>';
    return $out;
}

function render_page(array $u, string $tab, string $title, string $body, string $extraHead = ''): void {
    $counts = badge_counts();
    $st = status_get($u, false);
    $nav = '';
    foreach (TABS as $key => [$label, $ico, $slug]) {
        if (!can($u, $key)) continue;
        $n = $counts[$key] ?? 0;
        $nav .= '<a class="ics-nav__item" href="' . DASH_BASE . '/' . $slug . '" data-p="' . $key . '"' . ($key === $tab ? ' aria-current="page"' : '') . '>'
            . icon($ico) . '<span class="ics-nav__label">' . h($label) . '</span>'
            . '<span class="ics-nav__badge" data-badge="' . $key . '"' . ($n > 0 ? '' : ' hidden') . '>' . ($n > 0 ? $n : '') . '</span></a>';
    }
    $pulse = h($st['state']);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Frame-Options: SAMEORIGIN');
    header("Referrer-Policy: same-origin");
    echo head_tags($title . ' — ' . SITE_NAME, 'dash.css') . $extraHead . '
<script>window.DASH={base:' . json_encode(DASH_BASE) . ',csrf:' . json_encode(csrf()) . ',tab:' . json_encode($tab) . ',statusStale:' . ($st['stale'] ? 'true' : 'false') . '};</script>
<script src="' . asset('dash.js') . '" defer></script>
</head>
<body>
<div class="ics-app">
  <aside class="ics-rail" id="ics-rail">
    <a class="ics-rail__logo" href="' . SITE_URL . '" target="_blank" rel="noopener">
      <span class="ics-rail__mark" style="background:#ffffff"><img src="' . asset('brand/logo.png') . '" alt="' . SITE_NAME . '"></span>
      <span class="ics-wordmark" style="white-space:normal">' . SITE_NAME . '</span>
    </a>
    <nav class="ics-nav" aria-label="Dashboard sections">' . $nav . '</nav>
    <div class="ics-rail__foot">
      <a class="ics-viewsite" href="' . SITE_URL . '" target="_blank" rel="noopener">' . icon('globe') . '<span>View site</span>' . icon('external', 13) . '</a>
      ' . by_icreate('light') . '
    </div>
  </aside>
  <div class="ics-backdrop" id="ics-backdrop" hidden></div>
  <div class="ics-main">
    <header class="ics-topbar">
      <button class="ics-burger" id="ics-burger" aria-label="Open menu" aria-expanded="false" aria-controls="ics-rail">' . icon('menu', 22) . '</button>
      <h1 class="ics-topbar__title" id="ics-title">' . h($title) . '</h1>
      <div class="ics-statuswrap" id="ics-statuswrap">
        <button class="ics-status" id="ics-status" type="button" aria-expanded="false" aria-controls="ics-statuscard">
          <span class="ics-status__pulse" data-state="' . $pulse . '" aria-hidden="true"></span>
          <span class="ics-status__text">Status</span>
        </button>
        <div class="ics-statuscard" id="ics-statuscard" role="dialog" aria-label="System status">
          <div class="ics-statuscard__head">
            <span class="ics-status__pulse" data-state="' . $pulse . '" aria-hidden="true"></span>
            <div><strong id="ics-status-title">' . h($st['title']) . '</strong><p id="ics-status-sub">' . h($st['sub']) . '</p></div>
          </div>
          <ul class="ics-statuslist" id="ics-status-rows">' . status_rows_html($st) . '</ul>
          <div class="ics-statuscard__foot"><a href="' . DASH_BASE . '/support">Report an issue</a><span>iCreate Your Site Systems</span></div>
        </div>
      </div>
    </header>
    <main class="ics-view" id="ics-view">
' . $body . '
    </main>
    <footer class="ics-foot">' . by_icreate('dark') . '</footer>
  </div>
</div>
<div class="ics-toast" id="ics-toast" role="status" aria-live="polite"></div>
</body></html>';
}

function head_block(string $h2, string $p, string $tools = ''): string {
    return '<div class="ics-head"><div class="ics-head__text"><h2>' . h($h2) . '</h2><p>' . h($p) . '</p></div>'
        . ($tools !== '' ? '<div class="ics-head__tools">' . $tools . '</div>' : '') . '</div>';
}
