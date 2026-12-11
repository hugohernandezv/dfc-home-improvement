#!/usr/bin/env python3
"""Generate the DFC Home Improvement static site (v2)."""
import json, os, html

ROOT = "/Users/hugohernandez/Documentos/DFC/website/dfc-site"
M = {x["slug"]: x for x in json.load(open(os.path.join(ROOT, "manifest.json")))}

PHONE_DISP = "(703) 596-8375"
PHONE_TEL  = "+17035968375"
EMAIL      = "admin@dfchomeimprovement.com"
# Jobber public work-request form ("Request Evaluation" CTA)
JOBBER_FORM = "https://clienthub.getjobber.com/client_hubs/2fd5e64e-6cab-4257-bd4e-f0e85b523082/public/work_request/new"
# Employee portal is served through the marketing site's /employee reverse proxy.
EMPLOYEE_PORTAL = "/employee/"
# Jobber work-request form embedded inline on the contact page
JOBBER_EMBED = """<div id="2fd5e64e-6cab-4257-bd4e-f0e85b523082-2323534"></div>
<link rel="stylesheet" href="https://d3ey4dbjkt2f6s.cloudfront.net/assets/external/work_request_embed.css" media="screen" />
<script src="https://d3ey4dbjkt2f6s.cloudfront.net/assets/static_link/work_request_embed_snippet.js" clienthub_id="2fd5e64e-6cab-4257-bd4e-f0e85b523082-2323534" form_url="https://clienthub.getjobber.com/client_hubs/2fd5e64e-6cab-4257-bd4e-f0e85b523082/public/work_request/embedded_work_request_form?form_id=2323534"></script>"""
# Google Business Profile rating. These are the numbers baked into the page;
# the homepage pill refreshes them live from /api/google-rating (dfc-api).
# Customer financing application (Express Financing Solutions), from Brian 2026-10-20
FINANCING_URL = "https://express-fin.com/application-form/?recordId=001UR00000uUkhtYAC"
GOOGLE_RATING  = "4.8"
GOOGLE_REVIEWS = "63"
GOOGLE_MAPS_URL = "https://maps.app.goo.gl/AUjVDsK2nXdHqPy68"
# Homepage reviews strip: hand-picked 5-star Google reviews (short excerpts,
# reviewer's words verbatim). Picked 2026-10-09 from the Google listing.
GOOGLE_REVIEWS_PICKS = [
    ("Emily Loving", "1908 farmhouse restoration",
     "To most it looked like a tear down job, but Brian came out and said he could fix it. They did unbelievable work."),
    ("Sandra Perroni", "Master bathroom remodel",
     "Brian and his team were professional, respectful and very friendly."),
    ("Shelton L", "Bathroom remodel",
     "Their pricing was fair and transparent, with no surprises along the way."),
    ("bluechap42", "Accessible bathroom &amp; bedroom",
     "Using photos we provided for inspiration, DFC expertly brought our vision to life."),
    ("Lydelle Jackson", "Whole-house renovation",
     "We spent over $170k with DFC and don't regret it one bit. I trust them 100%."),
    ("Vincent Jacobucci", "Garage to in-law suite",
     "They took care of all the city permits and inspections, which made the process simple from my perspective."),
    ("Chris Kemp", "Whole-home renovation",
     "The project was completed on schedule and budget and the quality of the work was very good."),
    ("Danny Baiden", "Major renovation",
     "They provided digital renderings that were accurate down to the drawer pulls."),
]
GOOGLE_G = ('<svg class="rr-g" viewBox="0 0 48 48" aria-hidden="true">'
            '<path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.2-.1-2.3-.4-3.5z"/>'
            '<path fill="#FF3D00" d="M6.3 14.7l6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/>'
            '<path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-7.9l-6.5 5C9.5 39.6 16.2 44 24 44z"/>'
            '<path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.2-.1-2.3-.4-3.5z"/></svg>')

def review_strip():
    cards = "".join(
        f"""<a class="rr-card" href="{GOOGLE_MAPS_URL}" target="_blank" rel="noopener">
          <span class="rr-head"><span class="rr-avatar" aria-hidden="true">{name[0].upper()}</span>
            <span class="rr-who"><span class="rr-name">{name}</span><span class="rr-proj">{proj}</span></span>{GOOGLE_G}</span>
          <span class="rr-stars" aria-label="5 out of 5 stars">★★★★★</span>
          <span class="rr-text">“{quote}”</span>
        </a>""" for name, proj, quote in GOOGLE_REVIEWS_PICKS)
    # two identical sets so the CSS loop is seamless; the copy is hidden from screen readers
    return (f'<div class="rr-set">{cards}</div>'
            f'<div class="rr-set" aria-hidden="true" inert>{cards}</div>')
AREAS = ["Northern Virginia", "Fairfax", "Arlington", "Alexandria", "Falls Church",
         "Vienna", "McLean", "Richmond", "Washington DC"]
# Local-SEO service area (Reinstate Labs homepage handoff, 2026-08)
NOVA_LOCATIONS = ["Fairfax", "Fairfax Station", "Vienna", "Oakton", "McLean", "Arlington",
                  "Alexandria", "Falls Church", "Annandale", "Burke", "Springfield",
                  "Centreville", "Chantilly", "Herndon", "Reston"]
SCHEMA_AREAS = ["Northern Virginia"] + NOVA_LOCATIONS + ["Washington DC", "Fredericksburg",
                                                          "Stafford", "Richmond"]
ADDR_STREET   = "3060 Williams Drive Suite 300"
ADDR_LOCALITY = "Fairfax"
ADDR_REGION   = "VA"
ADDR_ZIP      = "22031"
MAP_SRC = ("https://www.openstreetmap.org/export/embed.html?"
           "bbox=-77.62%2C38.62%2C-76.86%2C39.08&amp;layer=mapnik&amp;marker=38.8462%2C-77.3064")
# Google Business Profile embed (iframe src provided by Reinstate Labs 2026-08-25;
# points at the actual DFC GBP listing, not a plain address pin)
GBP_MAP_SRC = ("https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d397841.8167024655"
               "!2d-77.21790544999999!3d38.82927295!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1"
               "!3m3!1m2!1s0x846a25461367bc67%3A0x736db6227d20323!2sDFC%20Home%20Improvement"
               "!5e0!3m2!1sen!2s!4v1787672110932!5m2!1sen!2s")

ARROW = ('<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" '
         'stroke-linecap="round" stroke-linejoin="round"><path d="M4 12h15M13 6l6 6-6 6"/></svg>')
ZOOM = ('<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" '
        'stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/>'
        '<path d="M21 21l-4.3-4.3M11 8v6M8 11h6"/></svg>')

# Social profiles
IG_URL = "https://www.instagram.com/dfchomeimprovement/"
FB_URL = "https://www.facebook.com/DFCHome"
IG_ICON = ('<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" '
           'stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="2" width="20" height="20" rx="5.5"/>'
           '<circle cx="12" cy="12" r="4.3"/><circle cx="17.5" cy="6.5" r="1.2" fill="currentColor" stroke="none"/></svg>')
FB_ICON = ('<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" '
           'stroke-linecap="round" stroke-linejoin="round"><path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"/></svg>')

def img(s): return M[s]["src"]
def thumb(s): return M[s]["thumb"]

# Google tag (gtag.js) — Google Ads / Analytics
# Cache-busting version for styles.css / *.js links. Bump on any CSS or JS change,
# or browsers keep serving their cached copy (Caddy sends no Cache-Control).
ASSET_VER = "20261205h"

GTAG = """<!-- Google tag (gtag.js) -->
<script async src="https://www.googletagmanager.com/gtag/js?id=G-QRMHK61G1N"></script>
<script>
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag('js', new Date());

  gtag('config', 'G-QRMHK61G1N');
</script>"""

META_PIXEL = """<!-- Meta Pixel Code -->
<script>
!function(f,b,e,v,n,t,s)
{if(f.fbq)return;n=f.fbq=function(){n.callMethod?
n.callMethod.apply(n,arguments):n.queue.push(arguments)};
if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';
n.queue=[];t=b.createElement(e);t.async=!0;
t.src=v;s=b.getElementsByTagName(e)[0];
s.parentNode.insertBefore(t,s)}(window, document,'script',
'https://connect.facebook.net/en_US/fbevents.js');
fbq('init', '1029300153267702');
fbq('track', 'PageView');
</script>
<noscript><img height="1" width="1" style="display:none"
src="https://www.facebook.com/tr?id=1029300153267702&ev=PageView&noscript=1"/></noscript>
<!-- End Meta Pixel Code -->"""

# ---------------------------------------------------------------- HEAD
# Link previews (texts, email, Facebook): absolute image URL, 1200x630. The homepage card leads
# with design-build and custom homes (Brian, 2026-12-10). New filename whenever the image changes.
OG_IMAGE = "https://www.dfchomeimprovement.com/assets/img/og-dfc-design-build-v2.jpg"
OG_HOME_TITLE = "DFC Home Improvement | Design-Build Contractor for Custom Homes"
OG_HOME_DESC = ("Class A licensed design-build contractor for custom homes, additions and whole-home "
                "renovations across Northern Virginia, Richmond and Washington DC.")


def head(title, desc, page):
    jsonld = {
        "@context": "https://schema.org", "@type": "HomeAndConstructionBusiness",
        "name": "DFC Home Improvement",
        "image": "https://www.dfchomeimprovement.com/assets/img/kitchen-thomas-jefferson.jpg",
        "url": "https://www.dfchomeimprovement.com/", "telephone": PHONE_TEL, "priceRange": "$$$",
        "slogan": "Your home should feel like a vacation.",
        "description": ("Class A licensed design-build general contractor for custom homes, new "
                        "construction, additions and whole-home renovations across Northern Virginia, "
                        "Richmond and Washington DC."),
        "address": {"@type": "PostalAddress", "streetAddress": ADDR_STREET,
                    "addressLocality": ADDR_LOCALITY, "addressRegion": ADDR_REGION,
                    "postalCode": ADDR_ZIP, "addressCountry": "US"},
        "sameAs": [IG_URL, FB_URL],
        "areaServed": SCHEMA_AREAS,
        "aggregateRating": {"@type": "AggregateRating", "ratingValue": GOOGLE_RATING, "reviewCount": GOOGLE_REVIEWS},
    }
    og_url = '\n<meta property="og:url" content="https://www.dfchomeimprovement.com/">' if page == "home" else ""
    return f"""<!doctype html>
<html lang="en">
<head>
{GTAG}
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<script>document.documentElement.classList.add('js');</script>
<title>{html.escape(title)}</title>
<meta name="description" content="{html.escape(desc)}">
<meta property="og:site_name" content="DFC Home Improvement">
<meta property="og:title" content="{html.escape(OG_HOME_TITLE if page == 'home' else title)}">
<meta property="og:description" content="{html.escape(OG_HOME_DESC if page == 'home' else desc)}">
<meta property="og:type" content="website">{og_url}
<meta property="og:image" content="{OG_IMAGE}">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="DFC Home Improvement: custom homes, additions and whole-home renovations">
<meta name="twitter:card" content="summary_large_image">
<meta name="theme-color" content="#313d2c">
<link rel="icon" type="image/png" sizes="32x32" href="assets/logo/favicon-32.png">
<link rel="icon" type="image/png" sizes="64x64" href="assets/logo/favicon-64.png">
<link rel="apple-touch-icon" href="assets/logo/favicon-180.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Urbanist:ital,wght@0,400;0,500;0,600;0,700;1,500&family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/styles.css?v={ASSET_VER}">
<script type="application/ld+json">{json.dumps(jsonld)}</script>
{META_PIXEL}
</head>
<body data-page="{page}">"""

# ---------------------------------------------------------------- TOOLS MENU
# The "Tools" dropdown in the desktop nav. Opens on hover and on keyboard /
# tap focus (:focus-within), closed by default. The mobile menu lists the
# tools as plain links instead. `prefix` is "/" for pages outside the root.
AI_TOOL_PAGE = "ai-kitchen-inspiration.html"
def tools_menu(prefix="", current=False):
    cur = ' current' if current else ''
    return f"""<div class="nav-drop{cur}">
        <button class="nav-drop-btn" type="button" aria-haspopup="true">Tools <i class="nav-caret" aria-hidden="true"></i></button>
        <div class="nav-drop-menu nav-drop-menu--feature">
          <a class="nav-feature" href="{prefix}{AI_TOOL_PAGE}">
            <span class="nf-ba">
              <span class="nf-img"><img src="{prefix}assets/img/ai-example-before.jpg" alt="A dated kitchen before" width="560" height="419" decoding="async"><i>Before</i></span>
              <span class="nf-img"><img src="{prefix}assets/img/ai-example-after.jpg" alt="The same kitchen remodeled by the AI tool" width="560" height="419" decoding="async"><i>After</i></span>
              <span class="nf-arrow" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12h15M13 6l6 6-6 6"/></svg></span>
            </span>
            <span class="nf-body">
              <span class="nf-eyebrow">Free design tool</span>
              <span class="nf-title">AI Kitchen Inspiration</span>
              <span class="nf-desc">Upload a photo of your kitchen, pick your finishes and see it remodeled in seconds.</span>
              <span class="nf-cta">Try it free <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12h15M13 6l6 6-6 6"/></svg></span>
            </span>
          </a>
        </div>
      </div>"""

# ---------------------------------------------------------------- ABOUT MENU
# The "About" dropdown in the desktop nav: Our Process, Service Areas and the
# blog as a short list. Same open/close behaviour as Tools (hover or focus,
# closed by default). The mobile menu lists these as plain links instead.
ABOUT_KEYS = ("about", "process", "areas", "blog")
def about_menu(prefix="", current=""):
    cur = ' current' if current in ABOUT_KEYS else ''
    def item(href, label, key):
        cls = ' class="current"' if key == current else ''
        return f'<a href="{prefix}{href}"{cls}>{label}</a>'
    return f"""<div class="nav-drop{cur}">
        <button class="nav-drop-btn" type="button" aria-haspopup="true">About <i class="nav-caret" aria-hidden="true"></i></button>
        <div class="nav-drop-menu nav-drop-menu--list">
          {item("about.html", "About Us", "about")}
          {item("our-process.html", "Our Process", "process")}
          {item("index.html#areas", "Service Areas", "areas")}
          {item("blog/", "Blog", "blog")}
        </div>
      </div>"""

