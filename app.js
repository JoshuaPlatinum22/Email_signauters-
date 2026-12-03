(function () {
  "use strict";

  // ---- Fixed UNE Life content (matches the official signature) ----
  var HOURS_NOTE = "I occasionally send emails outside of regular working hours. Please feel free to respond during your normal work hours, as there is no expectation for a reply outside of your standard office times.";
  var MISSION = "To be a leader in the delivery of world class co-curricular services that enhance the UNE experience.";
  var ACK = "UNE Life acknowledges the traditional custodians of the many lands on which we work and live. We recognise the continuing cultures of Aboriginal and Torres Strait Islander people, and the contribution they make to the life of our regions, and acknowledge their deep connection to the land and waters of Australia. In doing so, UNE Life pays our respects to Elders past and present and extends that respect to all Aboriginal and Torres Strait Islander people.";
  var WEBSITE = { label: "unelife.com.au", href: "https://www.unelife.com.au" };

  var FONT = "Arial, Helvetica, sans-serif";
  var INK = "#000000";
  var LINK = "#0563C1";
  var STORE_KEY = "unelife-sig-v1";

  var $ = function (id) { return document.getElementById(id); };
  var fields = ["fullName", "jobTitle", "pronouns", "phone", "mobile", "email", "address", "bannerUrl"];
  var checks = ["showHours", "showMission", "showAck"];

  // Absolute URL for the bundled banner, so it still works once pasted into Outlook.
  var defaultBanner = new URL("assets/unelife-banner.png", window.location.href).href;

  function esc(s) {
    return String(s)
      .replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;").replace(/'/g, "&#39;");
  }
  function telHref(n) { return "tel:" + n.replace(/[^\d+]/g, "").replace(/^0/, "+61"); }

  function read() {
    var d = {};
    fields.forEach(function (f) { d[f] = $(f).value.trim(); });
    checks.forEach(function (c) { d[c] = $(c).checked; });
    if (!d.bannerUrl) d.bannerUrl = defaultBanner;
    return d;
  }

  // Build email-client-safe HTML: tables + inline styles only.
  function buildSignature(d) {
    var name = d.fullName || "Your Name";
    var title = d.jobTitle || "Your Position";
    var email = d.email || "username@une.edu.au";
    var t = function (size, extra) {
      return 'style="font-family:' + FONT + ";font-size:" + size + "px;color:" + INK + ";line-height:1.3;margin:0;" + (extra || "") + '" data-ink';
    };
    var rows = [];
    var row = function (inner, pad) {
      rows.push('<tr><td style="padding:' + (pad || "0") + ';">' + inner + "</td></tr>");
    };

    var nameLine = esc(name) + (d.pronouns ? ' <span style="font-weight:400;font-size:13px;">(' + esc(d.pronouns) + ")</span>" : "");
    row("<p " + t(18, "font-weight:700;") + ">" + nameLine + "</p>");
    row("<p " + t(17) + ">" + esc(title) + "</p>");
    if (d.showHours) row("<p " + t(11, "font-style:italic;font-weight:700;") + ">" + HOURS_NOTE + "</p>", "4px 0 0 0");

    row('<img src="' + esc(d.bannerUrl) + '" alt="UNE Life" width="500" style="display:block;width:500px;max-width:100%;height:auto;border:0;">', "18px 0 10px 0");

    if (d.address) {
      row("<p " + t(16) + ">" + d.address.split(/\r?\n/).filter(Boolean).map(esc).join("<br>") + "</p>");
    }

    var contact = [];
    var linkStyle = 'style="font-family:' + FONT + ";font-size:16px;color:" + LINK + ';text-decoration:underline;" data-link';
    if (d.phone) contact.push('<a href="' + esc(telHref(d.phone)) + '" ' + linkStyle + ">" + esc(d.phone) + "</a>");
    if (d.mobile) contact.push('<a href="' + esc(telHref(d.mobile)) + '" ' + linkStyle + ">" + esc(d.mobile) + "</a>");
    contact.push('<a href="mailto:' + esc(email) + '" ' + linkStyle + ">" + esc(email) + "</a>");
    contact.push('<a href="' + WEBSITE.href + '" style="font-family:' + FONT + ";font-size:16px;font-weight:700;color:" + INK + ';text-decoration:underline;" data-ink>' + WEBSITE.label + "</a>");
    row('<p style="margin:0;line-height:1.35;">' + contact.join("<br>") + "</p>", "14px 0 0 0");

    if (d.showMission) row("<p " + t(14, "font-weight:700;") + ">" + MISSION + "</p>", "2px 0 0 0");
    if (d.showAck) row("<p " + t(11, "font-style:italic;max-width:640px;") + ">" + ACK + "</p>", "16px 0 0 0");

    return '<table cellpadding="0" cellspacing="0" border="0" role="presentation" style="border-collapse:collapse;font-family:' + FONT + ';max-width:680px;"><tbody>' + rows.join("") + "</tbody></table>";
  }

  function plainText(d) {
    var lines = [d.fullName + (d.pronouns ? " (" + d.pronouns + ")" : ""), d.jobTitle];
    if (d.showHours) lines.push(HOURS_NOTE);
    lines.push("");
    if (d.address) lines.push(d.address);
    lines.push("");
    if (d.phone) lines.push(d.phone);
    if (d.mobile) lines.push(d.mobile);
    lines.push(d.email, WEBSITE.label);
    if (d.showMission) lines.push(MISSION);
    if (d.showAck) lines.push("", ACK);
    return lines.join("\n");
  }

  // Strip preview-only hooks before export.
  function cleanHtml(html) { return html.replace(/ data-(ink|link)/g, ""); }

  var preview = $("sigPreview");
  function render() {
    var d = read();
    preview.innerHTML = buildSignature(d);
    var emailBad = d.email && !/@une\.edu\.au$/i.test(d.email);
    $("emailHint").hidden = !emailBad;
    save();
  }

  function validate() {
    var ok = true;
    ["fullName", "jobTitle", "email"].forEach(function (f) {
      var el = $(f);
      var bad = !el.value.trim() || (f === "email" && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(el.value.trim()));
      el.classList.toggle("is-invalid", bad);
      if (bad && ok) { el.focus(); ok = false; }
    });
    if (!ok) setStatus("Please fill in your name, position and a valid email first.", true);
    return ok;
  }

  var statusTimer;
  function setStatus(msg, isError) {
    var s = $("status");
    s.textContent = msg;
    s.classList.toggle("is-error", !!isError);
    clearTimeout(statusTimer);
    statusTimer = setTimeout(function () { s.textContent = ""; }, 6000);
  }

  function copyRich() {
    if (!validate()) return;
    var d = read();
    var html = cleanHtml(buildSignature(d));
    var text = plainText(d);
    if (window.ClipboardItem && navigator.clipboard && navigator.clipboard.write) {
      navigator.clipboard.write([new ClipboardItem({
        "text/html": new Blob([html], { type: "text/html" }),
        "text/plain": new Blob([text], { type: "text/plain" })
      })]).then(function () {
        setStatus("✓ Signature copied — now paste it into Outlook's signature settings.");
      }, function () { fallbackCopy(); });
    } else {
      fallbackCopy();
    }
  }

  // Selecting the rendered preview and copying keeps formatting in older browsers.
  function fallbackCopy() {
    var mail = $("mailFrame");
    var wasDark = mail.classList.contains("is-dark");
    mail.classList.remove("is-dark");
    var range = document.createRange();
    range.selectNodeContents(preview);
    var sel = window.getSelection();
    sel.removeAllRanges();
    sel.addRange(range);
    var ok = false;
    try { ok = document.execCommand("copy"); } catch (e) { ok = false; }
    sel.removeAllRanges();
    if (wasDark) mail.classList.add("is-dark");
    setStatus(ok ? "✓ Signature copied — now paste it into Outlook's signature settings."
                 : "Copy was blocked by your browser. Select the preview and press Ctrl+C.", !ok);
  }

  function copyHtml() {
    if (!validate()) return;
    var html = cleanHtml(buildSignature(read()));
    navigator.clipboard.writeText(html).then(
      function () { setStatus("✓ HTML code copied."); },
      function () { setStatus("Couldn't access the clipboard in this browser.", true); }
    );
  }

  function download() {
    if (!validate()) return;
    var d = read();
    var doc = '<!DOCTYPE html>\n<html><head><meta charset="utf-8"><title>UNE Life signature - ' + esc(d.fullName) +
      "</title></head><body>\n" + cleanHtml(buildSignature(d)) + "\n</body></html>";
    var blob = new Blob([doc], { type: "text/html" });
    var a = document.createElement("a");
    a.href = URL.createObjectURL(blob);
    a.download = "UNE Life - " + d.fullName.replace(/[^\w\- ]+/g, "").trim() + ".htm";
    document.body.appendChild(a);
    a.click();
    setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 0);
    setStatus("✓ Downloaded. You can open this file and copy from it later.");
  }

  // ---- Persist the form for this viewer only (best effort) ----
  function save() {
    try {
      var d = {};
      fields.forEach(function (f) { d[f] = $(f).value; });
      checks.forEach(function (c) { d[c] = $(c).checked; });
      localStorage.setItem(STORE_KEY, JSON.stringify(d));
    } catch (e) { /* storage unavailable */ }
  }
  function load() {
    try {
      var d = JSON.parse(localStorage.getItem(STORE_KEY) || "null");
      if (!d) return;
      fields.forEach(function (f) { if (typeof d[f] === "string") $(f).value = d[f]; });
      checks.forEach(function (c) { if (typeof d[c] === "boolean") $(c).checked = d[c]; });
    } catch (e) { /* ignore */ }
  }

  // ---- Wire up ----
  var defaultAddress = $("address").value;
  $("bannerUrl").value = defaultBanner;
  load();
  if (!$("bannerUrl").value) $("bannerUrl").value = defaultBanner;

  $("sigForm").addEventListener("input", function (e) {
    if (e.target.classList) e.target.classList.remove("is-invalid");
    render();
  });
  $("sigForm").addEventListener("change", render);
  $("copyBtn").addEventListener("click", copyRich);
  $("copyHtmlBtn").addEventListener("click", copyHtml);
  $("downloadBtn").addEventListener("click", download);
  $("resetBtn").addEventListener("click", function () {
    fields.forEach(function (f) { $(f).value = ""; $(f).classList.remove("is-invalid"); });
    $("address").value = defaultAddress;
    $("bannerUrl").value = defaultBanner;
    checks.forEach(function (c) { $(c).checked = true; });
    render();
  });

  document.querySelectorAll(".seg__btn").forEach(function (b) {
    b.addEventListener("click", function () {
      document.querySelectorAll(".seg__btn").forEach(function (x) {
        x.classList.toggle("is-active", x === b);
        x.setAttribute("aria-pressed", x === b ? "true" : "false");
      });
      $("mailFrame").classList.toggle("is-dark", b.dataset.bg === "dark");
    });
  });

  document.querySelectorAll(".tab").forEach(function (tab) {
    tab.addEventListener("click", function () {
      document.querySelectorAll(".tab").forEach(function (t) {
        t.classList.toggle("is-active", t === tab);
        t.setAttribute("aria-selected", t === tab ? "true" : "false");
      });
      document.querySelectorAll(".tabpanel").forEach(function (p) {
        p.hidden = p.dataset.panel !== tab.dataset.tab;
      });
    });
  });

  render();
})();
