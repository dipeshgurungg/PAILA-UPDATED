/* One message at the top of the form and a red border on each missing or invalid field. */
(function () {
  var css = document.createElement("style");
  css.textContent = ".paila-tel{display:block;margin-top:4px;color:#be123c;font-size:11.5px;font-weight:500;line-height:1.35}" +
    "#epBody .paila-banner{position:sticky;top:0;z-index:5}.paila-banner{margin:0 0 14px;padding:10px 12px;border:1px solid #fecdd3;border-radius:9px;background:#fff1f2;color:#be123c;font-size:12.5px;font-weight:600;line-height:1.4}" +
    "input[aria-invalid],textarea[aria-invalid],summary[aria-invalid]{border-color:#f43f5e!important}" +
    ".field-input:has([aria-invalid]),.dropdown:has([aria-invalid]) .field-input{border-color:#f43f5e}";
  document.head.appendChild(css);
  var SCOPE = "form, #epBody"; // #epBody is the admin popup
  var REQUIRED = "Complete the remaining required fields.";

  function message(el) {
    if (el.required && !el.value.trim()) return REQUIRED;
    if (el.validity.patternMismatch) return "Enter " + el.title + ".";
    return el.validationMessage;
  }
  function mark(el, text) {
    if (text) { el.setAttribute("aria-invalid", "true"); el.dataset.err = text; }
    else { el.removeAttribute("aria-invalid"); delete el.dataset.err; }
  }
  function banner(form, server) {
    var note = form.querySelector(".paila-banner");
    // A wrong phone number is explained right under its own box, not at the top.
    form.querySelectorAll("input[type=tel]").forEach(function (el) {
      var box = el.closest(".field, .fl, .pd-field") || el.parentNode, tip = box.querySelector(".paila-tel");
      if (!el.dataset.err || el.dataset.err === REQUIRED) { if (tip) tip.remove(); return; }
      if (!tip) { tip = document.createElement("small"); tip.className = "paila-tel"; tip.setAttribute("role", "alert"); box.appendChild(tip); }
      tip.textContent = el.dataset.err;
    });
    var errs = [].map.call(form.querySelectorAll("[aria-invalid]:not([type=tel])"), function (el) { return el.dataset.err; });
    if (form.querySelector("input[type=tel][aria-invalid]") && [].some.call(form.querySelectorAll("input[type=tel]"), function (el) { return el.dataset.err === REQUIRED; })) errs.push(REQUIRED);
    var text = server || errs[0];
    if (!text) { if (note) note.remove(); return; }
    if (!note) {
      note = document.createElement("div");
      note.className = "paila-banner"; note.setAttribute("role", "alert");
      form.insertBefore(note, form.firstChild);
    }
    if (note.textContent !== text) note.textContent = text;
  }
  function recheck(form) {
    if (!form || !form.querySelector("[aria-invalid]")) return;
    form.querySelectorAll("input[aria-invalid], textarea[aria-invalid], select[aria-invalid]").forEach(function (el) { mark(el, message(el)); });
    banner(form);
  }
  // Fields already marked update as the customer fixes them (combo boxes set values on click).
  ["input", "change", "click"].forEach(function (type) {
    document.addEventListener(type, function (e) {
      var form = e.target.closest && e.target.closest(SCOPE);
      if (form) setTimeout(function () { recheck(form); });
    }, true);
  });
  // Warn about a wrong phone number as soon as the box is left; a correct or empty one stays quiet.
  document.addEventListener("change", function (e) {
    var el = e.target, form = el.type === "tel" && el.closest(SCOPE);
    if (form && el.value && el.validity.patternMismatch) { mark(el, message(el)); banner(form); }
  }, true);
  document.addEventListener("reset", function (e) {
    e.target.querySelectorAll("[aria-invalid]").forEach(function (el) { mark(el, ""); });
    banner(e.target);
  }, true);

  window.pailaRecheck = recheck; // call after filling fields from code
  /** Marks one field (e.g. a custom picker); pass the form itself as el to show a server message. */
  window.pailaFieldError = function (box, el, text) {
    if (el.matches(SCOPE)) return banner(el, text);
    mark(el, text);
    banner(el.closest(SCOPE));
  };
  /** Marks every invalid field in the form, focuses the first one and returns false if any. */
  window.pailaValidate = function (form) {
    var first = null;
    form.querySelectorAll("input, textarea, select").forEach(function (el) {
      // Hidden required inputs back the custom dropdowns (Province).
      if (el.type === "radio" || !(el.willValidate || (el.type === "hidden" && el.required))) return;
      var text = message(el);
      mark(el, text);
      if (text && !first) first = el;
    });
    banner(form);
    if (first) (first.type === "hidden" ? first.parentNode.querySelector("button") : first).focus();
    return !first;
  };
})();