# ---------------------------------------------------------------- AI SEARCH (header)
# Smart Search: a search-field pill between the menu and the buttons, and an icon in the compact header.
# Both open the panel built by assets/js/ai-search.js (answers from /api/ask).
AI_NAV_BTN = '<button class="ai-nav-btn" type="button" data-ai-open aria-label="Ask our AI a question about your project"><span class="ai-nav-ic" aria-hidden="true"></span><span class="ai-nav-lbl"><span class="lbl-long">Click here to ask anything.</span><span class="lbl-short">Ask anything</span></span></button>'
AI_QUICK = '<button class="ai-quick" type="button" data-ai-open aria-label="Ask our AI a question about your project"><span class="ai-nav-ic" aria-hidden="true"></span></button>'

# ---------------------------------------------------------------- HEADER
def header(current):
    def link(href, label, key):
        cls = ' class="current"' if key == current else ''
        return f'<a href="{href}"{cls}>{label}</a>'
    nav = "\n      ".join([
        link("new-construction.html", "New Construction", "new"),
        link("renovations.html", "Renovations", "ren"),
        link("portfolio.html", "Portfolio", "portfolio"),
        about_menu("", current),
        tools_menu("" , current == "tools"),
        link("contact.html", "Contact", "contact"),
    ])
    m_nav = "\n        ".join([
        '<a href="index.html">Home</a>',
        '<a href="new-construction.html">New Construction</a>',
        '<a href="renovations.html">Renovations</a>',
        '<a href="portfolio.html">Portfolio</a>',
        '<a href="about.html">About Us</a>',
        '<a href="our-process.html">Our Process</a>',
        '<a href="index.html#areas">Service Areas</a>',
        '<a href="blog/">Blog</a>',
        f'<a href="{AI_TOOL_PAGE}">AI Kitchen Inspiration</a>',
        '<a href="contact.html">Contact</a>',
    ])
    return f"""
<header class="site-header" id="siteHeader">
  <a class="brand" href="index.html" aria-label="DFC Home Improvement — home">
    <img class="mark-white" src="assets/logo/dfc-mark-white.png" alt="DFC Home Improvement">
    <img class="mark-black" src="assets/logo/dfc-mark-black.png" alt="" aria-hidden="true">
  </a>
  <nav class="nav" aria-label="Primary">
      {nav}
  </nav>
  {AI_NAV_BTN}
  <div class="header-right">
    <a class="header-phone" href="tel:{PHONE_TEL}">{PHONE_DISP}</a>
    <span class="header-fin"><a href="{FINANCING_URL}" target="_blank" rel="noopener" aria-describedby="finTip">Financing Available</a><span class="header-fin-tip" id="finTip" role="tooltip"><strong>Soft credit check</strong>It will not affect your credit score.</span></span>
    <a class="btn header-cta" href="{JOBBER_FORM}" target="_blank" rel="noopener">Free Consultation</a>
    {AI_QUICK}
    <a class="header-quick" href="tel:{PHONE_TEL}" aria-label="Call {PHONE_DISP}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z"/></svg><span>Call</span></a>
    <a class="header-quick" href="sms:{PHONE_TEL}" aria-label="Text {PHONE_DISP}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.4 8.4 0 0 1-9 8.4 9 9 0 0 1-3.8-.8L3 20.5l1.4-4.6A8 8 0 0 1 3 11.5 8.4 8.4 0 0 1 12 3a8.4 8.4 0 0 1 9 8.5z"/></svg><span>Text</span></a>
    <button class="nav-toggle" id="navToggle" aria-label="Open menu" aria-expanded="false" aria-controls="mobileMenu">
      <span></span><span></span><span></span>
    </button>
  </div>
</header>
<div class="mobile-menu" id="mobileMenu" aria-hidden="true">
  <nav class="m-links" aria-label="Mobile">
        {m_nav}
  </nav>
  <div class="m-foot">
    <a href="{EMPLOYEE_PORTAL}" rel="nofollow">Employee Portal</a>
    <a href="tel:{PHONE_TEL}">{PHONE_DISP}</a>
    <a href="mailto:{EMAIL}">{EMAIL}</a>
  </div>
</div>"""

# ---------------------------------------------------------------- PAGE HEAD (text, no photo)
def page_head(crumb, title, desc):
    return f"""
<section class="page-head">
  <div class="wrap reveal">
    <p class="breadcrumb"><a href="index.html">Home</a> / {crumb}</p>
    <h1>{title}</h1>
    <p class="ph-desc">{desc}</p>
  </div>
</section>"""

# ---------------------------------------------------------------- CTA (every page)
def cta():
    return f"""
  <section class="section cta-band">
    <div class="wrap reveal">
      <p class="eyebrow">Have something in mind?</p>
      <h2>Let's build something worth coming home to.</h2>
      <div class="cta-actions">
        <a class="btn btn--light" href="contact.html">Request a free consultation</a>
        <a class="link-arrow light" href="tel:{PHONE_TEL}">Call {PHONE_DISP} {ARROW}</a>
        <a class="link-arrow light" href="sms:{PHONE_TEL}">Text us {ARROW}</a>
      </div>
    </div>
  </section>"""

# ---------------------------------------------------------------- FOOTER
def footer():
    areas = " · ".join(AREAS)
    return f"""
<footer class="site-footer">
  <div class="wrap">
    <div class="footer-top">
      <div class="footer-brand">
        <img src="assets/logo/dfc-logo-white.png" alt="DFC Home Improvement">
        <p>Class A licensed design-build general contractor. One accountable team from first concept to final walkthrough.</p>
        <div class="footer-social">
          <a href="{IG_URL}" target="_blank" rel="noopener" aria-label="DFC Home Improvement on Instagram">{IG_ICON}</a>
          <a href="{FB_URL}" target="_blank" rel="noopener" aria-label="DFC Home Improvement on Facebook">{FB_ICON}</a>
        </div>
        <a class="footer-bbb" href="https://www.bbb.org/us/va/fairfax/profile/residential-general-contractor/dfc-home-improvement-0241-236106972/#sealclick" target="_blank" rel="nofollow noopener"><img src="https://seal-dc-easternpa.bbb.org/seals/blue-seal-280-80-bbb-236106972.png" style="border: 0; margin-top: 18px; max-width: 220px; height: auto;" alt="DFC Home Improvement BBB Business Review" /></a>
      </div>
      <div class="footer-col">
        <h4>Explore</h4>
        <a href="index.html">Home</a>
        <a href="new-construction.html">New Construction</a>
        <a href="renovations.html">Renovations</a>
        <a href="portfolio.html">Portfolio</a>
        <a href="about.html">About Us</a>
        <a href="our-process.html">Our Process</a>
        <a href="blog/">Blog</a>
        <a href="contact.html">Contact</a>
      </div>
      <div class="footer-col">
        <h4>Services</h4>
        <a href="new-construction.html#new-homes">Custom Homes</a>
        <a href="renovations.html#kitchen">Kitchen Remodeling</a>
        <a href="renovations.html#bathroom">Bathroom Renovation</a>
        <a href="renovations.html#full-home">Whole-Home Renovation</a>
        <a href="renovations.html#rendering">3D Design &amp; Rendering</a>
        <a href="renovations.html#design-build">Design-Build</a>
      </div>
      <div class="footer-col footer-contact">
        <h4>Get in touch</h4>
        <a class="big" href="tel:{PHONE_TEL}">{PHONE_DISP}</a>
        <a href="mailto:{EMAIL}">{EMAIL}</a>
        <p>{ADDR_STREET},<br>{ADDR_LOCALITY}, {ADDR_REGION} {ADDR_ZIP}</p>
        <p>Serving Northern Virginia, Richmond<br>&amp; Washington DC.</p>
        <iframe class="footer-map" title="DFC Home Improvement on Google Maps" loading="lazy" src="{GBP_MAP_SRC}" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
      </div>
    </div>
    <div class="footer-bottom">
      <span>© 2026 DFC Home Improvement. Class A Licensed &amp; Insured. · <a href="privacy.html">Privacy Policy</a> · <a href="terms.html">Terms of Service</a> &middot; <a href="{EMPLOYEE_PORTAL}" rel="nofollow">Employee Portal</a></span>
      <span class="fb-right"><a href="index.html#areas">{areas}</a></span>
    </div>
  </div>
</footer>
<script src="assets/js/track.js?v={ASSET_VER}" defer></script>
<script src="assets/js/script.js?v={ASSET_VER}" defer></script>
<script src="assets/js/ai-search.js?v={ASSET_VER}" defer></script>
</body>
</html>"""

def page(fname, head_html, body_html, current):
    # One canonical URL per page: the root for the homepage, the .html path
    # everywhere else, always on www (apex 301s to www). Reinstate Labs, 2026-09-09.
    canonical = "https://www.dfchomeimprovement.com/" + ("" if fname == "index.html" else fname)
    head_html = head_html.replace("</head>", f'<link rel="canonical" href="{canonical}">\n</head>', 1)
    doc = head_html + header(current) + body_html + footer()
    with open(os.path.join(ROOT, fname), "w") as f:
        f.write(doc)
    print("wrote", fname, f"({len(doc)//1024} kb)")

# review helper
def review_card(quote, name, cls="review", stars="★★★★★"):
    sc = "r-stars" if cls == "review" else "gc-stars"
    return f"""        <figure class="{cls}">
          <div class="{sc}">{stars}</div>
          <blockquote><p>{quote}</p></blockquote>
          <cite>{name}</cite>
        </figure>"""

