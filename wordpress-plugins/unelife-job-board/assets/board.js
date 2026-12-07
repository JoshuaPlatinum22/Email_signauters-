/* UNE Life Job Board: instant search and filters. Without JavaScript all jobs are simply listed. */
(function () {
  "use strict";

  document.querySelectorAll(".ulj-board").forEach(function (board) {
    var q = board.querySelector('[data-ulj-filter="q"]');
    var area = board.querySelector('[data-ulj-filter="area"]');
    var type = board.querySelector('[data-ulj-filter="type"]');
    var count = board.querySelector("[data-ulj-count]");
    var none = board.querySelector("[data-ulj-none]");
    var reset = board.querySelector("[data-ulj-reset]");
    var cards = Array.prototype.slice.call(board.querySelectorAll(".ulj-card"));

    function has(list, value) {
      return (" " + list + " ").indexOf(" " + value + " ") !== -1;
    }

    function apply() {
      var words = q ? q.value.toLowerCase().trim().split(/\s+/).filter(Boolean) : [];
      var a = area ? area.value : "";
      var t = type ? type.value : "";
      var shown = 0;

      cards.forEach(function (card) {
        var text = card.getAttribute("data-text") || "";
        var ok = (!a || has(card.getAttribute("data-area"), a)) &&
                 (!t || has(card.getAttribute("data-type"), t)) &&
                 words.every(function (w) { return text.indexOf(w) !== -1; });
        card.hidden = !ok;
        if (ok) shown++;
      });

      if (count) {
        count.textContent = shown === 1 ? count.getAttribute("data-one")
                                        : count.getAttribute("data-many").replace("%d", shown);
      }
      if (none) none.hidden = shown !== 0;
    }

    [q, area, type].forEach(function (el) {
      if (el) el.addEventListener(el.tagName === "SELECT" ? "change" : "input", apply);
    });
    if (reset) {
      reset.addEventListener("click", function () {
        if (q) q.value = "";
        if (area) area.value = "";
        if (type) type.value = "";
        apply();
        if (q) q.focus();
      });
    }
  });

  /* ---------- "Apply by email" popup ---------- */
  var lastTrigger = null;

  document.querySelectorAll("[data-ulj-dialog]").forEach(function (trigger) {
    var dialog = document.getElementById(trigger.getAttribute("data-ulj-dialog"));
    if (!dialog || typeof dialog.showModal !== "function") return; // old browsers: the link jumps to "How to apply"
    trigger.addEventListener("click", function (e) {
      e.preventDefault();
      lastTrigger = trigger;
      dialog.showModal();
    });
  });

  document.querySelectorAll(".ulj-dialog").forEach(function (dialog) {
    dialog.addEventListener("click", function (e) {
      // Close on the ✕ / Done buttons, or a click on the dimmed backdrop.
      if (e.target === dialog || e.target.closest("[data-ulj-close]")) dialog.close();
    });
    dialog.addEventListener("close", function () {
      if (lastTrigger) lastTrigger.focus();
    });
  });

  function copyText(text) {
    if (navigator.clipboard && window.isSecureContext) {
      return navigator.clipboard.writeText(text);
    }
    return new Promise(function (resolve, reject) {
      var ta = document.createElement("textarea");
      ta.value = text;
      ta.setAttribute("readonly", "");
      ta.style.position = "fixed";
      ta.style.opacity = "0";
      (document.querySelector(".ulj-dialog[open]") || document.body).appendChild(ta);
      ta.select();
      var ok = false;
      try { ok = document.execCommand("copy"); } catch (err) { ok = false; }
      ta.remove();
      if (ok) { resolve(); } else { reject(); }
    });
  }

  document.querySelectorAll("[data-ulj-copy]").forEach(function (btn) {
    var label = btn.textContent;
    btn.addEventListener("click", function () {
      copyText(btn.getAttribute("data-ulj-copy")).then(function () {
        btn.textContent = btn.getAttribute("data-done") + " ✓";
        btn.classList.add("is-copied");
        setTimeout(function () {
          btn.textContent = label;
          btn.classList.remove("is-copied");
        }, 2000);
      }, function () {
        // Copy blocked: select the text so the visitor can copy it themselves.
        var value = btn.parentNode.querySelector(".ulj-copyrow__value");
        var range = document.createRange();
        range.selectNodeContents(value);
        var sel = window.getSelection();
        sel.removeAllRanges();
        sel.addRange(range);
      });
    });
  });

  /* ---------- Staff "send in a job" form ---------- */
  document.querySelectorAll(".ulj-form").forEach(function (form) {
    var radios = form.querySelectorAll('input[name="ulj_mode"]');
    var parts = form.querySelectorAll("[data-ulj-mode]");

    function sync() {
      var mode = "template";
      radios.forEach(function (r) { if (r.checked) mode = r.value; });
      parts.forEach(function (part) {
        var on = part.getAttribute("data-ulj-mode") === mode;
        part.hidden = !on;
        part.disabled = !on; // hidden boxes are not required or sent
      });
    }
    radios.forEach(function (r) { r.addEventListener("change", sync); });
    sync();

    form.addEventListener("submit", function () {
      var btn = form.querySelector('button[type="submit"]');
      if (btn) {
        btn.disabled = true;
        btn.textContent = btn.getAttribute("data-busy") || "Sending…";
      }
    });
  });

  var errors = document.querySelector(".ulj-errors");
  if (errors) errors.focus();
})();
