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
})();