# ================================================================ HOMEPAGE
def build_index():
    notes = [
        ("Have used DFC Home Improvement for three projects so far, and will certainly continue. Each time they have been on time and professional, and they instruct me on the options I have.", "Heather Savel"),
        ("This is the second project DFC has successfully completed on my property. We have been very pleased with their work product and timely completion.", "R. Scott"),
        ("DFC handled the situation professionally and made sure the work was done correctly. Their craftsmanship was strong, and they communicated well throughout the job.", "Ash Lei"),
    ]
    notes_html = "\n".join(review_card(q, n) for q, n in notes)

    # Featured service links (Reinstate Labs order), each pointing at its strongest page
    trades = [
        ("Kitchen Remodeling",                   "kitchen-remodeling-northern-virginia.html"),
        ("Bathroom Remodeling",                  "bathroom-remodeling-northern-virginia.html"),
        ("Whole-Home Renovations",               "renovations.html#full-home"),
        ("Home Additions",                       "home-additions-northern-virginia.html"),
        ("Basement Finishing",                   "basement-finishing-northern-virginia.html"),
        ("Custom Homes &amp; New Construction",  "new-construction.html"),
        ("Decks &amp; Patios",                   "deck-builder-northern-virginia.html"),
        ("Design-Build &amp; 3D Rendering",      "design-build-contractor-northern-virginia.html"),
    ]
    trades_html = "\n".join(f'          <li><a href="{href}">{t}</a></li>' for t, href in trades)

    faqs = [
        ("What does design-build mean, and why does it matter?",
         "It means one team designs and builds your project. At DFC, the same people take you from the first conversation through 3D design and planning, permits, construction and the final walkthrough. You have one point of contact who knows every detail of your home and your plans, and we coordinate the designers, trades and inspections for you, so your project moves forward smoothly."),
        ("Who will I be working with?",
         "You work with Brian Stone and the DFC team from the first conversation. The people who plan your project are the people who see it through, so you always know who to call, and your questions are answered by someone who knows your home."),
        ("Can I see my project before construction starts?",
         "Yes. We design your project in photoreal 3D, so you can see the finished space, compare layouts and finishes, and make changes while they are still easy to make. It is a big part of how we make sure the finished room is exactly what you pictured."),
        ("How do you price a project? Will there be surprises?",
         "We believe in honest pricing and clear communication. Once we understand your goals, we walk you through a detailed, transparent estimate. If a decision would change the cost or the timeline along the way, we explain it to you first, so the choice is always yours."),
        ("Do you take care of permits and inspections?",
         "Yes. We handle the permits and inspections as part of your project, along with the materials, scheduling and trades, so you can focus on your family while we take care of the details."),
        ("What kinds of projects do you take on?",
         "Inside the home, we remodel kitchens, bathrooms, basements and attics and take on whole-home renovations. We also build home additions, custom homes and new construction, along with roofing, siding, decks and patios, garages and foundations. We handle the systems behind the walls too, including plumbing, electrical and HVAC, so everything behind the walls gets the same care as the finishes you see."),
        ("How will we stay in touch while the work is underway?",
         "Clear communication is one of our promises. You will know what is happening in your home, what comes next and who to call with a question. We keep a clean job site and treat your home and your family with respect from the first day to the last."),
        ("What happens when the project is finished?",
         "We walk through the finished project together, complete every punch-list item and leave your home clean. Our work is backed by a one-year workmanship warranty, and we are here for you after the project is complete."),
        ("What areas do you serve?",
         "We serve homeowners throughout Northern Virginia, including Fairfax, Vienna, McLean, Reston, Arlington, Alexandria and Falls Church, and we take on projects in Washington DC, Fredericksburg, Stafford and the Richmond area."),
        ("Are you licensed and insured?",
         "Yes. DFC Home Improvement is a Class A licensed contractor in Virginia and is licensed in Washington DC. We are bonded and insured, and we are a BBB Accredited Business with an A+ rating."),
        ("Do you offer financing?",
         "Yes. Through our financing partner, Express Financing Solutions, you can spread the cost of your project into monthly payments. Checking your options is a soft credit check, so it will not affect your credit score."),
        ("How do we get started?",
         f"Request a free consultation online or call us at {PHONE_DISP}. We will talk through your project, then set up a visit to your home to see the space and talk about your goals. The consultation is free, with no obligation."),
    ]
    faq_html = "\n".join(
        f"""        <details{' open' if i == 0 else ''}>
          <summary>{q}</summary>
          <div class="faq-a"><p>{a}</p></div>
        </details>""" for i, (q, a) in enumerate(faqs))
    faq_jsonld = {"@context": "https://schema.org", "@type": "FAQPage",
                  "mainEntity": [{"@type": "Question", "name": q,
                                  "acceptedAnswer": {"@type": "Answer", "text": a}}
                                 for q, a in faqs]}


    process = [
        ("01","Evaluate","We discuss goals, site conditions, scope and budget direction, then agree on the right next step — with no pressure."),
        ("02","Plan","Design coordination, 3D renderings when useful, material selections, schedule and trade strategy are aligned before work begins."),
        ("03","Build","Licensed, insured crews manage construction with direct communication, daily accountability and a clean job site."),
        ("04","Finish","Punch list, final walkthrough and cleanup are handled with the same care as the structural work — plus warranty support."),
    ]
    process_html = "\n".join(
        f"""        <div class="p-row reveal"><div class="p-no">{n}</div><h3>{t}</h3><p>{b}</p></div>"""
        for n, t, b in process)

    stats = [("A","Class A licensed contractor"),("1","Accountable team, concept to finish"),
             ("9","Cities &amp; counties served"),("4.8","Average Google rating")]
    stats_html = "\n".join(
        f"""        <div class="stat reveal d{i}"><div class="s-num">{n}</div><div class="s-lab">{l}</div></div>"""
        for i, (n, l) in enumerate(stats, 1))

    areas_html = "\n".join(f'            <span>{a}</span>' for a in NOVA_LOCATIONS)

    body = f"""
<main id="top">

  <!-- HERO -->
  <section class="hero">
    <div class="hero-bg"><img src="assets/img/kitchen-thomas-jefferson-hd.jpg" srcset="assets/img/kitchen-thomas-jefferson-hd-1280.jpg 1280w, assets/img/kitchen-thomas-jefferson-hd.jpg 2560w" sizes="100vw" alt="Custom kitchen remodel by DFC Home Improvement" fetchpriority="high"></div>
    <div class="hero-inner">
      <a class="hero-rating" href="{GOOGLE_MAPS_URL}" target="_blank" rel="noopener" data-google-rating aria-label="Rated {GOOGLE_RATING} out of 5 from {GOOGLE_REVIEWS} Google reviews">
        <span class="hr-stars" aria-hidden="true">★★★★★</span>
        <span class="hr-score"><strong data-gr-rating>{GOOGLE_RATING}</strong> · <span data-gr-count>{GOOGLE_REVIEWS}</span> Google reviews</span>
      </a>
      <p class="hero-tagline"><span class="hw" style="--i:0">Your</span> <span class="hw" style="--i:1">home</span> <span class="hw" style="--i:2">should</span> <span class="hw" style="--i:3">feel</span> <span class="hw" style="--i:4">like</span> <span class="hw" style="--i:5">a</span> <span class="hw" style="--i:6">vacation.</span></p>
      <h1 class="hero-service">Custom Homes, Whole-Home Renovations, Kitchens &amp; Baths in&nbsp;Northern&nbsp;Virginia</h1>
      <ul class="hero-chips" aria-label="Credentials and service area">
        <li>Class A Design-Build</li><li>BBB A+ Accredited</li><li>Northern Virginia</li><li>Richmond</li><li>DC</li>
      </ul>
      <div class="hero-actions">
        <a class="btn btn--light btn--primary-glass" href="contact.html">Request a free consultation</a>
        <a class="btn btn--light" href="portfolio.html">View our work</a>
      </div>
    </div>
    <!-- GOOGLE REVIEWS STRIP: hand-picked 5-star excerpts, scrolling on its own
         along the bottom of the hero -->
    <div class="review-rail" role="region" aria-label="Reviews from Google">
      <div class="rr-track">{review_strip()}</div>
    </div>
  </section>
  <script src="assets/js/google.js?v={ASSET_VER}" defer></script>
  <script>
    document.addEventListener('DOMContentLoaded', function () {{
      var w = document.querySelector('.who-video'); if (!w) return;
      var v = w.querySelector('video'), b = w.querySelector('.vid-play');
      b.addEventListener('click', function () {{
        w.classList.add('playing'); v.controls = true; v.play();
        if (window.dfcTrack) window.dfcTrack('video_play', {{ video_title: 'How we work', link_location: 'who_we_are' }}, 'VideoPlay');
      }});
    }});
  </script>

  <!-- WHO WE ARE (sage): title across the top, then the "How we work" video (about 60%) with the text beside it -->
  <section class="section bg-sage who">
    <div class="wrap who-wrap">
      <div class="who-head reveal">
        <p class="eyebrow">Who we are</p>
        <h2>A more deliberate way to build, remodel and invest in your home.</h2>
      </div>
      <div class="who-grid">
        <div class="who-video reveal">
          <video preload="none" playsinline poster="assets/video/dfc-how-we-work-poster-v3.jpg?v={ASSET_VER}" aria-label="How DFC Home Improvement works, a 70 second video">
            <source src="assets/video/dfc-how-we-work.mp4?v={ASSET_VER}" type="video/mp4">
          </video>
          <span class="vid-tag" aria-hidden="true">How we work</span>
          <button class="vid-play" type="button" aria-label="Play the video: how we work"></button>
        </div>
        <div class="body reveal d1">
          <p>We are Brian Stone and the team at DFC Home Improvement, a Class A licensed design-build firm serving homeowners across Northern Virginia, including Fairfax, Arlington, Alexandria, Falls Church, Vienna and McLean, as well as Washington DC and the Richmond area. When you invite us into your home, we treat it with the care and respect we would want for our own.</p>
          <p>One team takes your project from the first conversation through 3D design and planning, permits, construction and the final walkthrough. You have one team to call, and we coordinate every designer, trade and inspection for you. <a class="who-more" href="about.html">Get to know us</a></p>
          <div class="who-ctas"><a class="btn btn--sage" href="ai-kitchen-inspiration.html">Preview your kitchen with AI</a><a class="btn" href="contact.html">Contact us</a></div>
        </div>
      </div>
    </div>
  </section>

  <!-- SERVICE PILLARS -->
  <section class="section wrap">
    <div class="head-row">
      <div class="reveal"><p class="eyebrow">What we build</p><h2>Two ways we bring homes to life.</h2></div>
      <p class="h-right reveal d1">Whether you're building from the ground up or reimagining the home you're in, every trade is coordinated in-house under one accountable team.</p>
    </div>
    <div class="pillars">
      <a class="pillar reveal" href="new-construction.html">
        <img src="{img('outdoor-15th-street-deck')}" alt="New custom home construction by DFC Home Improvement" loading="lazy">
        <div class="p-body">
          <div class="p-num">01 — Build new</div>
          <h3>New Construction</h3>
          <p>Custom homes, additions and new construction managed from planning and permits through the final build.</p>
          <span class="link-arrow light">Explore new construction {ARROW}</span>
        </div>
      </a>
      <a class="pillar reveal d1" href="renovations.html">
        <img src="{img('kitchen-monteiro-ave')}" alt="Whole-home renovation by DFC Home Improvement" loading="lazy">
        <div class="p-body">
          <div class="p-num">02 — Reimagine</div>
          <h3>Renovations</h3>
          <p>Kitchen, bathroom and whole-home remodeling handled from design through construction by one team.</p>
          <span class="link-arrow light">Explore renovations {ARROW}</span>
        </div>
      </a>
    </div>
    <ul class="trades reveal">
{trades_html}
    </ul>
  </section>

  <!-- FEATURE BAND -->
  <section class="feature bg-night">
    <div class="f-copy reveal">
      <p class="eyebrow on-dark">Craft &amp; finishes</p>
      <h2>Rooms finished with architectural restraint and lasting detail.</h2>
      <p style="margin-top:1.4em;color:rgba(255,255,255,.74)">Custom millwork, stone, tile and lighting brought together with clean communication and a job site held to a higher standard.</p>
      <p style="margin-top:2rem"><a class="link-arrow light" href="portfolio.html">See the portfolio {ARROW}</a></p>
    </div>
    <div class="f-img"><img src="{img('bath-marble-suite')}" alt="Spa-style marble bathroom by DFC Home Improvement" loading="lazy"></div>
  </section>

  <!-- PROCESS -->
  <section class="section bg-paper" id="process">
    <div class="wrap">
      <div class="head-row">
        <div class="reveal"><p class="eyebrow">Our process</p><h2>One accountable team, from consultation to final walkthrough.</h2></div>
        <p class="h-right reveal d1">No subcontracting confusion, no finger-pointing — just a clear path and a single point of responsibility.</p>
      </div>
      <div class="process">
{process_html}
      </div>
    </div>
  </section>

  <!-- STATS -->
  <section class="section--tight bg-night">
    <div class="wrap"><div class="stats">
{stats_html}
    </div></div>
  </section>

  <!-- FINANCING -->
  <section class="finance-band" id="financing">
    <div class="wrap fin-inner reveal">
      <div class="fin-copy">
        <p class="eyebrow">Financing available</p>
        <h2>Flexible financing for your remodel.</h2>
        <p>Spread the cost of your project into simple monthly payments through our financing partner, Express Financing Solutions, so you can start the remodel you want now.</p>
      </div>
      <div class="fin-action">
        <a class="btn btn--sage" href="{FINANCING_URL}" target="_blank" rel="noopener">Check your financing options {ARROW}</a>
        <span class="fin-note">Opens our financing partner's application in a new tab.</span>
      </div>
    </div>
  </section>

  <!-- CLIENT NOTES -->
  <section class="section wrap" id="reviews">
    <div class="head-row">
      <div class="reveal"><p class="eyebrow">Client notes</p><h2>Trusted for communication, craft and complicated work.</h2></div>
      <p class="h-right reveal d1">A few words from homeowners across Northern Virginia, DC and Richmond.</p>
    </div>
    <div class="reviews-grid">
{notes_html}
    </div>
  </section>

  <!-- SERVICE AREAS + MAP -->
  <section class="section bg-sage" id="areas">
    <div class="wrap">
      <div class="areas-grid">
        <div class="reveal">
          <p class="eyebrow">Service areas</p>
          <h2>Serving Northern Virginia, Richmond &amp; Washington DC</h2>
          <p style="margin-top:1.2em">DFC Home Improvement serves homeowners throughout Northern Virginia, with a focus on Fairfax and surrounding communities. We also work throughout Washington DC, Fredericksburg, Stafford and the Richmond area.</p>
          <div class="areas-list">
{areas_html}
          </div>
        </div>
        <iframe class="area-map reveal d1" title="DFC Home Improvement service area map" loading="lazy" src="{MAP_SRC}"></iframe>
      </div>
    </div>
  </section>

  <!-- FAQ: question cards beside an intro, a project photo and a contact card -->
  <section class="section faq-sec" id="faq">
    <div class="wrap faq-layout">
      <aside class="faq-side reveal">
        <p class="eyebrow">FAQs</p>
        <h2>Your <span class="nowrap">design-build</span> questions, <span class="accent">answered.</span></h2>
        <p class="faq-intro">Straight answers about how we work, from the first conversation to the final walkthrough.</p>
        <div class="faq-photo"><img src="{img('kitchen-north-ave')}" alt="Finished white kitchen with a marble island by DFC Home Improvement" loading="lazy"></div>
        <div class="faq-call">
          <p class="fc-eyebrow">Still have a question?</p>
          <a class="fc-phone" href="tel:{PHONE_TEL}">{PHONE_DISP}</a>
          <p>Call or text us, or request a free consultation and we will walk you through it.</p>
          <div class="fc-links"><a href="sms:{PHONE_TEL}">Text us {ARROW}</a><a href="contact.html">Free consultation {ARROW}</a></div>
        </div>
      </aside>
      <div class="faq faq--cards reveal d1">
        <form class="faq-ask" data-ai-dock autocomplete="off">
          <span class="ai-nav-ic" aria-hidden="true"></span>
          <input type="text" maxlength="500" placeholder="Ask your own question&hellip;" aria-label="Ask your own question">
          <button type="submit" aria-label="Ask">{ARROW}</button>
        </form>
{faq_html}
      </div>
    </div>
  </section>
  <script type="application/ld+json">{json.dumps(faq_jsonld)}</script>
{cta()}
</main>"""
    page("index.html",
         head("Kitchen & Bathroom Remodeling Northern VA | DFC Home Improvement",
              "Class A licensed design-build contractor for kitchen and bathroom remodeling, whole-home renovations and additions in Northern Virginia, including Fairfax.",
              "home"),
         body, "home")

# ================================================================ ABOUT US
# Who DFC is, in a personal voice: Brian and the team, design-build from the first
# conversation to the final walkthrough, and why homeowners choose DFC. Facts come
# from DFC's brochure, Hugo's 2026-12-05 brief and the verified Google review picks.
ICO = {
    "license": '<path d="M12 3l7 3v5.5c0 4.3-2.9 8.1-7 9.5-4.1-1.4-7-5.2-7-9.5V6z"/><path d="M8.8 12.2l2.2 2.2 4.3-4.5"/>',
    "cube":    '<path d="M12 3l8 4.5v9L12 21l-8-4.5v-9z"/><path d="M4 7.5l8 4.5 8-4.5M12 12v9"/>',
    "house":   '<path d="M3.5 11L12 4l8.5 7"/><path d="M5.5 9.5V20h13V9.5"/><path d="M10 20v-5h4v5"/>',
    "receipt": '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9.5 8h5M9.5 12h5M9.5 16h3"/>',
    "chat":    '<path d="M20 11.5a7.5 7.5 0 0 1-10.9 6.7L4 19.5l1.4-4.4A7.5 7.5 0 1 1 20 11.5z"/><path d="M9 11.5h.01M12.5 11.5h.01M16 11.5h.01"/>',
    "permit":  '<rect x="5.5" y="4.5" width="13" height="16.5" rx="2"/><path d="M9 4.5V3h6v1.5"/><path d="M8.8 13.2l2.2 2.2 4.3-4.5"/>',
    "hardhat": '<path d="M3 17.5h18"/><path d="M5 17.5v-2.5a7 7 0 0 1 14 0v2.5"/><path d="M10 8.3V5.5h4v2.8"/>',
    "key":     '<circle cx="8" cy="15.5" r="4"/><path d="M10.9 12.6L19 4.5M15.5 8l2.5 2.5M13.5 10l2 2"/>',
}
def ico(name, cls="why-ico"):
    return (f'<span class="{cls}" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" '
            f'stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">{ICO[name]}</svg></span>')

def cta_photo(photo):
    """Closing call to action on a full-width project photo (house style photo band)."""
    return f"""
  <section class="pband pband--cta">
    <div class="pband-bg"><img src="{img(photo)}" alt="" loading="lazy" data-parallax></div>
    <div class="wrap pband-inner pband-center reveal">
      <p class="eyebrow on-dark">Have something in mind?</p>
      <h2>Let's build something worth <span class="accent">coming home to.</span></h2>
      <div class="cta-actions">
        <a class="btn btn--clay" href="contact.html">Request a free consultation</a>
        <a class="link-arrow light" href="tel:{PHONE_TEL}">Call {PHONE_DISP} {ARROW}</a>
        <a class="link-arrow light" href="sms:{PHONE_TEL}">Text us {ARROW}</a>
      </div>
    </div>
  </section>"""

