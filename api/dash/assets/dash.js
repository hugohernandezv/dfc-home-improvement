/* DFC dashboard: the real front-end behaviour (the spec's ui.js is demo only and is not used).
   Every write goes through /login/api/* with the CSRF token. */
(function () {
  "use strict";
  var D = window.DASH || {}, doc = document, body = doc.body;
  var $ = function (s, r) { return (r || doc).querySelector(s); };
  var $$ = function (s, r) { return [].slice.call((r || doc).querySelectorAll(s)); };

  function api(action, data, method) {
    method = method || "POST";
    var url = D.base + "/api/" + action;
    var opt = { method: method, credentials: "same-origin", headers: { "X-CSRF": D.csrf } };
    if (method === "GET") url += "?" + new URLSearchParams(data || {}).toString();
    else { opt.headers["Content-Type"] = "application/json"; opt.body = JSON.stringify(data || {}); }
    return fetch(url, opt).then(function (r) { return r.json().catch(function () { return { ok: false, error: "Something went wrong." }; }); });
  }
  var toastT;
  function toast(msg) {
    var t = $("#ics-toast"); if (!t) return;
    t.textContent = msg; t.classList.add("is-on");
    clearTimeout(toastT); toastT = setTimeout(function () { t.classList.remove("is-on"); }, 3200);
  }
  function setMsg(el, text, bad) { if (!el) return; el.textContent = text || ""; el.classList.toggle("ics-msg--err", !!bad); el.classList.toggle("ics-msg--ok", !bad && !!text); }
  function badge(key, n) {
    var b = $('[data-badge="' + key + '"]'); if (!b) return;
    b.textContent = n > 0 ? n : ""; b.hidden = !(n > 0);
  }

  /* ---------- phone menu (body.ics-drawer) ---------- */
  var burger = $("#ics-burger"), backdrop = $("#ics-backdrop");
  function drawer(open) {
    body.classList.toggle("ics-drawer", open);
    if (backdrop) backdrop.hidden = !open;
    if (burger) burger.setAttribute("aria-expanded", open ? "true" : "false");
  }
  if (burger) burger.addEventListener("click", function () { drawer(!body.classList.contains("ics-drawer")); });
  if (backdrop) backdrop.addEventListener("click", function () { drawer(false); });
  doc.addEventListener("keydown", function (e) { if (e.key === "Escape") { drawer(false); statusOpen(false); } });

  /* ---------- status chip: hover on a computer, tap on a phone (.is-open) ---------- */
  var sw = $("#ics-statuswrap"), sb = $("#ics-status");
  function statusOpen(open) { if (!sw) return; sw.classList.toggle("is-open", open); if (sb) sb.setAttribute("aria-expanded", open ? "true" : "false"); }
  if (sb) sb.addEventListener("click", function (e) { e.stopPropagation(); statusOpen(!sw.classList.contains("is-open")); });
  doc.addEventListener("click", function (e) { if (sw && !sw.contains(e.target)) statusOpen(false); });
  // checks run in the background when a page loads, cached for about an hour on the server
  if (D.statusStale) api("status", {}, "GET").then(function (d) {
    if (!d || !d.ok) return;
    $$(".ics-status__pulse").forEach(function (p) { p.setAttribute("data-state", d.state); });
    var t = $("#ics-status-title"), s = $("#ics-status-sub"), rows = $("#ics-status-rows");
    if (t) t.textContent = d.title; if (s) s.textContent = d.sub; if (rows) rows.innerHTML = d.rows_html;
  });

  /* ---------- navigation buttons ---------- */
  $$("[data-goto]").forEach(function (b) {
    b.addEventListener("click", function () { location.href = D.base + "/" + (b.getAttribute("data-goto") === "users" ? "team" : b.getAttribute("data-goto")); });
  });

  /* ---------- password eyes ---------- */
  $$("[data-eye]").forEach(function (b) {
    b.addEventListener("click", function () {
      var i = b.parentNode.querySelector("input"); var show = i.type === "password";
      i.type = show ? "text" : "password"; b.setAttribute("aria-label", show ? "Hide password" : "Show password");
    });
  });

  /* ---------- install banner (home screen) ---------- */
  (function () {
    var bar = $("#ics-a2hs"); if (!bar) return;
    var standalone = window.matchMedia("(display-mode: standalone)").matches || navigator.standalone;
    var seen = false; try { seen = localStorage.getItem("dfc-a2hs") === "x"; } catch (e) {}
    if (standalone || seen) return;
    var ios = /iphone|ipad|ipod/i.test(navigator.userAgent), phone = /iphone|ipad|ipod|android/i.test(navigator.userAgent);
    var deferred = null;
    $("[data-a2hs-icon='desktop']", bar).hidden = phone; $("[data-a2hs-icon='phone']", bar).hidden = !phone;
    if (!phone) $("#ics-a2hs-title").textContent = "Keep this on your computer.";
    if (ios) { $("#ics-a2hs-ios").hidden = false; bar.hidden = false; }
    window.addEventListener("beforeinstallprompt", function (e) {
      e.preventDefault(); deferred = e;
      if (!phone) $("#ics-a2hs-desk").hidden = false;
      $("#ics-a2hs-btn").hidden = false; bar.hidden = false;
    });
    $("#ics-a2hs-btn").addEventListener("click", function () { if (deferred) { deferred.prompt(); deferred = null; bar.hidden = true; } });
    $(".ics-a2hs__x", bar).addEventListener("click", function () { bar.hidden = true; try { localStorage.setItem("dfc-a2hs", "x"); } catch (e) {} });
  })();

  /* ---------- Messages ---------- */
  var filt = $("#msg-filter");
  if (filt) filt.addEventListener("change", function () { location.href = D.base + "/messages" + (filt.value === "archived" ? "?f=archived" : ""); });
  $$("#msg-box .ics-row[data-id]").forEach(function (row) {
    var id = row.getAttribute("data-id");
    function markRead() {
      if (!row.classList.contains("ics-row--unread")) return;
      row.classList.remove("ics-row--unread");
      api("messages", { id: id, do: "read" }).then(function (d) { if (d.ok) badge("messages", d.counts.messages); });
    }
    row.addEventListener("click", function (e) { if (!e.target.closest("[data-act='archive'],[data-act='unarchive']")) markRead(); });
    $$("[data-act='archive'],[data-act='unarchive']", row).forEach(function (b) {
      b.addEventListener("click", function () {
        api("messages", { id: id, do: b.getAttribute("data-act") }).then(function (d) {
          if (!d.ok) return toast(d.error || "Could not update it.");
          badge("messages", d.counts.messages); row.remove(); toast(b.getAttribute("data-act") === "archive" ? "Archived." : "Moved to the inbox.");
        });
      });
    });
  });

  /* ---------- Reviews ---------- */
  function sendReview(name, email, btn, msgEl, confirmed) {
    if (btn) btn.disabled = true;
    return api("review", { name: name, email: email, confirm: confirmed ? 1 : 0 }).then(function (d) {
      if (btn) btn.disabled = false;
      if (d.confirm && !confirmed) { if (window.confirm(d.error)) return sendReview(name, email, btn, msgEl, true); return; }
      if (!d.ok) { setMsg(msgEl, d.error || "Could not send it.", true); toast(d.error || "Could not send it."); return; }
      setMsg(msgEl, d.msg); toast(d.msg); setTimeout(function () { location.reload(); }, 1200);
    });
  }
  var rf = $("#rev-form");
  if (rf) rf.addEventListener("submit", function (e) {
    e.preventDefault();
    sendReview(rf.name.value.trim(), rf.email.value.trim(), $("button[type=submit]", rf), $("#rev-msg"), false);
  });
  $$("[data-ask]").forEach(function (b) {
    b.addEventListener("click", function () { sendReview(b.getAttribute("data-name") || "", b.getAttribute("data-email"), b, $("#rev-msg"), false); });
  });

  /* ---------- Support ---------- */
  var sf = $("#sup-form");
  if (sf) sf.addEventListener("submit", function (e) {
    e.preventDefault();
    var btn = $("button[type=submit]", sf); btn.disabled = true;
    api("support", { subject: sf.subject.value.trim(), message: sf.message.value.trim() }).then(function (d) {
      btn.disabled = false;
      if (!d.ok) return setMsg($("#sup-msg"), d.error || "Could not send it.", true);
      setMsg($("#sup-msg"), d.msg); setTimeout(function () { location.reload(); }, 1400);
    });
  });

  /* ---------- Settings: password ---------- */
  var pf = $("#pw-form");
  if (pf) pf.addEventListener("submit", function (e) {
    e.preventDefault();
    api("password", { current: pf.current.value, new: pf.new.value, confirm: pf.confirm.value }).then(function (d) {
      setMsg($("#pw-msg"), d.ok ? d.msg : d.error, !d.ok); if (d.ok) pf.reset();
    });
  });

  /* ---------- Team ---------- */
  // checkbox groups are collected by name into a real array (never "access[]" next to an empty fallback)
  function ticked(root, name) { return $$('input[name="' + name + '"]:checked', root).map(function (i) { return i.value; }); }
  function genPw() {
    var c = "ABCDEFGHJKMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789", out = "", a = new Uint32Array(12);
    crypto.getRandomValues(a); for (var i = 0; i < 12; i++) out += c[a[i] % c.length]; return out;
  }
  var uf = $("#u-form");
  if (uf) {
    $("#u-gen").addEventListener("click", function () { $("#u-pw").value = genPw(); });
    uf.addEventListener("submit", function (e) {
      e.preventDefault();
      api("team", { do: "add", name: uf.name.value.trim(), email: uf.email.value.trim(), password: uf.password.value, access: ticked(uf, "access-new") }).then(function (d) {
        setMsg($("#u-msg"), d.ok ? d.msg : d.error, !d.ok); if (d.ok) setTimeout(function () { location.reload(); }, 900);
      });
    });
  }
  $$("#u-list .ics-row[data-id]").forEach(function (row) {
    var id = row.getAttribute("data-id"), edit = $(".ics-access-edit", row);
    function done(d, reload) { if (!d.ok) return toast(d.error || "Could not save it."); toast(d.msg || "Saved."); if (reload) setTimeout(function () { location.reload(); }, 700); }
    $$("[data-act]", row).forEach(function (b) {
      b.addEventListener("click", function () {
        var act = b.getAttribute("data-act");
        if (act === "access") { edit.hidden = !edit.hidden; return; }
        if (act === "cancel-access") { edit.hidden = true; return; }
        if (act === "save-access") return api("team", { do: "access", id: id, access: ticked(edit, "access-" + id) }).then(function (d) { done(d, true); });
        if (act === "email") { var em = window.prompt("New email for this person:", row.getAttribute("data-email")); if (em) api("team", { do: "email", id: id, email: em.trim() }).then(function (d) { done(d, true); }); return; }
        if (act === "password") { var pw = window.prompt("New password (at least 8 characters). Share it with them:", genPw()); if (pw) api("team", { do: "password", id: id, password: pw }).then(function (d) { done(d, false); }); return; }
        if (act === "deactivate" || act === "activate") return api("team", { do: act, id: id }).then(function (d) { done(d, true); });
        if (act === "delete") { if (window.confirm("Remove this person? They will not be able to sign in.")) api("team", { do: "delete", id: id }).then(function (d) { done(d, true); }); }
      });
    });
  });

  /* ---------- Reports: who gets the report ---------- */
  var addBtn = $("#rep-add-btn"), addForm = $("#rep-add-form");
  if (addBtn && addForm) {
    addBtn.addEventListener("click", function () { addForm.hidden = false; addBtn.hidden = true; addForm.email.focus(); });
    $("#rep-add-cancel").addEventListener("click", function () { addForm.hidden = true; addBtn.hidden = false; });
    addForm.addEventListener("submit", function (e) {
      e.preventDefault();
      api("recipients", { do: "add", email: addForm.email.value.trim() }).then(function (d) {
        if (!d.ok) return setMsg($("#rep-add-msg"), d.error, true); location.reload();
      });
    });
  }
  $$("[data-rep-remove]").forEach(function (b) {
    b.addEventListener("click", function () {
      var li = b.closest("[data-rep-email]");
      api("recipients", { do: "remove", email: li.getAttribute("data-rep-email") }).then(function (d) { if (!d.ok) return toast(d.error); location.reload(); });
    });
  });

  /* ---------- Analytics ---------- */
  var anDays = $("#an-days");
  if (anDays) {
    var load = function () {
      var days = anDays.value, label = anDays.options[anDays.selectedIndex].text;
      $("#an-chip").textContent = label.toLowerCase(); $("#val-chip").textContent = label.toLowerCase();
      var rng = $(".ics-head__text p"); if (rng) rng.textContent = label + " · updated within the hour";
      api("analytics", { days: days }, "GET").then(function (d) {
        if (!d.ok) { $("#an-body").innerHTML = '<div class="ics-card"><p class="ics-msg ics-msg--err">' + (d.error || "Could not load the numbers.") + "</p></div>"; return; }
        $("#val-block").innerHTML = d.val; $("#an-body").innerHTML = d.traffic; $("#gsc-body").innerHTML = d.gsc;
      });
    };
    anDays.addEventListener("change", load);
    $("#an-refresh").addEventListener("click", load);
    load();
  }
})();
