/**
 * PAILA — shared toast notifications + confirmation modal.
 * Used by cart.php and user/dashboard.php (wishlist). One module so every
 * cart/wishlist action looks and times identically.
 *
 *   PailaToast.show({ type, title, message, action: {label, href|onClick} })
 *     type: "success" | "info" | "warning" | "error"
 *     Visible exactly 5s (progress bar drains), 250ms in/out animation.
 *     Clicking the action runs it and dismisses the toast immediately.
 *   PailaToast.confirm({ title, message, note, confirmLabel }) -> Promise<boolean>
 */
(function (w) {
  "use strict";
  if (w.PailaToast) return;

  var DURATION = 5000, ANIM = 250;

  var css = [
    ".pt-wrap{position:fixed;top:var(--pt-top,88px);right:24px;width:min(400px,calc(100vw - 32px));z-index:10000;display:flex;flex-direction:column;gap:10px;pointer-events:none;font-family:Inter,system-ui,sans-serif}",
    ".pt-toast{pointer-events:auto;background:#fff;border-radius:12px;box-shadow:0 8px 28px rgba(15,23,42,.14),0 1px 3px rgba(15,23,42,.08);overflow:hidden;opacity:0;transform:translateX(24px);transition:opacity " + ANIM + "ms ease,transform " + ANIM + "ms ease}",
    ".pt-toast.pt-in{opacity:1;transform:translateX(0)}",
    ".pt-toast.pt-out{opacity:0;transform:translateX(24px)}",
    ".pt-body{display:flex;align-items:center;gap:12px;padding:14px 18px 12px}",
    ".pt-ico{flex:0 0 auto;width:28px;height:28px;border-radius:50%;display:flex;align-items:center;justify-content:center;color:#fff}",
    ".pt-ico svg{width:16px;height:16px}",
    ".pt-txt{flex:1;min-width:0}",
    ".pt-title{font-size:14px;font-weight:700;color:#0f172a;line-height:1.3}",
    ".pt-msg{font-size:12.5px;color:#64748b;margin-top:2px;line-height:1.4}",
    ".pt-act{flex:0 0 auto;align-self:center;margin-left:8px;white-space:nowrap;background:none;border:0;padding:4px 0;line-height:1;font:inherit;font-size:13px;font-weight:700;color:#2563eb;cursor:pointer;text-decoration:none}",
    ".pt-act:hover{text-decoration:underline}",
    ".pt-bar{height:3px;background:#e5e7eb}",
    ".pt-bar i{display:block;height:100%;width:100%;transform-origin:left;animation:pt-drain " + DURATION + "ms linear forwards}",
    "@keyframes pt-drain{from{transform:scaleX(1)}to{transform:scaleX(0)}}",
    ".pt-success .pt-ico,.pt-success .pt-bar i{background:#16a34a}",
    ".pt-info .pt-ico,.pt-info .pt-bar i{background:#2563eb}",
    ".pt-warning .pt-ico,.pt-warning .pt-bar i{background:#f59e0b}",
    ".pt-error .pt-ico,.pt-error .pt-bar i{background:#ef4444}",
    "@media(max-width:600px){.pt-wrap{right:16px;left:16px;width:auto}.pt-modal{padding:32px 22px 24px}}",
    /* confirm modal */
    ".pt-scrim{position:fixed;inset:0;background:rgba(15,23,42,.55);z-index:10001;display:flex;align-items:center;justify-content:center;padding:16px;opacity:0;transition:opacity " + ANIM + "ms ease;font-family:Inter,system-ui,sans-serif}",
    ".pt-scrim.pt-in{opacity:1}",
    ".pt-modal{background:#fff;border-radius:18px;width:min(460px,100%);padding:40px 36px 32px;text-align:center;box-shadow:0 24px 60px rgba(15,23,42,.3)}",
    ".pt-modal-ico{width:68px;height:68px;border-radius:50%;background:#fee2e2;color:#ef4444;display:flex;align-items:center;justify-content:center;margin:0 auto 20px}",
    ".pt-modal-ico svg{width:30px;height:30px}",
    ".pt-modal h3{font-size:22px;font-weight:700;color:#0f172a;margin:0 0 12px;line-height:1.25}",
    ".pt-modal p{font-size:15px;line-height:1.55;color:#64748b;margin:0 0 6px}",
    ".pt-modal-btns{display:flex;gap:14px;margin-top:30px}",
    ".pt-modal-btns button{flex:1;padding:14px 0;border-radius:10px;font:inherit;font-size:15px;font-weight:600;cursor:pointer}",
    ".pt-cancel{background:#fff;border:1.5px solid #2563eb;color:#2563eb}",
    ".pt-confirm{background:#ef4444;border:1.5px solid #ef4444;color:#fff}"
  ].join("\n");
  var style = document.createElement("style");
  style.textContent = css;
  document.head.appendChild(style);

  var ICONS = {
    success: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>',
    info: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><path d="M12 11v6M12 7h.01"/></svg>',
    warning: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 8v5M12 17h.01"/></svg>',
    error: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><path d="M12 7v6M12 17h.01"/></svg>'
  };

  function esc(s) {
    var d = document.createElement("div");
    d.textContent = s == null ? "" : s;
    return d.innerHTML;
  }

  var wrap;
  function getWrap() {
    if (!wrap) {
      wrap = document.createElement("div");
      wrap.className = "pt-wrap";
      wrap.setAttribute("aria-live", "polite");
      document.body.appendChild(wrap);
    }
    return wrap;
  }

  function show(o) {
    var type = ICONS[o.type] ? o.type : "info";
    var el = document.createElement("div");
    el.className = "pt-toast pt-" + type;
    el.setAttribute("role", type === "error" || type === "warning" ? "alert" : "status");
    el.innerHTML =
      '<div class="pt-body"><span class="pt-ico">' + ICONS[type] + '</span>' +
      '<div class="pt-txt"><div class="pt-title">' + esc(o.title) + '</div>' +
      (o.message ? '<div class="pt-msg">' + esc(o.message) + '</div>' : '') + '</div></div>' +
      '<div class="pt-bar"><i></i></div>';

    var timer, done = false;
    function dismiss() {
      if (done) return;
      done = true;
      clearTimeout(timer);
      el.classList.remove("pt-in");
      el.classList.add("pt-out");
      setTimeout(function () { el.remove(); }, ANIM);
    }

    if (o.action) {
      var a = document.createElement(o.action.href ? "a" : "button");
      a.className = "pt-act";
      a.textContent = o.action.label;
      if (o.action.href) a.href = o.action.href;
      else a.type = "button";
      a.addEventListener("click", function () {
        dismiss();
        if (o.action.onClick) o.action.onClick();
      });
      el.querySelector(".pt-body").appendChild(a);
    }

    var nav = document.querySelector(".navbar-logo-left, .pd-topbar");
    getWrap().style.top = Math.max(16, (nav ? nav.getBoundingClientRect().bottom : 0) + 12) + "px";
    getWrap().appendChild(el);
    void el.offsetWidth; // start entrance transition
    el.classList.add("pt-in");
    timer = setTimeout(dismiss, DURATION);
    return { dismiss: dismiss };
  }

  function confirmModal(o) {
    return new Promise(function (resolve) {
      var scrim = document.createElement("div");
      scrim.className = "pt-scrim";
      scrim.innerHTML =
        '<div class="pt-modal" role="dialog" aria-modal="true">' +
        '<div class="pt-modal-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18M8 6V4h8v2M6 6l1 14h10l1-14M10 11v6M14 11v6"/></svg></div>' +
        '<h3>' + esc(o.title) + '</h3>' +
        (o.message ? '<p>' + esc(o.message) + '</p>' : '') +
        '<p>' + esc(o.note || "This action cannot be undone.") + '</p>' +
        '<div class="pt-modal-btns"><button type="button" class="pt-cancel">Cancel</button>' +
        '<button type="button" class="pt-confirm">' + esc(o.confirmLabel || "Confirm") + '</button></div></div>';
      document.body.appendChild(scrim);
      void scrim.offsetWidth;
      scrim.classList.add("pt-in");

      function close(result) {
        document.removeEventListener("keydown", onKey);
        scrim.classList.remove("pt-in");
        setTimeout(function () { scrim.remove(); }, ANIM);
        resolve(result);
      }
      function onKey(e) { if (e.key === "Escape") close(false); }
      document.addEventListener("keydown", onKey);
      scrim.addEventListener("click", function (e) { if (e.target === scrim) close(false); });
      scrim.querySelector(".pt-cancel").addEventListener("click", function () { close(false); });
      scrim.querySelector(".pt-confirm").addEventListener("click", function () { close(true); });
      scrim.querySelector(".pt-cancel").focus();
    });
  }

  w.PailaToast = { show: show, confirm: confirmModal, DURATION: DURATION };
})(window);

