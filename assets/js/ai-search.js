/* DFC Home Improvement: "Ask anything" AI search in the header.
   Any [data-ai-open] button (the header pill, and the compact header's icon) opens a panel
   under it: a question bar with voice input, example questions, and the answer with a link
   to read more and a free consultation button. Answers come from /api/ask, which only uses
   DFC's own website. Ported from the McManus Kitchen and Bath build, in DFC's design. */
(function () {
  "use strict";
  if (window.__dfcAskInit) return;
  window.__dfcAskInit = true;

  var ENDPOINT = "/api/ask";
  var PHONE = "(703) 596-8375";
  var PROMPT = window.matchMedia("(max-width: 600px)").matches ? "Ask our AI anything" : "Ask our AI any question about your project";
  var EXAMPLES = [
    "What does a kitchen remodel cost?",
    "How does design-build work?",
    "Can I see my design in 3D first?",
    "Do you offer financing?"
  ];

  var triggers = [].slice.call(document.querySelectorAll("[data-ai-open]"));
  if (!triggers.length) return;

  var esc = function (s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
    });
  };
  var ARROW = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';
  var SPARK = '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M11 2c0 4.5-3 7.5-7.5 7.5 4.5 0 7.5 3 7.5 7.5 0-4.5 3-7.5 7.5-7.5C14 9.5 11 6.5 11 2z"/><path d="M19.5 14c0 2.2-1.3 3.5-3.5 3.5 2.2 0 3.5 1.3 3.5 3.5 0-2.2 1.3-3.5 3.5-3.5-2.2 0-3.5-1.3-3.5-3.5z"/></svg>';
  var MIC = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2a3 3 0 0 0-3 3v7a3 3 0 0 0 6 0V5a3 3 0 0 0-3-3z"/><path d="M19 10v2a7 7 0 0 1-14 0v-2M12 19v3"/></svg>';
  var CAL = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>';

  /* ---------- the panel ---------- */
  var pop = document.createElement("div");
  pop.className = "ask-pop";
  pop.id = "askPop";
  pop.setAttribute("role", "dialog");
  pop.setAttribute("aria-label", "Ask DFC Home Improvement");
  pop.hidden = true;
  pop.innerHTML =
    '<span class="ap-tail" aria-hidden="true"></span><div class="ap-body">' +
    '<div class="ap-head"><p class="ap-intro">Ask anything about remodeling, <span class="accent">our process</span> or financing.</p>' +
      '<button class="ap-close" type="button" aria-label="Close">&times;</button></div>' +
    '<form class="ap-form" autocomplete="off">' +
      '<span class="ap-spark">' + SPARK + '</span>' +
      '<input type="text" maxlength="500" placeholder="' + PROMPT + '" aria-label="' + PROMPT + '">' +
      '<button class="ap-mic" type="button" aria-label="Ask with your voice" hidden>' + MIC + '</button>' +
      '<button class="ap-send" type="submit" aria-label="Ask">' + ARROW + '</button>' +
    '</form>' +
    '<div class="ap-answer" aria-live="polite" hidden></div>' +
    '<div class="ap-chips-wrap"><p class="ap-chips-lbl">Popular questions</p><div class="ap-chips"></div></div>' +
    '<p class="ap-note">Answers come from DFC Home Improvement\'s website.</p></div>';
  document.body.appendChild(pop);

  var tail = pop.querySelector(".ap-tail");
  var body = pop.querySelector(".ap-body");
  var form = pop.querySelector(".ap-form");
  var input = form.querySelector("input");
  var send = form.querySelector(".ap-send");
  var mic = form.querySelector(".ap-mic");
  var answer = pop.querySelector(".ap-answer");
  var chipsWrap = pop.querySelector(".ap-chips-wrap");
  var chipsLbl = pop.querySelector(".ap-chips-lbl");
  var chips = pop.querySelector(".ap-chips");

  function setChips(list, label) {
    chips.innerHTML = list.map(function (q) {
      return '<button type="button" class="ap-chip">' + esc(q) + "</button>";
    }).join("");
    chipsLbl.textContent = label;
    chipsWrap.hidden = !list.length;
  }
  setChips(EXAMPLES, "Popular questions");

  /* ---------- open / close ---------- */
  var anchor = null, open = false;
  function place() {
    if (!anchor) return;
    var r = anchor.getBoundingClientRect();
    var vw = document.documentElement.clientWidth;
    var w = pop.offsetWidth;
    var left = Math.max(12, Math.min(r.left + r.width / 2 - w / 2, vw - w - 12));
    pop.style.left = left + "px";
    pop.style.top = (r.bottom + 14) + "px";
    body.style.maxHeight = (window.innerHeight - r.bottom - 26) + "px";
    tail.style.left = Math.max(18, Math.min(r.left + r.width / 2 - left - 8, w - 34)) + "px";
  }
  function openPop(trg) {
    anchor = trg;
    pop.hidden = false;
    open = true;
    place();
    requestAnimationFrame(function () { pop.classList.add("show"); });
    triggers.forEach(function (t) { t.setAttribute("aria-expanded", t === trg ? "true" : "false"); t.classList.toggle("is-on", t === trg); });
    setTimeout(function () { input.focus({ preventScroll: true }); }, 80);
    if (window.dfcTrack) window.dfcTrack("ai_search_open", { link_location: "header" }, "AISearchOpen");
  }
  function closePop() {
    if (!open) return;
    open = false;
    pop.classList.remove("show");
    triggers.forEach(function (t) { t.setAttribute("aria-expanded", "false"); t.classList.remove("is-on"); });
    setTimeout(function () { if (!open) pop.hidden = true; }, 220);
  }
  triggers.forEach(function (t) {
    t.setAttribute("aria-expanded", "false");
    t.setAttribute("aria-controls", "askPop");
    t.addEventListener("click", function (e) {
      e.stopPropagation();
      if (open && anchor === t) closePop(); else openPop(t);
    });
  });
  pop.querySelector(".ap-close").addEventListener("click", closePop);
  document.addEventListener("click", function (e) {
    if (!open || !e.target.isConnected) return;   // a chip re-rendered by its own click is not an outside click
    if (pop.contains(e.target) || triggers.some(function (t) { return t.contains(e.target); })) return;
    closePop();
  });
  document.addEventListener("keydown", function (e) { if (e.key === "Escape") closePop(); });
  window.addEventListener("resize", function () { if (open) place(); });
  window.addEventListener("scroll", function () { if (open) place(); }, { passive: true });

  /* ---------- asking ---------- */
  function echo(q) { return '<p class="ap-echo">You asked: <span>&ldquo;' + esc(q) + '&rdquo;</span></p>'; }
  function ask(q) {
    q = (q || "").trim();
    if (!q) { input.focus(); return; }
    input.value = "";
    input.placeholder = "Ask a follow-up question";
    send.classList.add("loading");
    answer.hidden = false;
    chipsWrap.hidden = true;
    answer.innerHTML = echo(q) + '<p class="ap-loading"><span class="ap-dots"><span></span><span></span><span></span></span> Thinking&hellip;</p>';
    place();
    if (window.dfcTrack) window.dfcTrack("ai_search_question", { link_location: "header" }, "AISearch");
    fetch(ENDPOINT, { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ question: q }) })
      .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
      .then(function (res) {
        if (!res.ok || !res.d.answer) throw new Error(res.d.error || "No answer");
        var d = res.d, more = (d.details || "").trim();
        var link = (d.links || [])[0];
        answer.innerHTML = echo(q) +
          '<p class="ap-lead">' + esc(d.answer) + "</p>" +
          (more ? '<p class="ap-more">' + esc(more) + "</p>" : "") +
          '<div class="ap-actions">' +
            '<a class="ap-book" href="/contact.html" data-ai-book>' + CAL + "Request a free consultation</a>" +
            (link ? '<a class="ap-read" href="' + esc(link.url) + '"><span><em>Read more:</em> ' + esc(String(link.title).split(" | ")[0]) + "</span>" + ARROW + "</a>" : "") +
          "</div>";
        setChips((d.suggestions || []).slice(0, 3), "Ask next");
      })
      .catch(function (err) {
        // the server's own message for limits ("Please wait a moment...") reads better than the generic one
        var m = err && err.name !== "TypeError" && err.message && !/^No answer|^Not allowed/.test(err.message) ? err.message : "";
        var msg = m ? esc(m) : "Sorry, we could not get an answer right now. Please try again, or call us at <strong>" + PHONE + "</strong>.";
        answer.innerHTML = echo(q) + '<p class="ap-lead ap-err">' + msg + "</p>";
        setChips(EXAMPLES, "Popular questions");
      })
      .then(function () { send.classList.remove("loading"); place(); });
  }
  form.addEventListener("submit", function (e) { e.preventDefault(); ask(input.value); });
  chips.addEventListener("click", function (e) {
    var b = e.target.closest(".ap-chip");
    if (b) ask(b.textContent);
  });
  answer.addEventListener("click", function (e) {
    if (e.target.closest("[data-ai-book]") && window.dfcTrack) window.dfcTrack("ai_search_consultation", { link_location: "ai_search" }, "AISearchConsultation");
  });

  /* ---------- voice input (only where the browser supports it) ---------- */
  var SR = window.SpeechRecognition || window.webkitSpeechRecognition;
  if (SR) {
    mic.hidden = false;
    var rec = new SR(), listening = false;
    rec.lang = "en-US";
    rec.interimResults = false;
    rec.maxAlternatives = 1;
    mic.addEventListener("click", function () {
      if (listening) { try { rec.stop(); } catch (e) {} return; }
      try { rec.start(); } catch (e) {}
    });
    var reset = function () { listening = false; mic.classList.remove("listening"); input.placeholder = PROMPT; };
    rec.onstart = function () { listening = true; mic.classList.add("listening"); input.placeholder = "Listening…"; };
    rec.onend = reset;
    rec.onerror = reset;
    rec.onresult = function (ev) {
      var t = ev.results && ev.results[0] && ev.results[0][0] && ev.results[0][0].transcript;
      if (t) ask(t);
    };
  }
})();