def build_about():
    steps = [
        ("chat", "The first conversation",
         "We visit your home, listen to how you live and what you want to change, and talk openly about budget. No pressure, just an honest conversation about what is possible."),
        ("cube", "3D design &amp; planning",
         "We design your space and model it in photoreal 3D, so you can see the finished room and choose finishes before anything is ordered or demolished."),
        ("permit", "Permits &amp; preparation",
         "We take care of permits, inspections, materials and scheduling, and coordinate every trade your project needs."),
        ("hardhat", "Construction",
         "Our licensed, insured crews build your project with clear, direct communication, a clean job site and respect for your household."),
        ("key", "Final walkthrough",
         "We walk the finished project with you, complete every punch-list item and back our work with a one-year workmanship warranty."),
    ]
    steps_html = "\n".join(
        f"""      <li class="step reveal d{min(i, 5)}">
        <span class="step-no">{i:02d}</span>
        {ico(k, "step-ico")}
        <h3>{t}</h3>
        <p>{b}</p>
      </li>""" for i, (k, t, b) in enumerate(steps, 1))

    why = [
        ("license", "Class A licensed",
         "We hold a Class A contractor license in Virginia, the state's highest license class, and we are licensed in Washington DC. We are bonded, insured and a BBB Accredited Business with an A+ rating."),
        ("cube", "See it before we build it",
         'Our photoreal 3D designs let you walk through your new space, compare finishes and adjust the layout before construction begins. One homeowner said our renderings were &ldquo;accurate down to the drawer pulls.&rdquo;'),
        ("house", "Full service, inside and out",
         "Kitchens, bathrooms, basements, attics, additions, roofing, siding, decks, garages and foundations, including the plumbing, electrical and HVAC systems behind the walls. One team handles it all."),
        ("receipt", "Honest pricing, no surprises",
         "Our pricing is honest and detailed, and we keep you informed at every step. If a decision would change the cost or the timeline, we explain it to you first."),
    ]
    why_html = "\n".join(
        f"""      <article class="why-card reveal d{i}">
        {ico(k)}
        <h3>{t}</h3>
        <p>{d}</p>
      </article>""" for i, (k, t, d) in enumerate(why, 1))

    picks = {n: (proj, q) for n, proj, q in GOOGLE_REVIEWS_PICKS}
    quotes = ["Sandra Perroni", "Shelton L", "Vincent Jacobucci"]
    reviews_html = "\n".join(
        f"""      <figure class="rv-card reveal d{i}">
        <div class="rv-top"><span class="rv-stars" aria-label="5 out of 5 stars">★★★★★</span>{GOOGLE_G}</div>
        <blockquote><p>&ldquo;{picks[n][1]}&rdquo;</p></blockquote>
        <figcaption><span class="rv-av" aria-hidden="true">{n[0]}</span><span><strong>{n}</strong>{picks[n][0]}</span></figcaption>
      </figure>""" for i, n in enumerate(quotes, 1))

    body = f"""
<main id="top">

  <!-- HERO: full-width project photo -->
  <section class="ab-hero">
    <div class="ab-hero-bg"><img src="{img('wholehome-gallery-03')}" alt="Living room with a wood accent wall and fireplace, remodeled by DFC Home Improvement" fetchpriority="high"></div>
    <div class="wrap ab-hero-inner">
      <p class="breadcrumb reveal"><a href="index.html">Home</a> / About Us</p>
      <p class="eyebrow on-dark reveal">About DFC</p>
      <h1 class="reveal d1">The people behind<br class="br-wide"> <span class="accent">DFC Home Improvement.</span></h1>
      <p class="ab-hero-lead reveal d2">We are Brian Stone and the DFC team, a Class A licensed design-build firm serving Northern Virginia, Washington DC and Richmond. We design your project, build it and stand behind it.</p>
      <div class="ab-hero-actions reveal d3">
        <a class="btn btn--clay" href="contact.html">Request a free consultation</a>
        <a class="btn btn--light" href="#design-build">How design-build works</a>
      </div>
      <ul class="ab-stats reveal d4" aria-label="DFC at a glance">
        <li><strong>A</strong><span>Class A licensed</span></li>
        <li><strong data-count="{GOOGLE_RATING}" data-decimals="1">{GOOGLE_RATING}</strong><span>Google rating</span></li>
        <li><strong>A+</strong><span>BBB rating</span></li>
        <li><strong>1</strong><span>Team, design to build</span></li>
      </ul>
    </div>
  </section>

  <!-- WHO WE ARE -->
  <section class="section ab-who">
    <div class="wrap ab-who-grid">
      <div class="ab-who-copy reveal">
        <p class="eyebrow">Who we are</p>
        <h2>We build every project as if it were <span class="accent">our own home.</span></h2>
        <p class="lead">When you invite us into your home, you are trusting us with the place where your family lives, gathers and rests. We take that trust personally.</p>
        <p>DFC Home Improvement is a Class A licensed design-build firm led by owner Brian Stone. The same team that designs your project builds it, so you have one group of people who know your home, your budget and your plans, and one number to call. We coordinate the designers, trades and inspections for you.</p>
        <p>We work from Richmond to Washington DC and across Northern Virginia, on kitchens, bathrooms, basements and whole-home renovations, additions and new construction, inside and out.</p>
        <p class="ab-who-link"><a class="link-arrow" href="portfolio.html">See our work {ARROW}</a></p>
      </div>
      <div class="ab-collage reveal d1">
        <img class="abc-main" src="{img('wholehome-gallery-01')}" alt="Open living room and kitchen from a whole-home renovation by DFC Home Improvement" loading="lazy">
        <img class="abc-small" src="{img('kitchen-polecat-lane')}" alt="Finished kitchen by DFC Home Improvement" loading="lazy">
        <div class="abc-badge">{ico("license", "abc-ico")}<span><strong>Class A licensed</strong>Design-build firm</span></div>
      </div>
    </div>
  </section>

  <!-- DESIGN-BUILD, STEP BY STEP -->
  <section class="section ab-steps" id="design-build">
    <div class="wrap">
      <div class="ab-center reveal">
        <p class="eyebrow">Design-build, explained</p>
        <h2>One team, from the first conversation to the <span class="accent">final walkthrough.</span></h2>
        <p class="lead">With design-build, the people who design your project are the same people who build it. You always know who to call, and every decision stays connected from the first sketch to the last detail.</p>
      </div>
      <ol class="steps">
{steps_html}
      </ol>
      <p class="ab-center reveal" style="margin-top:clamp(34px,4vw,52px)"><a class="link-arrow" href="our-process.html">See real projects at every stage {ARROW}</a></p>
    </div>
  </section>

  <!-- VALUES: photo band -->
  <section class="pband pband--values">
    <div class="pband-bg"><img src="{img('wholehome-gallery-09')}" alt="" loading="lazy" data-parallax></div>
    <div class="wrap pband-inner reveal">
      <p class="eyebrow on-dark">Our values</p>
      <h2>Built on integrity. <span class="accent">Led by faith.</span></h2>
      <p>Integrity and faith are the foundation of DFC, and they show up in the everyday details: honest answers about cost and timing, clear communication, and treating your home and your family with the care and respect they deserve. It is the same way we would want our own home to be treated.</p>
      <ul class="value-chips">
        <li>Honest answers</li><li>Clear communication</li><li>Care &amp; respect</li>
      </ul>
    </div>
  </section>

  <!-- WHY HOMEOWNERS CHOOSE DFC -->
  <section class="section ab-why">
    <div class="wrap">
      <div class="ab-center reveal">
        <p class="eyebrow">Why homeowners choose DFC</p>
        <h2>What sets us <span class="accent">apart.</span></h2>
        <p class="lead">The right credentials, a clear picture of the finished space, one team for everything and pricing you can trust.</p>
      </div>
      <div class="why-grid">
{why_html}
      </div>
    </div>
  </section>

  <!-- A NOTE FROM BRIAN -->
  <section class="section ab-note">
    <div class="wrap about-note reveal">
      <div class="an-photo-wrap"><img class="an-photo" src="assets/img/brian-owner.jpg" alt="Brian Stone, owner of DFC Home Improvement" width="480" height="480" loading="lazy"></div>
      <div class="an-body">
        <p class="eyebrow on-dark">A note from Brian</p>
        <blockquote><p>When a family invites us into their home, they are trusting us with the place where their life happens. I take that seriously, and so does every person on our team. We listen first, we design it with you so you can see it before we build, and we tell you the truth about cost and timing. My goal is simple: when we finish, you love your home, and you would call us again.</p></blockquote>
        <p class="an-sign"><strong>Brian Stone</strong>Owner, DFC Home Improvement</p>
      </div>
    </div>
  </section>

  <!-- REVIEWS -->
  <section class="section ab-reviews">
    <div class="wrap">
      <div class="ab-center reveal">
        <p class="eyebrow">In our clients' words</p>
        <h2>What homeowners say about <span class="accent">working with us.</span></h2>
        <a class="rv-summary" href="{GOOGLE_MAPS_URL}" target="_blank" rel="noopener">{GOOGLE_G}<span class="rv-stars" aria-hidden="true">★★★★★</span><strong>{GOOGLE_RATING}</strong> from {GOOGLE_REVIEWS} Google reviews</a>
      </div>
      <div class="rv-grid">
{reviews_html}
      </div>
      <p class="ab-center reveal about-faq">Have questions about how design-build works? <a class="link-arrow" href="index.html#faq">Read our FAQ {ARROW}</a></p>
    </div>
  </section>
{cta_photo('wholehome-gallery-06')}
</main>"""
    page("about.html",
         head("About Us | DFC Home Improvement, Design-Build Remodeling in Northern Virginia",
              "Meet DFC Home Improvement: Brian Stone and a Class A licensed design-build team serving Northern Virginia, Washington DC and Richmond. One team from the first conversation to the final walkthrough.",
              "about"),
         body, "about")

# ================================================================ NEW CONSTRUCTION
def build_new_construction():
    bullets_newhomes = ["Land evaluation, site prep &amp; grading", "Work from your plans or design from scratch",
                        "Foundation through interior finishes", "Transparent, detailed budgeting",
                        "Daily project management &amp; communication", "Warranty &amp; post-build support"]
    cards = [
        ("Dormers", "Add curb appeal, natural light and usable headroom. Planned early in the build for correct framing, weatherproofing and a roofline that looks custom.",
         ["Shed, gable &amp; hip dormers", "Framing &amp; load coordination", "Flashing &amp; weatherproofing", "Matched siding &amp; trim"]),
        ("Foundations", "Slab, crawl space or basement — engineered to your site's soil and elevation, and built to meet or exceed local code from groundbreaking through framing.",
         ["Excavation, grading &amp; drainage", "Footings &amp; stem-wall pours", "Slab, crawl space or basement", "Waterproofing &amp; rebar systems"]),
        ("Roofing", "Code-compliant roofing for new builds, coordinated to your construction schedule using trusted material systems and backed by labor and manufacturer warranties.",
         ["Architectural &amp; asphalt shingles", "Metal &amp; designer systems", "Underlayment &amp; flashing", "Ventilation, gutters &amp; downspouts"]),
    ]
    cards_html = "\n".join(
        f"""        <article class="reveal d{i}">
          <h3>{t}</h3>
          <p style="margin:14px 0 18px;color:var(--ink-soft)">{d}</p>
          <ul style="list-style:none;padding:0;margin:0;border-top:1px solid var(--line)">
            {''.join(f'<li style="padding:12px 0;border-bottom:1px solid var(--line);color:var(--ink)">{b}</li>' for b in bl)}
          </ul>
        </article>""" for i, (t, d, bl) in enumerate(cards, 1))

    faqs = [
        ("How long does it take to build a custom home?", "Most builds take 6–12 months from groundbreaking to move-in, depending on size, complexity and permitting."),
        ("Do I need architectural plans before starting?", "Not necessarily. We can work from your existing plans or help connect you with architects and designers to develop a plan from scratch."),
        ("What does building a custom home cost?", "Costs depend on square footage, finishes and land conditions. We provide detailed, transparent estimates and help you stay within your budget."),
        ("Can I make changes during the build?", "Yes, within reason. We allow flexibility where possible and keep you informed on how changes affect cost and timeline."),
        ("What type of foundation is best for my home?", "It depends on your site's soil, elevation and home design — we'll recommend the right option: slab, crawl space or basement."),
        ("Do dormers add value and usable space?", "Yes. Dormers increase curb appeal, natural light and functional space — and shed dormers in particular add real headroom on second floors and attics."),
        ("What roofing materials do you offer for new homes?", "Asphalt and architectural shingles, metal and designer roofing systems from trusted brands — we'll help you choose the best fit for your design and budget."),
        ("Is the work backed by a warranty?", "Absolutely. Our homes and systems come with labor and manufacturer warranties, plus continued support after completion."),
    ]
    faq_html = "\n".join(
        f"""        <details{' open' if i==0 else ''}>
          <summary>{q}</summary>
          <div class="faq-a"><p>{a}</p></div>
        </details>""" for i, (q, a) in enumerate(faqs))

    body = f"""
<main id="top">
{page_head("New Construction", "New construction, built right from the ground up.", "Custom homes, additions, dormers, foundations and roofing — full-service construction managed by one accountable, Class A licensed team.")}

  <!-- New Homes feature row -->
  <section class="section wrap" id="new-homes">
    <div class="svc-row">
      <div class="stmt reveal">
        <p class="eyebrow">Custom Homes</p>
        <h2>New homes designed around your life.</h2>
        <p style="margin-top:1.1em">From land evaluation through final move-in, we guide you through architecture, permitting, foundation, framing and finishes — treating each build as a personal reflection of how you want to live.</p>
        <ul>{''.join(f'<li>{b}</li>' for b in bullets_newhomes)}</ul>
      </div>
      <div class="media reveal d1"><img src="{img('kitchen-polecat-lane')}" alt="Custom kitchen by DFC Home Improvement" loading="lazy"></div>
    </div>
  </section>

  <!-- Dormers / Foundations / Roofing cards -->
  <section class="section bg-sage">
    <div class="wrap">
      <div class="head-row">
        <div class="reveal"><p class="eyebrow">Structural &amp; exterior</p><h2>The build, handled end to end.</h2></div>
        <p class="h-right reveal d1">Planned early and executed in-house so the framing, roofline and weatherproofing are right the first time.</p>
      </div>
      <div class="svc-grid" style="display:grid;grid-template-columns:repeat(3,1fr);gap:clamp(20px,2.6vw,40px)">
{cards_html}
      </div>
    </div>
  </section>

  <!-- FAQ -->
  <section class="section wrap">
    <div class="head-row simple reveal" style="display:block;max-width:60ch;margin-bottom:clamp(34px,4vw,56px)">
      <p class="eyebrow">Good to know</p><h2>New construction questions, answered.</h2>
    </div>
    <div class="faq reveal" style="margin-inline:0">
{faq_html}
    </div>
  </section>
{cta()}
</main>"""
    page("new-construction.html",
         head("New Construction | DFC Home Improvement — Custom Homes, Dormers, Foundations & Roofing",
              "DFC Home Improvement builds custom homes and handles new-construction dormers, foundations and roofing across Northern Virginia and Richmond — one Class A licensed team from land to move-in.",
              "new"),
         body, "new")

