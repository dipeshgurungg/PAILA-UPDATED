/* Small red message under each invalid field, instead of browser bubbles or toasts. */
(function () {
  var css = document.createElement("style");
  css.textContent = ".paila-err{display:block;margin-top:4px;font-size:12px;font-weight:500;line-height:1.4;color:#e11d48}[aria-invalid=true]{border-color:#e11d48!important}";
  document.head.appendChild(css);
  var seq = 0;

  function message(el) {
    if (el.required && !el.value.trim()) return "This field is required.";
    if (el.validity.patternMismatch) return "Enter " + el.title + ".";
    return el.validationMessage;
  }
  function show(box, el, text) {
    var note = box.querySelector(".paila-err");
    if (!text) {
      if (note) note.remove();
      el.removeAttribute("aria-invalid"); el.removeAttribute("aria-describedby");
      return;
    }
    if (!note) {
      note = document.createElement("small");
      note.className = "paila-err"; note.id = "paila-err-" + (++seq); note.setAttribute("role", "alert");
      box.appendChild(note);
    }
    if (note.textContent !== text) note.textContent = text;
    el.setAttribute("aria-invalid", "true"); el.setAttribute("aria-describedby", note.id);
  }
  function boxOf(el) { return el.closest(".pd-field, .field") || el.parentNode; }
  // Fields already showing an error update as the customer fixes them (combo boxes set values on click).
  function recheck(e) {
    var form = e.target.closest && e.target.closest("form");
    if (!form) return;
    setTimeout(function () {
      form.querySelectorAll("input[aria-invalid]").forEach(function (el) { show(boxOf(el), el, message(el)); });
    });
  }
  ["input", "change", "click"].forEach(function (type) { document.addEventListener(type, recheck, true); });

  window.pailaFieldError = show;
  /** Marks every invalid field in the form, focuses the first one and returns false if any. */
  window.pailaValidate = function (form) {
    var first = null;
    form.querySelectorAll("input, textarea, select").forEach(function (el) {
      if (!el.willValidate || el.type === "radio") return;
      var text = message(el);
      show(boxOf(el), el, text);
      if (text && !first) first = el;
    });
    if (first) first.focus();
    return !first;
  };
})();