/* Lock the page behind any open popup or drawer. */
(function () {
  "use strict";
  // Lock the page while any popup or drawer is visible. A new popup class goes in this list.
  var POPUPS = "dialog[open],[aria-modal=true],.pt-scrim,.pm-overlay,.esewa-modal-overlay,.es-ok-overlay,.pd-modal-scrim,.pd-scrim";
  function shown(el) {
    if (!el.getClientRects().length) return false;
    var c = getComputedStyle(el);
    if (c.visibility === "hidden" || c.pointerEvents === "none") return false;
    for (; el; el = el.parentElement) if (getComputedStyle(el).opacity === "0") return false;
    return true;
  }
  function sync() {
    var open = Array.prototype.some.call(document.querySelectorAll(POPUPS), shown);
    var h = document.documentElement;
    // Touch <html> only on a real change: needless writes can loop with the page's own observers.
    if (open === h.classList.contains("paila-locked")) return;
    // Hiding the scrollbar widens the page, so keep its space, but only if there was one.
    if (open && window.innerWidth > h.clientWidth) h.classList.add("paila-gutter");
    if (!open) h.classList.remove("paila-gutter");
    h.classList.toggle("paila-locked", open);
  }
  var t;
  function later() { sync(); clearTimeout(t); t = setTimeout(sync, 400); } // again after fade transitions
  var css = document.createElement("style");
  css.textContent = "html.paila-gutter{scrollbar-gutter:stable}html.paila-locked{overflow:hidden!important;overscroll-behavior:none}html.paila-locked body{overflow:clip!important}" +
    POPUPS.split(",").map(function (s) { return s + "," + s + " *"; }).join(",") + "{overscroll-behavior:contain}";
  document.head.appendChild(css);
  new MutationObserver(function (list) {
    // ignore our own class change on <html>, or this would loop forever
    if (list.some(function (m) { return m.target !== document.documentElement; })) later();
  }).observe(document.documentElement, { subtree: true, childList: true, attributes: true, attributeFilter: ["class", "style", "hidden", "open"] });
  document.addEventListener("transitionend", sync);
  later();
})();