# ================================================================ RENOVATIONS
def build_renovations():
    rows = [
        ("kitchen", "Kitchen Remodeling", "01", "kitchen-north-ave", False,
         "A unified team handles layout, cabinetry, countertops, tile and electrical — improving how your kitchen works as much as how it looks.",
         ["Full renovations &amp; reconfigurations", "Custom cabinetry &amp; islands", "Countertops, backsplash &amp; tile", "Flooring, trim, paint &amp; appliances"]),
        ("bathroom", "Bathroom Renovations", "02", "bath-monteiro-ave", True,
         "Demolition, waterproofing, tile, plumbing and finish carpentry coordinated as one accountable job — built for durability and a spa-grade feel.",
         ["Primary, guest &amp; powder baths", "Custom tile showers &amp; waterproofing", "Vanities, lighting &amp; fixtures", "Glass, flooring &amp; finish detail"]),
        ("full-home", "Whole-Home Renovations", "03", "kitchen-springvale-lane", False,
         "Kitchen and bath updates, room expansions, basement finishing and exterior improvements — managed start to finish with one point of responsibility.",
         ["Layout reconfiguration &amp; additions", "Basement finishing", "Structural repairs", "Exterior &amp; full-home finish upgrades"]),
    ]
    blocks = []
    for rid, title, no, slug, rev, desc, bl in rows:
        media = f'<div class="media reveal"><img src="{img(slug)}" alt="{html.escape(title)} by DFC Home Improvement" loading="lazy"></div>'
        copy = f"""<div class="stmt reveal d1">
          <p class="eyebrow">{no} — Renovation</p>
          <h2>{title}</h2>
          <p style="margin-top:1.1em">{desc}</p>
          <ul>{''.join(f'<li>{b}</li>' for b in bl)}</ul>
        </div>"""
        order = (media, copy) if not rev else (copy, media)
        blocks.append(f"""
  <section class="section{' bg-paper' if rev else ''}" id="{rid}">
    <div class="wrap"><div class="svc-row{' rev' if rev else ''}">{order[0]}{order[1]}</div></div>
  </section>""")

    phases = [
        ("01","Discovery","Consultation, goals, lifestyle needs and early budget direction."),
        ("02","Concept planning","Layout ideas, scope definition and material direction."),
        ("03","Design development","Drawings, selections, specifications and pricing alignment."),
        ("04","Pre-construction","Permits, ordering, scheduling and final production planning."),
        ("05","Construction","Project management, quality control, communication and delivery."),
    ]
    phases_html = "\n".join(
        f"""        <div class="p-row reveal"><div class="p-no">{n}</div><h3>{t}</h3><p>{d}</p></div>"""
        for n, t, d in phases)

    body = f"""
<main id="top">
{page_head("Renovations", "Renovations that reimagine the home you're in.", "Kitchens, bathrooms and whole-home remodels — designed and built by one team, from first sketch to final walkthrough.")}
{''.join(blocks)}

  <!-- 3D Design & Rendering -->
  <section class="section bg-paper" id="rendering">
    <div class="wrap"><div class="svc-row rev">
        <div class="stmt reveal d1">
          <p class="eyebrow">3D Design &amp; Rendering</p>
          <h2>See your project before we build it.</h2>
          <p style="margin-top:1.1em">Before demolition starts, we turn your ideas into photoreal 3D renderings — so you can walk through the layout, finishes, lighting and materials and approve every detail with confidence. Visualizing the finished space up front means fewer surprises, fewer change orders, and a result that matches the vision.</p>
          <ul><li>Photoreal interior &amp; exterior renderings</li><li>Kitchen, bath &amp; whole-home visualizations</li><li>Material, color &amp; finish previews</li><li>Layout &amp; floor-plan studies before construction</li></ul>
          <p style="margin-top:1.6em"><a class="link-arrow" href="portfolio.html">See 3D designs in the portfolio {ARROW}</a></p>
        </div>
        <div class="media reveal"><img src="{img('3d-cook-1')}" alt="Photoreal 3D kitchen rendering by DFC Home Improvement" loading="lazy"></div>
    </div></div>
  </section>

  <!-- Design-Build process -->
  <section class="section bg-sage" id="design-build">
    <div class="wrap">
      <div class="head-row">
        <div class="reveal"><p class="eyebrow">Design-Build</p><h2>Design and construction, under one roof.</h2></div>
        <p class="h-right reveal d1">One team guides planning, design, budgeting, selections and construction — which keeps accountability clear and reduces budget surprises and change orders.</p>
      </div>
      <div class="process" style="border-top-color:rgba(13,8,5,.16)">
{phases_html}
      </div>
    </div>
  </section>
{cta()}
</main>"""
    page("renovations.html",
         head("Renovations | DFC Home Improvement — Kitchens, Bathrooms & Whole-Home Remodels",
              "Kitchen and bathroom remodeling, whole-home renovations and design-build from DFC Home Improvement across Northern Virginia, Richmond and Washington DC.",
              "ren"),
         body, "ren")

# ================================================================ PORTFOLIO
def build_portfolio():
    # landing: one tile per category -> opens that category's gallery page
    tiles = [
        ("Kitchens",               "portfolio-kitchens.html",  "kitchen-p1-01"),
        ("Bathrooms",              "portfolio-bathrooms.html", "bath-p10-01"),
        ("Whole-Home Renovations", "portfolio-wholehome.html", "wholehome-gallery-01"),
        ("3D Designs",             "portfolio-3d.html",        "3d-cook-1"),
    ]
    tile_html = "\n".join(
        f"""      <a class="cat-tile reveal" href="{href}">
        <img src="{img(slug)}" alt="{label} portfolio by DFC Home Improvement" loading="lazy">
        <div class="ct-cap"><h2>{label}</h2><span class="link-arrow light">View gallery {ARROW}</span></div>
      </a>""" for label, href, slug in tiles)
    body = f"""
<main id="top">
{page_head("Portfolio", "Our work, by space.", "Explore completed DFC projects across Northern Virginia, Washington DC and Richmond. Choose a category to see the full gallery.")}
  <section class="section--tight wrap">
    <div class="cat-tiles">
{tile_html}
    </div>
  </section>
{cta()}
</main>"""
    page("portfolio.html",
         head("Portfolio | DFC Home Improvement — Kitchens, Bathrooms & 3D Designs",
              "Browse completed DFC Home Improvement projects — kitchens, bathrooms and 3D design renderings across Northern Virginia, DC and Richmond.",
              "portfolio"),
         body, "portfolio")

def build_category(cat, fname, title, desc):
    items = [x for x in M.values() if x["category"] == cat]
    items.sort(key=lambda x: (not x["featured"], x["slug"]))
    figs = "\n".join(
        f"""        <figure data-full="{x['src']}" data-proj="{html.escape(x['project'])}" data-cat="{x['category']}">
          <img src="{x['thumb']}" alt="{html.escape(x['project'])} — {x['category']} by DFC Home Improvement" loading="lazy">
          <span class="g-zoom" aria-hidden="true">{ZOOM}</span>
        </figure>""" for x in items)
    crumb = f'<a href="portfolio.html">Portfolio</a> / {title}'
    body = f"""
<main id="top">
{page_head(crumb, title, desc)}
  <section class="section--tight wrap">
    <div class="gallery gallery--2col" id="gallery">
{figs}
    </div>
    <div class="cat-nav reveal"><a class="btn" href="portfolio.html">← Back to all categories</a></div>
  </section>
{cta()}
</main>
<div class="lightbox" id="lightbox" aria-hidden="true" role="dialog" aria-label="Project image">
  <button class="lb-close" id="lbClose" aria-label="Close">✕</button>
  <button class="lb-nav lb-prev" id="lbPrev" aria-label="Previous">‹</button>
  <img id="lbImg" src="" alt="">
  <button class="lb-nav lb-next" id="lbNext" aria-label="Next">›</button>
  <div class="lb-cap" id="lbCap"></div>
</div>"""
    page(fname,
         head(f"{title} | DFC Home Improvement Portfolio", desc, "portfolio"),
         body, "portfolio")

# ====================================== PROJECT-GROUPED CATEGORY (editorial)
THREED_GROUPS = [
    {"title":"Sage Shaker Kitchen","slugs":["3d-cook-1","3d-cook-2","3d-cook-3"],
     "desc":"Sage-green shaker cabinetry paired with a warm wood island, quartz counters, brass pendants and a marble-look backsplash. The soft green and natural wood give the room a calm, grounded warmth — fresh yet timeless, it's a kitchen that invites you to slow down and gather."},
    {"title":"White Kitchen & Spa Baths","slugs":["3d-emily-1","3d-emily-2","3d-emily-3","3d-emily-4","3d-emily-5"],
     "desc":"A crisp all-white kitchen with a generous island and designer lighting, carried through to spa-style bathrooms with floating vanities and full-height tile. Light and uncluttered, the spaces feel airy and quietly luxurious — a sense of calm at the start and end of every day."},
    {"title":"Two-Tone Island Kitchen","slugs":["3d-bradley-1","3d-bradley-2"],
     "desc":"White perimeter cabinetry grounded by a deep, contrasting island, waterfall quartz and statement pendants. The contrast reads confident and modern — bold but balanced, a kitchen with real presence that still feels welcoming."},
    {"title":"Custom Tile Bath Suite","slugs":["3d-brendan-1","3d-brendan-2","3d-brendan-3"],
     "desc":"Floor-to-ceiling tile, a frameless glass shower and a clean floating vanity. The effect is serene and spa-like — a calm, hotel-grade retreat that feels like a daily reset."},
    {"title":"Spa Bath Retreat","slugs":["3d-harry-1","3d-harry-2","3d-harry-3"],
     "desc":"A spa-inspired bath with a barn-door entry, large-format tile and a sculptural vanity wall. Moody and intimate, it feels grounded and restorative — quiet luxury you can truly unwind in."},
    {"title":"Kitchen & Bath Refresh","slugs":["3d-bridetta-1","3d-bridetta-2","3d-bridetta-3"],
     "desc":"A coordinated kitchen and bath in a light, transitional palette — white cabinetry, quartz surfaces and brushed fixtures. Bright and welcoming, the spaces feel fresh, easy and effortlessly put-together."},
    {"title":"Finished Basement & Primary Bath","slugs":["3d-finished-basement-1","3d-finished-basement-2","3d-finished-basement-3","3d-finished-basement-4","3d-finished-basement-5"],
     "desc":"Wall-to-wall wood built-ins anchor a bright basement living room, while the primary bath pairs a freestanding tub with a fluted wood vanity nook and a glass shower. A powder room in soft floral wallpaper with an antique brass mirror completes the plan. Warm and layered, every room is made for the way the family really lives."},
    {"title":"Walkout Basement & Guest Bath","slugs":["3d-walkout-basement-1","3d-walkout-basement-2","3d-walkout-basement-3"],
     "desc":"Wide-plank wood-look floors, recessed lighting and French doors to the yard turn the lower level into open, light-filled living space, with a full bath in marble-look tile, a white vanity and matte black fixtures. Bright and easy, it adds a whole new level of usable home."},
    {"title":"Covered Patio & Pergola","slugs":["3d-covered-patio-1","3d-covered-patio-2","3d-covered-patio-3"],
     "desc":"A cedar-tone pergola, lounge seating and clean railings that extend the home into the backyard. It transmits ease and escape — a relaxed outdoor room made for slow mornings and evening gatherings."},
    {"title":"Wraparound Porch & Great Room","slugs":["3d-ginger-1","3d-ginger-2"],
     "desc":"An addition that opens the home up — a covered porch for outdoor living and a bright, connected great room inside. It transmits warmth and openness: a home that breathes and brings people together."},
    {"title":"Home Addition & Backyard Retreat","slugs":["3d-backyard-addition-1","3d-backyard-addition-2","3d-backyard-addition-3","3d-backyard-addition-4","3d-backyard-addition-5"],
     "desc":"A new rear deck with dark railings steps down to a private backyard with a paver fire pit circle, while inside the addition brings new bedrooms, a primary bath with a sage accent wall, double floating wood vanity and brass fixtures, and a marble-look kids' bath. It gives a growing family room to spread out, and a backyard made for evenings around the fire."},
    {"title":"Sunroom Addition & Deck","slugs":["3d-sunroom-deck-1","3d-sunroom-deck-2","3d-sunroom-deck-3","3d-sunroom-deck-4"],
     "desc":"A sunroom addition wrapped in windows opens onto a wide deck with white railings, stairs down to a paver path and fresh landscaping. Light pours in all day, so the home gains a bright, relaxed room that feels like outdoor living in every season."},
    {"title":"Covered Deck with Gable Roof","slugs":["3d-covered-deck-1","3d-covered-deck-2","3d-covered-deck-3","3d-covered-deck-4"],
     "desc":"A raised deck with black railings and lattice skirting, topped by an open gable roof with a wood plank ceiling over the main seating area. Shaded, open and connected to the yard, it is an outdoor room the family will use from spring through fall."},
]

