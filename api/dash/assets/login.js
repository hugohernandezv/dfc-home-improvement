/* DFC dashboard sign-in. */
(function () {
  "use strict";
  var f = document.getElementById("f"), err = document.getElementById("err"), go = document.getElementById("go");
  var pw = document.getElementById("pw");
  document.getElementById("eye").addEventListener("click", function () {
    var show = pw.type === "password";
    pw.type = show ? "text" : "password";
    this.setAttribute("aria-label", show ? "Hide password" : "Show password");
  });
  f.addEventListener("submit", function (e) {
    e.preventDefault();
    err.textContent = "";
    var email = f.email.value.trim(), password = f.password.value;
    if (!email || !password) { err.textContent = "Please enter your email and password."; return; }
    go.disabled = true;
    fetch(location.pathname.replace(/\/$/, ""), { method: "POST", headers: { "Content-Type": "application/json" }, credentials: "same-origin",
      body: JSON.stringify({ email: email, password: password }) })
      .then(function (r) { return r.json(); })
      .then(function (d) { if (d.ok) location.href = d.go; else { err.textContent = d.error || "Could not sign in."; go.disabled = false; } })
      .catch(function () { err.textContent = "Could not reach the server. Please try again."; go.disabled = false; });
  });
})();
