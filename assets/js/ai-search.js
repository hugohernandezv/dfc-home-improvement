/* DFC Home Improvement: Smart Search ("Click here to ask anything.").
   Built from the Smart Search product (Desktop/Products/Smart Search), in DFC's own design.
   - Any [data-ai-open] button (the header pill, the compact header's icon) opens a panel under it:
     the question bar (with voice input), popular questions, and the answer.
   - Any <form data-ai-dock> on the page (the first row of the homepage FAQ) asks from the page;
     the same answer then opens right under that row. One answer, one conversation.
   - Under every answer: the free consultation button, ONE "Read more here" page, and a follow-up
     field that cycles through the common questions while it is empty.
   Answers come from /api/ask, which only uses DFC's own website. */
(function () {
  "use strict";
  if (window.__dfcAskInit) return;
  window.__dfcAskInit = true;

  var ENDPOINT = "/api/ask";
  var PHONE = "(703) 596-8375";
  var SMALL = window.matchMedia("(max-width: 600px)").matches;
  var PROMPT = SMALL ? "Ask our AI anything" : "Ask our AI any question about your project";
  var MORE_PROMPT = "Or ask your own question…";
  // what homeowners ask DFC most: the panel shows the first 4, the follow-up field cycles through all of them
  var COMMON_Q = [
    "What does a kitchen remodel cost?",
    "How does design-build work?",
    "Can I see my design in 3D first?",
    "Do you offer financing?",
    "Do you handle permits?",
    "What areas do you serve?"
  ];
  var reduce = window.matchMedia("(prefers-reduced-motion: reduce)").matches;

  var triggers = [].slice.call(document.querySelectorAll("[data-ai-open]"));
  var docks = [].slice.call(document.querySelectorAll("form[data-ai-dock]"));
  if (!triggers.length && !docks.length) return;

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
    '<div class="ap-examples"><p class="ap-chips-lbl">Popular questions</p><div class="ap-chips">' +
      COMMON_Q.slice(0, 4).map(function (q) { return '<button type="button" class="ap-chip">' + esc(q) + "</button>"; }).join("") +
    '</div></div>' +
    '<span class="ap-ans-home" hidden></span>' +
    '<p class="ap-note">Answers are generated from DFC Home Improvement\'s website.</p></div>';
  document.body.appendChild(pop);

  var tail = pop.querySelector(".ap-tail");
  var body = pop.querySelector(".ap-body");
  var form = pop.querySelector(".ap-form");
  var input = form.querySelector("input");
  var send = form.querySelector(".ap-send");
  var mic = form.querySelector(".ap-mic");
  var examples = pop.querySelector(".ap-examples");
  var ansHome = pop.querySelector(".ap-ans-home");

  /* ---------- the answer (one, shared by the panel and the page's FAQ row) ---------- */
  var ans = document.createElement("div");
  ans.className = "ap-answer";
  ans.hidden = true;
  var ansBody = document.createElement("div");
  ansBody.setAttribute("aria-live", "polite");
  var more = document.createElement("form");
  more.className = "ap-more";
  more.setAttribute("autocomplete", "off");
  more.innerHTML =
    '<div class="ap-more-field"><input type="text" maxlength="500" aria-label="Ask your own question"><span class="ap-more-ph" aria-hidden="true"></span></div>' +
    '<button type="submit" aria-label="Ask">' + ARROW + '</button>';
  ans.appendChild(ansBody);
  ans.appendChild(more);
  ansHome.parentNode.insertBefore(ans, ansHome);
  var moreInput = more.querySelector("input");
  var moreField = more.querySelector(".ap-more-field");
  var ph = more.querySelector(".ap-more-ph");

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
    if (ans.parentNode !== body) body.insertBefore(ans, ansHome);   // the answer comes back from an FAQ row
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
    if (!e.target.isConnected) return;   // a button re-rendered by its own click is not an outside click
    if (open && !pop.contains(e.target) && !triggers.some(function (t) { return t.contains(e.target); })) closePop();
    // an answer opened under an FAQ row closes on a click elsewhere on the page
    if (!open && !ans.hidden && ans.parentNode !== body && !ans.contains(e.target) && !docks.some(function (d) { return d.contains(e.target); })) ans.hidden = true;
  });
  document.addEventListener("keydown", function (e) { if (e.key === "Escape") closePop(); });
  window.addEventListener("resize", function () { if (open) place(); });
  window.addEventListener("scroll", function () { if (open) place(); }, { passive: true });

  /* ---------- asking ---------- */
  function echo(q) { return '<p class="ap-echo">You asked: <span>&ldquo;' + esc(q) + '&rdquo;</span></p>'; }
  function ask(q, src, busyBtn) {
    q = (q || "").trim();
    if (!q) return;
    phReset(q);
    examples.hidden = true;
    ans.hidden = false;
    if (busyBtn) busyBtn.classList.add("loading");
    ansBody.innerHTML = echo(q) + '<p class="ap-loading"><span class="ap-dots"><span></span><span></span><span></span></span> Thinking&hellip;</p>';
    if (open) place();
    if (window.dfcTrack) window.dfcTrack("ai_search_question", { link_location: src }, "AISearch");
    return fetch(ENDPOINT, { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ question: q, src: src }) })
      .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
      .then(function (res) {
        if (!res.ok || !res.d.answer) throw new Error(res.d.error || "No answer");
        var d = res.d, details = (d.details || "").trim(), link = (d.links || [])[0];
        ansBody.innerHTML = echo(q) +
          '<p class="ap-lead">' + esc(d.answer) + "</p>" +
          (details ? '<p class="ap-detail">' + esc(details) + "</p>" : "") +
          '<div class="ap-actions">' +
            '<a class="ap-book" href="/contact.html" data-ai-book>' + CAL + "Request a free consultation</a>" +
            (link ? '<a class="ap-read" href="' + esc(link.url) + '"><span><em>Read more here:</em> ' + esc(String(link.title).split(" | ")[0]) + "</span>" + ARROW + "</a>" : "") +
          "</div>";
      })
      .catch(function (err) {
        // the server's own message for limits ("Please wait a moment...") reads better than the generic one
        var m = err && err.name !== "TypeError" && err.message && !/^No answer|^Not allowed/.test(err.message) ? err.message : "";
        ansBody.innerHTML = echo(q) + '<p class="ap-lead ap-err">' + (m ? esc(m)
          : "Sorry, we could not get an answer right now. Please try again, or give us a call at <strong>" + PHONE + "</strong>.") + "</p>";
      })
      .then(function () { if (busyBtn) busyBtn.classList.remove("loading"); if (open) place(); });
  }
  form.addEventListener("submit", function (e) {
    e.preventDefault();
    var q = input.value; input.value = "";
    ask(q, "header", send);
  });
  examples.addEventListener("click", function (e) {
    var b = e.target.closest(".ap-chip");
    if (b) ask(b.textContent, "header", send);
  });
  more.addEventListener("submit", function (e) {
    e.preventDefault();
    var q = moreInput.value.trim() || phCurrent();   // an empty field asks the question showing in it
    moreInput.value = ""; phSync();
    if (!q) { moreInput.focus(); return; }
    ask(q, ans.parentNode === body ? "header" : "faq", more.querySelector("button"));
  });
  ans.addEventListener("click", function (e) {
    if (e.target.closest("[data-ai-book]") && window.dfcTrack) window.dfcTrack("ai_search_consultation", { link_location: "ai_search" }, "AISearchConsultation");
  });

  /* ---------- the follow-up field: while empty, the common questions slide through it ---------- */
  var phList = [MORE_PROMPT], phIdx = 0, phLine = null, phHold = false;
  function phShow(text, animate) {
    var line = document.createElement("span");
    line.className = "ph-line";
    line.textContent = text;
    ph.appendChild(line);
    var old = phLine; phLine = line;
    if (!animate) { if (old) old.remove(); line.classList.add("in"); return; }
    void line.offsetWidth;
    line.classList.add("in");
    if (old) { old.classList.remove("in"); old.classList.add("out"); setTimeout(function () { old.remove(); }, 600); }
  }
  function phReset(asked) {
    var a = (asked || "").toLowerCase();
    phList = [MORE_PROMPT].concat(COMMON_Q.filter(function (q) { return q.toLowerCase() !== a; }));
    phIdx = 0; phHold = true;
    phShow(phList[0], false);
  }
  function phCurrent() { return phIdx > 0 ? phList[phIdx] : ""; }
  function phSync() { moreField.classList.toggle("has-text", moreInput.value !== ""); }
  moreInput.addEventListener("input", phSync);
  moreInput.addEventListener("focus", function () {   // a click keeps the question showing, ready to send or edit
    var q = phCurrent();
    if (q && moreInput.value === "") { moreInput.value = q; phSync(); }
  });
  if (!reduce) setInterval(function () {
    if (ans.hidden || document.hidden || moreInput.value !== "") return;
    if (phHold) { phHold = false; return; }
    phIdx = (phIdx + 1) % phList.length;
    phShow(phList[phIdx], true);
  }, 3200);
  phReset("");

  /* ---------- "Ask your own question" rows in the page (form[data-ai-dock]) ---------- */
  docks.forEach(function (dock) {
    var dIn = dock.querySelector("input"), dBtn = dock.querySelector('button[type="submit"]');
    dock.addEventListener("submit", function (e) {
      e.preventDefault();
      var q = (dIn.value || "").trim();
      if (!q) { dIn.focus(); return; }
      dIn.value = "";
      closePop();
      dock.insertAdjacentElement("afterend", ans);
      ask(q, "faq", dBtn);
    });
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
      if (t) ask(t, "header", send);
    };
  }
})();