KITCHEN_GROUPS = [
    {"title":"Geometric Backsplash Kitchen","slugs":["kitchen-p1-01","kitchen-p1-02","kitchen-p1-03","kitchen-p1-04"],
     "desc":"Crisp white shaker cabinetry meets a deep gray island and a bold black-and-white geometric backsplash, tied together with brass pendants and a sunny breakfast nook. It feels lively and current — a confident, social kitchen with just enough pattern to give it personality."},
    {"title":"Bright Galley Kitchen","slugs":["kitchen-p2-01","kitchen-p2-02","kitchen-p2-03"],
     "desc":"A compact, efficient layout in white and soft gray with subway tile and a full stainless suite. Bright and uncomplicated, it transmits a clean, easy calm — proof that a smaller footprint can still feel open and refined."},
    {"title":"Warm Wood Accent Kitchen","slugs":["kitchen-p3-01","kitchen-p3-02","kitchen-p3-03"],
     "desc":"White cabinetry warmed by a natural wood island and counter, with under-cabinet lighting and an open connection to the stair hall. The mix of crisp white and warm timber feels inviting and grounded — modern, but never cold."},
    {"title":"Coastal Navy Island","slugs":["kitchen-p4-01","kitchen-p4-02","kitchen-p4-03"],
     "desc":"White perimeter cabinetry anchored by a navy island, pale wood floors and airy pendants that open to the dining space. The palette feels fresh and coastal — relaxed, breezy and made for gathering."},
    {"title":"Classic White & Gray","slugs":["kitchen-p5-01","kitchen-p5-02","kitchen-p5-03"],
     "desc":"Our signature pairing — white shaker uppers, a gray island and quartz counters under elegant pendant lighting. Timeless and balanced, it feels bright and welcoming, the kind of kitchen that never goes out of style."},
    {"title":"Marble & Brass Kitchen","slugs":["kitchen-p6-01","kitchen-p6-02","kitchen-p6-03"],
     "desc":"White cabinetry elevated by marble counters and backsplash, a sculptural brass bridge faucet and warm hardwood floors. Polished and a touch glamorous, it transmits quiet luxury — refined without ever feeling fussy."},
    {"title":"White & Wood Island","slugs":["kitchen-p7-01","kitchen-p7-02","kitchen-p7-03"],
     "desc":"Bright white cabinetry paired with a warm wood island and waterfall quartz, finished with statement lighting. The contrast of cool white and natural wood feels modern and organic — clean lines with a soft, livable warmth."},
    {"title":"Transitional Family Kitchen","slugs":["kitchen-p8-01","kitchen-p8-02","kitchen-p8-03"],
     "desc":"White and gray cabinetry, quartz counters and a full stainless suite with double ovens. Practical and put-together, it feels like a true family kitchen — hardworking, bright and effortlessly classic."},
    {"title":"Open-Concept White Kitchen","slugs":["redfin-kitchen-01","redfin-kitchen-02","redfin-kitchen-03"],
     "desc":"A bright, open-plan white kitchen with a marble backsplash, central island and pendant lighting that flows into the living space. It feels expansive and welcoming — a true heart-of-the-home layout."},
    {"title":"Row-Home Chef's Kitchen","slugs":["redfin-kitchen-04","redfin-kitchen-05","redfin-kitchen-06"],
     "desc":"A crisp white kitchen built for cooking — a generous island, full stainless suite and clean lines that make the most of a city row-home footprint. Functional and refined, it feels calm and uncluttered."},
]

BATH_GROUPS = [
    {"title":"Bright Marble Spa Bath","slugs":["bath-p10-01","bath-p10-02","bath-p10-03"],
     "desc":"A light-filled primary bath wrapped in marble, with a glass walk-in shower, a freestanding soaking tub and a crisp white double vanity beneath big windows. Warm brass and matte black mix for contrast — it feels open, fresh and restorative, a personal spa flooded with daylight."},
    {"title":"Moody Black & Marble Bath","slugs":["bath-p11-01","bath-p11-02"],
     "desc":"A dramatic bath that plays a charcoal accent wall against bright marble and matte-black fixtures. The contrast feels bold and intimate — confident and a little luxe, a space with real depth and character."},
    {"title":"Sculptural Soaking Tub","slugs":["bath-p12-01"],
     "desc":"Floor-to-ceiling marble frames a sculptural freestanding tub, finished with matte-black fixtures and a clean built-in niche. Minimal and serene, it transmits pure calm — a quiet retreat built around the simple ritual of a long soak."},
    {"title":"Warm Marble & Brass Bath","slugs":["bath-p13-01","bath-p13-02"],
     "desc":"Marble and warm wood tones meet brushed brass, a round backlit mirror and a glass shower. The mix of cool stone and warm metal feels welcoming and grounded — polished, but easy to relax in."},
    {"title":"Arched-Mirror Glam Bath","slugs":["bath-p14-01","bath-p14-02","bath-p14-03","bath-p14-04","bath-p14-05","bath-p14-06"],
     "desc":"An elegant bath with arched mirrors, gold sconces, blush-veined marble and a frameless glass shower over a white double vanity. Refined and a touch glamorous, it feels bright, romantic and special — a true showpiece."},
]

def build_grouped(fname, title, desc, groups):
    secs = []
    for g in groups:
        figs = "\n".join(
            f"""          <figure data-full="{M[s]['src']}" data-proj="{html.escape(g['title'])}" data-cat="{html.escape(title)}">
            <img src="{M[s]['thumb']}" alt="{html.escape(g['title'])} — {html.escape(title)} by DFC Home Improvement" loading="lazy">
            <span class="g-zoom" aria-hidden="true">{ZOOM}</span>
          </figure>""" for s in g['slugs'])
        secs.append(f"""
  <section class="proj reveal">
    <div class="wrap">
      <div class="proj-head">
        <p class="eyebrow">{html.escape(title)}</p>
        <h2>{html.escape(g['title'])}</h2>
        <p class="proj-desc">{g['desc']}</p>
      </div>
      <div class="proj-grid">
{figs}
      </div>
    </div>
  </section>""")
    crumb = f'<a href="portfolio.html">Portfolio</a> / {title}'
    body = f"""
<main id="top">
{page_head(crumb, title, desc)}
  <div id="gallery">
{''.join(secs)}
  </div>
  <div class="section--tight wrap"><div class="cat-nav reveal"><a class="btn" href="portfolio.html">← Back to all categories</a></div></div>
{cta()}
</main>
<div class="lightbox" id="lightbox" aria-hidden="true" role="dialog" aria-label="Project image">
  <button class="lb-close" id="lbClose" aria-label="Close">✕</button>
  <button class="lb-nav lb-prev" id="lbPrev" aria-label="Previous">‹</button>
  <img id="lbImg" src="" alt="">
  <button class="lb-nav lb-next" id="lbNext" aria-label="Next">›</button>
  <div class="lb-cap" id="lbCap"></div>
</div>"""
    page(fname, head(f"{title} | DFC Home Improvement Portfolio", desc, "portfolio"), body, "portfolio")

# ================================================================ CONTACT
def build_contact():
    areas = " · ".join(AREAS)
    body = f"""
<main id="top">
{page_head("Contact", "Let's talk about your project.", "Tell us a little about what you have in mind. We'll call you to talk it through, then set up a visit if it's a fit. No obligation, honest pricing, expert guidance.")}
  <section class="section--tight wrap">
    <div class="contact-grid">
      <div class="contact-info reveal">
        <div class="ci-block"><div class="ci-lab">Call or text</div><div class="ci-val"><a href="tel:{PHONE_TEL}">{PHONE_DISP}</a></div><div class="ci-quick"><a href="tel:{PHONE_TEL}">Call</a><a href="sms:{PHONE_TEL}">Text</a></div></div>
        <div class="ci-block"><div class="ci-lab">Email</div><div class="ci-val"><a href="mailto:{EMAIL}">{EMAIL}</a></div></div>
        <div class="ci-block"><div class="ci-lab">Service area</div><div class="ci-val small">{areas}</div></div>
        <div class="ci-block"><div class="ci-lab">Credentials</div><div class="ci-val small">Class A Licensed General Contractor · Licensed &amp; Insured · Design-Build</div></div>
        <div class="ci-block"><div class="ci-lab">Response time</div><div class="ci-val small">We follow up on new requests within 24 hours.</div></div>
      </div>
      <div class="form-card">
        <div class="fc-title">Request a free consultation</div>
        <p class="fc-sub">Tell us about your project and add photos if you have them. We'll call you within 24 hours to talk it through.</p>
        <div class="jobber-embed">
          {JOBBER_EMBED}
        </div>
        <p class="form-note">Prefer to talk? <a href="tel:{PHONE_TEL}">Call</a> or <a href="sms:{PHONE_TEL}">text</a> {PHONE_DISP}.</p>
      </div>
    </div>
  </section>
{cta()}
</main>"""
    page("contact.html",
         head("Contact | DFC Home Improvement — Request a Free Consultation",
              "Request a free consultation with DFC Home Improvement. Call (703) 596-8375 or send your project details. Serving Northern Virginia, Richmond and Washington DC.",
              "contact"),
         body, "contact")

# ================================================================ PRIVACY POLICY
def build_privacy():
    updated = "June 1, 2026"
    body = f"""
<main id="top">
{page_head("Privacy Policy", "Privacy Policy", "How DFC Home Improvement collects, uses and protects the information you share with us.")}
  <section class="section--tight wrap">
    <div class="legal reveal">
      <p class="legal-updated">Last updated: {updated}</p>

      <p>DFC Home Improvement ("DFC," "we," "us" or "our") is a Class A licensed design-build general contractor serving Northern Virginia, Washington DC and Richmond. This Privacy Policy explains what information we collect, how we use it, and the choices you have when you visit <a href="https://www.dfchomeimprovement.com">dfchomeimprovement.com</a>, contact us, or respond to our advertisements on platforms such as Facebook and Instagram.</p>

      <h2>Information we collect</h2>
      <p><strong>Information you provide.</strong> When you submit our consultation request form, respond to a Facebook or Instagram lead ad, call or text us, or email us, we collect the details you share — typically your name, phone number, email address, project address or service area, and a description of the work you're considering.</p>
      <p><strong>Information collected automatically.</strong> Like most websites, our site and its providers may automatically receive standard technical data such as your IP address, browser and device type, and the pages you view. Our pages load Google Fonts and an embedded map, which may receive your IP address as part of delivering those features.</p>
      <p><strong>Advertising data.</strong> If you engage with our ads on Meta platforms (Facebook, Instagram) or Google, those platforms and any advertising tools we use (such as the Meta Pixel or conversion tracking) may collect information about your interaction with the ad and our site, and share lead or aggregated information with us.</p>

      <h2>How we use your information</h2>
      <ul>
        <li>Respond to your inquiry and schedule a consultation or estimate</li>
        <li>Prepare quotes and provide the construction, renovation and design services you request</li>
        <li>Communicate with you about your project, including follow-up by phone, text or email</li>
        <li>Operate, maintain and improve our website and services</li>
        <li>Measure and improve the performance of our advertising</li>
        <li>Comply with legal obligations and protect our rights</li>
      </ul>

      <h2>How we share information</h2>
      <p>We do <strong>not</strong> sell your personal information. We share it only as needed to run our business:</p>
      <ul>
        <li><strong>Service providers</strong> that help us operate — for example our CRM and quoting system (Jobber), our web-form and email delivery provider (FormSubmit), our website host (Railway), and our email provider (Google Workspace).</li>
        <li><strong>Advertising platforms</strong> (Meta, Google) when you reach us through their lead or advertising tools.</li>
        <li><strong>Legal and safety reasons</strong> — when required by law or to protect our rights, our customers or the public.</li>
      </ul>

      <h2>Third-party services</h2>
      <p>Some tools and features we use are operated by third parties with their own privacy policies:</p>
      <ul>
        <li>Meta (Facebook / Instagram) — <a href="https://www.facebook.com/privacy/policy/" target="_blank" rel="noopener">facebook.com/privacy/policy</a></li>
        <li>Google — <a href="https://policies.google.com/privacy" target="_blank" rel="noopener">policies.google.com/privacy</a></li>
        <li>Jobber — <a href="https://getjobber.com/privacy-policy/" target="_blank" rel="noopener">getjobber.com/privacy-policy</a></li>
        <li>FormSubmit — <a href="https://formsubmit.co/" target="_blank" rel="noopener">formsubmit.co</a></li>
      </ul>

      <h2>Cookies &amp; tracking technologies</h2>
      <p>We and our advertising partners may use cookies, pixels and similar technologies to operate the site and to understand and improve ad performance. You can control cookies through your browser settings, and manage ad personalization through <a href="https://www.facebook.com/adpreferences" target="_blank" rel="noopener">Meta's ad preferences</a>, <a href="https://adssettings.google.com" target="_blank" rel="noopener">Google's ad settings</a>, and the industry opt-out tools at <a href="https://optout.aboutads.info" target="_blank" rel="noopener">optout.aboutads.info</a>.</p>

      <h2>Data retention</h2>
      <p>We keep your information for as long as needed to respond to your request, provide our services, and meet legal, tax and recordkeeping requirements. You may ask us to delete information we are not required to retain.</p>

      <h2>Your choices &amp; rights</h2>
      <p>You can opt out of marketing messages at any time by asking us to stop contacting you or replying "STOP" to a text. Depending on where you live — including Virginia residents under the Virginia Consumer Data Protection Act — you may have the right to access, correct or delete your personal information, or to opt out of certain processing. To make a request, contact us using the details below and we will respond as required by applicable law.</p>

      <h2>Data security</h2>
      <p>We take reasonable measures to protect your information. However, no method of transmission over the internet or electronic storage is completely secure, and we cannot guarantee absolute security.</p>

      <h2>Children's privacy</h2>
      <p>Our website and services are intended for adults. We do not knowingly collect personal information from children under 13.</p>

      <h2>Links to other sites</h2>
      <p>Our site may link to third-party websites. We are not responsible for the privacy practices of those sites and encourage you to review their policies.</p>

      <h2>Changes to this policy</h2>
      <p>We may update this Privacy Policy from time to time. When we do, we'll revise the "Last updated" date above, and material changes will be posted on this page.</p>

      <h2>Contact us</h2>
      <p>If you have questions about this Privacy Policy or your information, contact:</p>
      <p><strong>DFC Home Improvement</strong><br>
      Phone / Text: <a href="tel:+17035968375">(703) 596-8375</a><br>
      Email: <a href="mailto:admin@dfchomeimprovement.com">admin@dfchomeimprovement.com</a><br>
      Service area: Northern Virginia · Washington DC · Richmond</p>
    </div>
  </section>
{cta()}
</main>"""
    page("privacy.html",
         head("Privacy Policy | DFC Home Improvement",
              "How DFC Home Improvement collects, uses and protects your information across our website and our Facebook and Instagram advertising.",
              "privacy"),
         body, "privacy")

# ================================================================ TERMS OF SERVICE
def build_terms():
    updated = "June 1, 2026"
    body = f"""
<main id="top">
{page_head("Terms of Service", "Terms of Service", "The terms that govern your use of our website and our estimates, quotes and communications.")}
  <section class="section--tight wrap">
    <div class="legal reveal">
      <p class="legal-updated">Last updated: {updated}</p>

      <p>These Terms of Service ("Terms") govern your access to and use of the website at <a href="https://www.dfchomeimprovement.com">dfchomeimprovement.com</a> (the "Site") and your interactions with DFC Home Improvement ("DFC," "we," "us" or "our"), a Class A licensed design-build general contractor serving Northern Virginia, Washington DC and Richmond. By using the Site, requesting an estimate, or communicating with us, you agree to these Terms. If you do not agree, please do not use the Site.</p>

      <h2>Use of our website</h2>
      <p>You may use the Site for lawful, personal and non-commercial purposes — to learn about our services, view our work, and request a consultation. You agree not to misuse the Site, attempt to gain unauthorized access to it, disrupt its operation, or use it to violate any applicable law. The Site, its content, layout, logos and photography are owned by DFC or our licensors and are protected by intellectual-property laws; you may not copy, reproduce or republish them without our written permission.</p>

      <h2>Estimates, proposals and quotes</h2>
      <p>Information on the Site — including service descriptions, project galleries and any pricing references — is provided for general information only and does not constitute an offer, a quote, or a binding contract. Any budget figure or "starting at" range we mention is an estimate, not a fixed price.</p>
      <p>A binding agreement is created only when DFC issues a written quote or proposal for your specific project and that document is accepted and signed by you. Quotes are valid for the period stated on them (and otherwise for 30 days) and may be revised if the scope, site conditions, selections, or material costs change. The signed quote or contract, together with any written change orders, governs the work — and in the event of any conflict with these Terms, that signed document controls.</p>

      <h2>Scheduling and site access</h2>
      <p>Consultations, evaluations and project schedules are arranged by appointment and may be affected by weather, permitting, inspections, material availability, and circumstances beyond our control. You agree to provide safe and reasonable access to the project site so we can perform the agreed work.</p>

      <h2>Communications and text-message consent</h2>
      <p>When you give us your phone number — for example by submitting our consultation form, responding to one of our ads, or contacting us — you agree that we may contact you by phone call, text message (SMS) and email about your inquiry, your project, scheduling, and quotes. Message and data rates may apply, and message frequency varies. You can opt out of text messages at any time by replying <strong>STOP</strong>, or ask us to stop contacting you, and we will honor your request. How we handle the information you share is described in our <a href="privacy.html">Privacy Policy</a>.</p>

      <h2>Third-party links and platforms</h2>
      <p>The Site and our advertising may link to or operate through third-party platforms — such as Jobber, Google, Facebook and Instagram — each with its own terms and privacy policies. We are not responsible for the content, products or practices of those third parties, and your use of their services is governed by their terms.</p>

      <h2>Disclaimers</h2>
      <p>The Site and its content are provided "as is" and "as available" without warranties of any kind, whether express or implied, including any implied warranties of merchantability, fitness for a particular purpose, or non-infringement. We do not warrant that the Site will be uninterrupted, error-free, or free of harmful components. This section concerns your use of the Site; the warranties for any construction work we perform are set out in your signed contract.</p>

      <h2>Limitation of liability</h2>
      <p>To the fullest extent permitted by law, DFC and its owners, employees and contractors will not be liable for any indirect, incidental, special, consequential or punitive damages, or any loss of data, arising out of or relating to your use of the Site. Nothing in these Terms limits any liability that cannot be limited under applicable law.</p>

      <h2>Indemnification</h2>
      <p>You agree to indemnify and hold harmless DFC from any claims, damages or expenses arising out of your misuse of the Site or your violation of these Terms or any applicable law.</p>

      <h2>Governing law</h2>
      <p>These Terms are governed by the laws of the Commonwealth of Virginia, without regard to its conflict-of-laws rules. Any dispute relating to the Site or these Terms will be subject to the exclusive jurisdiction of the state and federal courts located in Virginia.</p>

      <h2>Changes to these Terms</h2>
      <p>We may update these Terms from time to time. When we do, we'll revise the "Last updated" date above, and the updated Terms take effect when posted on this page. Your continued use of the Site after changes are posted means you accept the revised Terms.</p>

      <h2>Contact us</h2>
      <p>If you have questions about these Terms, contact:</p>
      <p><strong>DFC Home Improvement</strong><br>
      Phone / Text: <a href="tel:{PHONE_TEL}">{PHONE_DISP}</a><br>
      Email: <a href="mailto:{EMAIL}">{EMAIL}</a><br>
      Service area: Northern Virginia · Washington DC · Richmond</p>
    </div>
  </section>
{cta()}
</main>"""
    page("terms.html",
         head("Terms of Service | DFC Home Improvement",
              "The terms that govern your use of the DFC Home Improvement website, our estimates and quotes, and how we communicate with you.",
              "terms"),
         body, "terms")

# ================================================================ OUR PROCESS
def build_process():
    DESC = ("See how a DFC project moves from a tired, dated space to a finished room you love — with a "
            "photoreal 3D design in between, so you can shape every decision before we build.")

    steps = [
        ("01", "Listen &amp; plan",
         "We start with your goals, how you live in the space and a realistic budget direction — no pressure and no guesswork."),
        ("02", "Design in 3D",
         "We model your project in photoreal 3D, so you can walk the space, test finishes and adjust the layout before anything is ordered or demolished."),
        ("03", "Build &amp; adapt",
         "Our licensed, insured crews build it — and because it's your home, we adapt along the way: a different island, a warmer finish, one more window."),
    ]
    steps_html = "\n".join(
        f'''        <div class="proc-step reveal d{i}"><div class="ps-no">{n}</div><h3>{t}</h3><p>{b}</p></div>'''
        for i, (n, t, b) in enumerate(steps, 1))

    TAG = {"before": ("Before", "", "before renovation"),
           "3d": ("3D Design", " stage-tag--design", "3D design rendering"),
           "final": ("Finished", " stage-tag--final", "finished project")}

    def proc_block(room, title, desc, stages):
        # stages: ordered list of (kind, filename), kind in before | 3d | final
        figs = "\n".join(
            f'''        <figure class="proc-stage">
          <span class="stage-tag{TAG[k][1]}">{TAG[k][0]}</span>
          <img src="assets/process/{fn}" alt="{html.escape(title)} — {TAG[k][2]} by DFC Home Improvement" loading="lazy">
        </figure>''' for k, fn in stages)
        ncols = "2" if len(stages) == 2 else "3"
        return f'''  <article class="proc reveal">
    <div class="proc-head">
      <p class="eyebrow">{html.escape(room)}</p>
      <h2>{html.escape(title)}</h2>
      <p class="proc-desc">{html.escape(desc)}</p>
    </div>
    <div class="proc-stages proc-stages--{ncols}">
{figs}
    </div>
  </article>'''

    featured = [
        ("Kitchen · 218 15th Street, Washington DC", "White & Navy Chef's Kitchen",
         "A closed-in layout opened into a bright white-and-navy kitchen anchored by a marble waterfall island. We rendered it in 3D first, so the homeowners could weigh island size, cabinet color and pendant placement before a single cabinet was ordered.",
         [("before", "p06-before.jpg"), ("3d", "p06-3d.jpg"), ("final", "p06-final.jpg")]),
        ("Kitchen · East Marshall, Richmond", "Warm Shaker Kitchen",
         "Designed in 3D as a crisp white kitchen with a marble waterfall island — then, when the owners wanted more warmth, we swapped in a wood butcher-block island. Same layout, adapted to them. That flexibility is the whole point of designing first.",
         [("before", "p04-before.jpg"), ("3d", "p04-3d.jpg"), ("final", "p04-final.jpg"), ("final", "p04-final-2.jpg")]),
        ("Kitchen", "Classic White & Gray Kitchen",
         "Our signature pairing — white perimeter cabinets, a soft-gray island and warm wood floors under elegant pendants. We modeled the kitchen in 3D so the family could test the island size and the open flow to the dining area before building.",
         [("before", "p09-before.jpg"), ("3d", "p09-3d.jpg"), ("3d", "p09-3d-2.jpg"),
          ("final", "p09-final.jpg"), ("final", "p09-final-2.jpg"), ("final", "p09-final-3.jpg")]),
        ("Kitchen · Monteiro Ave, Richmond", "Geometric Backsplash Kitchen",
         "A dated, closed-off kitchen reimagined with white shaker cabinets, a charcoal island and a bold black-and-white geometric backsplash. The 3D settled the island, backsplash and dining flow before demolition ever began.",
         [("before", "p01-before.jpg"), ("3d", "p01-3d.jpg"), ("3d", "p01-3d-2.jpg"),
          ("final", "p01-final.jpg"), ("final", "p01-final-2.jpg"), ("final", "p01-final-3.jpg")]),
        ("Bathroom", "Arched-Mirror Spa Bath",
         "Twin arched mirrors, warm brass fixtures and a frameless glass shower — planned down to the sconce placement in the 3D, then built to match.",
         [("before", "p08-before.jpg"), ("3d", "p08-3d.jpg"), ("final", "p08-final.jpg")]),
        ("Bathroom · Monteiro Ave, Richmond", "Marble Spa Bath",
         "A cramped bath rebuilt as a serene marble spa with a freestanding soaking tub, brushed-brass fixtures and a glass walk-in shower — rendered in 3D so the marble, tub and fixtures were locked in before the first tile went up.",
         [("before", "p02-before.jpg"), ("3d", "p02-3d.jpg"), ("3d", "p02-3d-2.jpg"),
          ("final", "p02-final.jpg"), ("final", "p02-final-2.jpg")]),
        ("Living Room · 218 15th Street, Washington DC", "Open-Concept Great Room",
         "A warm wood-slat feature wall, a linear fireplace and floating shelves — modeled in 3D so the proportions and millwork felt right long before framing began.",
         [("before", "p07-before.jpg"), ("3d", "p07-3d.jpg"), ("final", "p07-final.jpg")]),
        ("Whole-Home · Exterior", "Farmhouse Exterior Transformation",
         "A tired facade reimagined as a bright farmhouse with a covered porch. The 3D let the owners choose siding, trim and rooflines with confidence before the first board went up.",
         [("before", "p10-before.jpg"), ("3d", "p10-3d.jpg"), ("final", "p10-final.jpg")]),
    ]
    more = [
        ("Kitchen", "Two-Tone Galley Kitchen",
         "A tight galley made bright and efficient with white upper cabinets, soft-gray bases and a full stainless suite.",
         [("before", "p03-before.jpg"), ("final", "p03-final.jpg")]),
        ("Bathroom", "Freestanding-Tub Retreat",
         "A full gut renovation into a calm marble bath with a sculptural freestanding tub and twin rain showers.",
         [("before", "p05-before.jpg"), ("final", "p05-final.jpg")]),
        ("Kitchen", "Marble & Brass Kitchen",
         "An elegant cream kitchen finished with marble counters, a sculptural brass bridge faucet and a professional range.",
         [("before", "p11-before.jpg"), ("final", "p11-final.jpg")]),
        ("Bathroom", "Warm Marble Bath",
         "Warm cream marble, brushed-gold fixtures and a custom double vanity for an everyday-luxury bathroom.",
         [("before", "p12-before.jpg"), ("final", "p12-final.jpg")]),
    ]
    featured_html = "\n".join(proc_block(r, t, d, st) for r, t, d, st in featured)
    more_html = "\n".join(proc_block(r, t, d, st) for r, t, d, st in more)

    body = f"""
<main id="top">
{page_head("Our Process", "Our Process", DESC)}
  <section class="section bg-sage">
    <div class="wrap">
      <div class="split split--center">
        <div class="reveal">
          <p class="eyebrow">How we work</p>
          <h2>From first idea to finished room — you see it before we build it.</h2>
        </div>
        <div class="body reveal d1">
          <p>Every DFC project follows the same path: we listen, we design, then we build. Before demolition starts, we create a photoreal 3D model of your space — so you can see the finished result and change your mind while it's still just pixels.</p>
          <p>Below are real DFC projects shown stage by stage. And because it's your home, the plan flexes to fit you at every step of the way.</p>
        </div>
      </div>
      <div class="proc-steps">
{steps_html}
      </div>
    </div>
  </section>

  <section class="section--tight wrap">
    <div class="head-row">
      <div class="reveal"><p class="eyebrow">Before · 3D Design · Finished</p><h2>The full journey, project by project.</h2></div>
      <p class="h-right reveal d1">Each project reads left to right — the space before, the 3D design we created, and the finished room we built.</p>
    </div>
    <div class="proc-legend reveal">
      <span class="pl"><span class="dot"></span> Before</span>
      <span class="pl"><span class="dot design"></span> 3D design</span>
      <span class="pl"><span class="dot final"></span> Finished</span>
    </div>
{featured_html}
  </section>

  <section class="section--tight wrap" style="padding-top:0">
    <div class="head-row">
      <div class="reveal"><p class="eyebrow">More transformations</p><h2>Before &amp; after, the DFC way.</h2></div>
      <p class="h-right reveal d1">A few more spaces taken from dated to done — demolished, rebuilt and finished by one accountable team.</p>
    </div>
{more_html}
  </section>
{cta()}
</main>"""
    page("our-process.html",
         head("Our Process | DFC Home Improvement — Before, 3D Design & Finished",
              DESC, "process"),
         body, "process")

# ================================================================ AI KITCHEN INSPIRATION
# The wizard's look lives in assets/css/ai-tool.css and its behaviour in
# assets/js/ai-tool.js; the server side is api/public/ai.php (dfc-api).
# Examples at the bottom of the AI tool page, so homeowners can see what each
# choice looks like before they pick it. One real kitchen (assets/process/
# p04-before.jpg) remodeled once per option; source files and prompts in
# Projects/DFC Home Improvement/style-examples/. Names must match OPTIONS in
# assets/js/ai-tool.js.
AI_STYLE_EXAMPLES = [
    ("Transitional", "transitional",
     "The best of classic and modern: Shaker cabinets, soft neutral colors and simple, clean details that never go out of style."),
    ("Modern Farmhouse", "modern-farmhouse",
     "White cabinets with black accents, a farmhouse sink, open wood shelves and warm, lived-in character."),
    ("Classic Traditional", "classic-traditional",
     "Rich wood cabinetry, detailed moldings, granite and elegant fixtures for a timeless, formal look."),
    ("Contemporary", "contemporary",
     "Sleek flat cabinets, little to no hardware, bold contrast and clean lines throughout."),
    ("Warm Minimal", "warm-minimal",
     "Light wood, soft whites and natural textures, with almost nothing on display. Calm and uncluttered."),
    ("Coastal", "coastal",
     "Bright whites, soft blues, light floors and natural rattan for an airy, relaxed feel."),
]
AI_PALETTE_EXAMPLES = [
    ("Warm Neutrals", "warm-neutrals", ("#efe6d8", "#d9c9b3", "#b8a48c", "#b08d57"),
     "Creamy whites, soft beige and taupe, warmed up with brass."),
    ("Crisp White", "crisp-white", ("#ffffff", "#eeeeea", "#c9ccd0", "#1f1f1f"),
     "Bright white from top to bottom, with a few dark accents."),
    ("Cool Grays", "cool-grays", ("#e6e8ea", "#b9bec4", "#8d939a", "#5e646b"),
     "Soft grays, white stone and brushed nickel."),
    ("Deep and Moody", "deep-and-moody", ("#1f3d33", "#23324a", "#2b2b2d", "#b58a4c"),
     "Rich green, navy or charcoal cabinets with warm brass."),
    ("Earthy and Natural", "earthy-and-natural", ("#b98552", "#9aa58a", "#c4714f", "#d8cfc0"),
     "Natural wood, sage green, terracotta and stone."),
    ("Two Tone Contrast", "two-tone-contrast", ("#f7f6f2", "#22314f", "#e7e3db", "#b08d57"),
     "Light upper cabinets with a darker base and island."),
]

def ai_examples():
    ZOOM = ('<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" '
            'stroke-linejoin="round"><path d="M15 3h6v6M9 21H3v-6M21 3l-7 7M3 21l7-7"/></svg>')
    def card(kind, name, slug, desc, swatches=()):
        src = f"assets/img/ai-examples/{kind}-{slug}"
        sw = ""
        if swatches:
            sw = ('<span class="aip-ex-sw" aria-hidden="true">'
                  + "".join(f'<i style="background:{c}"></i>' for c in swatches) + "</span>")
        what = "style" if kind == "style" else "color palette"
        return f"""
        <figure class="aip-ex-card">
          <button type="button" class="aip-ex-img" data-full="{src}-1600.jpg?v={ASSET_VER}" aria-label="Enlarge the {name} example"><img src="{src}-800.jpg?v={ASSET_VER}" srcset="{src}-480.jpg?v={ASSET_VER} 480w, {src}-800.jpg?v={ASSET_VER} 800w" sizes="(max-width: 560px) 46vw, (max-width: 980px) 45vw, 390px" width="800" height="600" loading="lazy" alt="Kitchen example with the {name} {what}"><span class="aip-ex-zoom" aria-hidden="true">{ZOOM}</span></button>
          <figcaption><span class="aip-ex-name">{name}{sw}</span><p>{desc}</p></figcaption>
        </figure>"""
    styles = "".join(card("style", n, s, d) for n, s, d in AI_STYLE_EXAMPLES)
    palettes = "".join(card("palette", n, s, d, sw) for n, s, sw, d in AI_PALETTE_EXAMPLES)
    return f"""
  <section class="section aip-ex" id="style-examples">
    <div class="wrap">
      <div class="head-row">
        <div class="reveal"><p class="eyebrow">Style guide</p><h2>See each style before you choose.</h2></div>
        <p class="h-right reveal d1">Each example is a full kitchen designed in that style or color palette, so you can picture the finished look. Pick the one that feels most like home.</p>
      </div>
      <div class="aip-ex-group reveal">
        <h3 class="aip-ex-title">Design styles</h3>
        <div class="aip-ex-grid">{styles}
        </div>
      </div>
      <div class="aip-ex-group reveal">
        <h3 class="aip-ex-title">Color palettes</h3>
        <div class="aip-ex-grid">{palettes}
        </div>
      </div>
      <div class="aip-ex-foot">
        <p>Examples created with AI to show each look. Your design follows the layout of your own kitchen.</p>
        <a class="btn btn--sage" href="#tool">Try it with your kitchen {ARROW}</a>
      </div>
    </div>
  </section>
  <div class="lightbox" id="aipLb" aria-hidden="true" role="dialog" aria-label="Style guide example">
    <button class="lb-close" id="aipLbClose" aria-label="Close">✕</button>
    <button class="lb-nav lb-prev" id="aipLbPrev" aria-label="Previous">‹</button>
    <img id="aipLbImg" src="" alt="">
    <button class="lb-nav lb-next" id="aipLbNext" aria-label="Next">›</button>
    <div class="lb-cap" id="aipLbCap"></div>
  </div>"""

# Sits right under the wizard, so people who would never scroll down still
# find the style guide. Hidden on the result step (data-step="3").
def ai_guide_teaser():
    down = ('<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" '
            'stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14M6 13l6 6 6-6"/></svg>')
    thumbs = "".join(f'<img src="assets/img/ai-examples/style-{s}-240.jpg?v={ASSET_VER}" width="240" height="180" alt="" title="{n}">'
                     for n, s, _ in AI_STYLE_EXAMPLES)
    return f"""
          <a class="aip-guide" href="#style-examples">
            <span class="aip-guide-copy">
              <b>Not sure where to start?</b>
              <span>See our style guide below for an example of every design style and color palette.</span>
              <span class="aip-guide-cta">View the style guide {down}</span>
            </span>
            <span class="aip-guide-thumbs" aria-hidden="true">{thumbs}</span>
          </a>"""

def build_ai_tool():
    up = ('<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" '
          'stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/>'
          '<line x1="12" y1="3" x2="12" y2="15"/></svg>')
    body = f"""
<main id="top">
{page_head("AI Kitchen Inspiration", "See your kitchen, reimagined.",
           "Upload a photo of your kitchen as it looks today, choose the finishes you love, and see it remodeled in seconds. Free, with nothing to install.")}
  <section class="aip" id="tool">
    <div class="wrap">
      <div class="aip-grid">
        <div class="aip-main" data-step="1">
        <div class="aip-card">
          <div class="aip-steps">
            <div class="aip-step active" data-step="1"><span class="dot">1</span><span class="lbl">Your space</span></div>
            <div class="aip-line" data-line="1"><i></i></div>
            <div class="aip-step" data-step="2"><span class="dot">2</span><span class="lbl">Your style</span></div>
            <div class="aip-line" data-line="2"><i></i></div>
            <div class="aip-step" data-step="3"><span class="dot">3</span><span class="lbl">Your remodel</span></div>
          </div>

          <!-- 1. the photo -->
          <div class="aip-panel show" data-panel="1">
            <div class="aip-drop" id="aipDrop" role="button" tabindex="0" aria-label="Add a photo of your kitchen">
              {up}
              <b>Add a photo of your kitchen</b>
              <p>Stand back far enough to get the cabinets and counters in the frame.</p>
              <span class="aip-choose">Choose a photo</span>
              <input type="file" id="aipFile" accept="image/*" hidden>
            </div>
            <div class="aip-preview" id="aipPreview">
              <img id="aipPreviewImg" alt="The kitchen you uploaded">
              <span class="aip-change" id="aipChange">Use a different photo</span>
            </div>
            <div class="aip-actions">
              <button class="btn btn--sage" id="aipToStyle" disabled>Continue to style {ARROW}</button>
            </div>
          </div>

          <!-- 2. the finishes -->
          <div class="aip-panel" data-panel="2">
            <div class="aip-panel-head">
              <div class="aip-progress">
                <div class="aip-progress-row"><span id="aipCount">0 of 6 chosen</span><b id="aipPct">0%</b></div>
                <div class="aip-bar"><i id="aipFill"></i></div>
              </div>
              <label class="aip-adv" title="Type your own answers instead of choosing from the lists">
                <input type="checkbox" id="aipAdv">
                <span class="aip-track"><span class="aip-thumb"></span></span>
                <span>Advanced <em>(type your own)</em></span>
              </label>
            </div>
            <a class="aip-ex-link" href="#style-examples">Not sure what a style or palette looks like? See examples</a>
            <div class="aip-fields" id="aipGrid"></div>
            <div class="aip-notes" id="aipNotesWrap" hidden>
              <label class="aip-lab" for="aipNotes">Anything else</label>
              <textarea id="aipNotes" placeholder="Must-keep features, a material you have your heart set on, a look you are after"></textarea>
            </div>
            <div class="aip-actions">
              <button class="btn" id="aipBack">Back</button>
              <button class="btn btn--sage" id="aipGo" disabled>Choose 6 to continue</button>
            </div>
          </div>

          <!-- 3. the result -->
          <div class="aip-panel" data-panel="3">
            <div class="aip-loading" id="aipLoading">
              <div class="aip-spin"></div>
              <h3>Designing your new kitchen</h3>
              <p>This usually takes about twenty seconds. Please keep this page open.</p>
              <div class="aip-err" id="aipErr"></div>
            </div>
            <div class="aip-result" id="aipResult">
              <h2>Your kitchen, reimagined</h2>
              <p class="sub">Drag the handle to compare it with the photo you started from.</p>
              <div class="aip-ba" id="aipBa">
                <img id="aipAfter" alt="Your kitchen with the finishes you chose">
                <div class="aip-before"><img id="aipBefore" alt="Your kitchen today"></div>
                <span class="aip-tag l">Before</span>
                <span class="aip-tag r">After</span>
                <div class="aip-div" id="aipDiv"><span class="aip-handle"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="10 7 5 12 10 17"/><polyline points="14 7 19 12 14 17"/></svg></span></div>
                <a class="aip-open" id="aipOpen" target="_blank" rel="noopener"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg> Open full size</a>
              </div>
              <button class="btn btn--sage aip-cta" id="aipSendOpen">Send this design to DFC {ARROW}</button>
              <span class="aip-restart" id="aipRestart">Start again with a different photo</span>

              <div class="aip-send" id="aipSend">
                <h3>Send your design to us</h3>
                <p>We will look at what you put together and call you within 24 hours to talk through what it would take in your home.</p>
                <form class="aip-form" id="aipForm" novalidate>
                  <input type="text" id="aipName" placeholder="Your name" required autocomplete="name" aria-label="Your name">
                  <input type="tel" id="aipPhone" placeholder="Phone" required autocomplete="tel" aria-label="Phone">
                  <input class="full" type="email" id="aipEmail" placeholder="Email" required autocomplete="email" aria-label="Email">
                  <input class="full" type="text" id="aipAddress" placeholder="Project address or ZIP code" required autocomplete="street-address" aria-label="Project address or ZIP code">
                  <div class="aip-hp" aria-hidden="true"><input type="text" id="aipHoney" tabindex="-1" autocomplete="off"></div>
                  <button type="submit" class="btn btn--sage" id="aipSubmit">Send my design</button>
                  <p class="aip-status" id="aipStatus" role="status"></p>
                </form>
              </div>
            </div>
          </div>
        </div>
{ai_guide_teaser()}
        </div>

        <aside class="aip-aside">
          <div class="aip-box">
            <h2>How it works</h2>
            <ol class="aip-how">
              <li><span class="n">1</span><div><b>Add a photo</b><p>Your kitchen exactly as it is today. No tidying required.</p></div></li>
              <li><span class="n">2</span><div><b>Pick your finishes</b><p>Six quick choices, or switch on Advanced and describe it in your own words.</p></div></li>
              <li><span class="n">3</span><div><b>See it remodeled</b><p>Same room, same layout, new finishes. Compare it side by side.</p></div></li>
              <li><span class="n">4</span><div><b>Send it to us</b><p>Love where it landed? Send it over and we will show you how to make it real.</p></div></li>
            </ol>
          </div>
          <div class="aip-note">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
            <div>
              <b>A starting point for ideas</b>
              <p>Your design is a picture of the possibilities. Send it to us and our Class A licensed design-build team will show you what is possible in your kitchen, with photoreal 3D design and real pricing.</p>
            </div>
          </div>
          <div class="aip-box aip-talk">
            <h2>Rather talk it through?</h2>
            <p>A quick call with our team will answer your questions about cost, timing and what your kitchen can become.</p>
            <div class="row">
              <a class="btn btn--sage" href="tel:{PHONE_TEL}">Call</a>
              <a class="btn" href="sms:{PHONE_TEL}">Text</a>
            </div>
          </div>
        </aside>
      </div>
    </div>
  </section>
{ai_examples()}
{cta()}
</main>
<script src="assets/js/ai-tool.js?v={ASSET_VER}" defer></script>"""
    h = head("AI Kitchen Remodel Inspiration | See Your Kitchen Remodeled | DFC Home Improvement",
             "Upload a photo of your kitchen, choose your style and finishes, and see it remodeled in seconds with AI. Free from DFC Home Improvement, a Class A design-build contractor in Northern Virginia.",
             "tools")
    h = h.replace("</head>", f'<link rel="stylesheet" href="assets/css/ai-tool.css?v={ASSET_VER}">\n</head>', 1)
    page(AI_TOOL_PAGE, h, body, "tools")

if __name__ == "__main__":
    build_index()
    build_new_construction()
    build_renovations()
    build_portfolio()
    build_grouped("portfolio-kitchens.html", "Kitchens",
                  "Custom kitchen remodels and new builds across Northern Virginia, Washington DC and Richmond — grouped by style.",
                  KITCHEN_GROUPS)
    build_grouped("portfolio-bathrooms.html", "Bathrooms",
                  "Spa-style baths, custom tile showers and finish work — explored project by project.",
                  BATH_GROUPS)
    build_grouped("portfolio-3d.html", "3D Designs",
                  "Photoreal 3D renderings we create so you can see your project before we build it — explored project by project.",
                  THREED_GROUPS)
    build_category("Whole-Home Renovations", "portfolio-wholehome.html", "Whole-Home Renovations",
                   "Full-home transformations — living spaces, additions and finishes carried out end to end.")
    build_about()
    build_process()
    build_contact()
    build_privacy()
    build_terms()
    build_ai_tool()
    # remove the old services page if present
    old = os.path.join(ROOT, "services.html")
    if os.path.exists(old): os.remove(old); print("removed services.html")
    print("done.")
