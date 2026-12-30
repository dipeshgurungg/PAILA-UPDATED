/**
 * PAILA — Deliver To location selector.
 *
 * No delivery-location state existed anywhere in the project before this
 * (checked: no session/cookie/localStorage/JS var named anything like
 * deliveryLocation/selectedLocation/deliver_to). This is the one and only
 * place that state lives: a cookie the server reads.
 *
 * Locations themselves are NOT invented here — they're fetched from
 * auth/service-areas.php, which reads the actual service_areas table.
 *
 * On pages not at the project root (e.g. user/dashboard.php) set
 *   window.PAILA_BASE = "../";
 * before including this script, same convention as paila-shop.js.
 */
(function (global) {
  "use strict";

  var BASE = global.PAILA_BASE || "";
  var DEFAULT_NAME = "Kathmandu"; // used only if present in the real fetched list
  var areas = null; // [{id,name}, ...] once loaded
  var current = null; // {id,name}

  // The chosen city lives in a cookie so PHP can read it. PHP shows that city's stock.
  function areaCookie() { var m = document.cookie.match(/(?:^|; )paila_area=(\d+)/); return m ? Number(m[1]) : null; }
  function writeCookie(id) { document.cookie = "paila_area=" + id + "; path=/; max-age=31536000; SameSite=Lax"; }

  function paintName() {
    var label = current ? current.name : "";
    document.querySelectorAll(".paila-deliver-to-name").forEach(function (el) {
      el.textContent = label;
    });
  }

  // Reserve the width of the LONGEST city so switching cities never moves the
  // search bar / icons to its right. Measured (not hard-coded) so it holds for any
  // service-area list, font or breakpoint.
  function lockWidth() {
    var li = document.querySelector(".paila-deliver-to");
    var nameEl = li && li.querySelector(".paila-deliver-to-name");
    if (!li || !nameEl || !areas || !areas.length) return;
    li.style.minWidth = "";
    if (!li.offsetParent || global.innerWidth <= 991) return; // collapsed/mobile menu: natural width
    var keep = nameEl.textContent, max = li.offsetWidth;
    areas.forEach(function (a) { nameEl.textContent = a.name; max = Math.max(max, li.offsetWidth); });
    nameEl.textContent = keep;
    li.style.minWidth = max + "px";
  }

  function paintSelected() {
    document.querySelectorAll(".paila-deliver-to-option").forEach(function (el) {
      el.classList.toggle("is-selected", current && el.getAttribute("data-area-id") === String(current.id));
    });
  }

  function confirmSwitch(loc) {
    var from = current ? current.name : "", to = loc.name;
    if (!global.HTMLDialogElement) { // very old browsers: plain confirm
      if (global.confirm("Switch from " + from + " to " + to + "?")) select(loc);
      return;
    }
    if (!document.getElementById("paila-city-css")) {
      var st = document.createElement("style");
      st.id = "paila-city-css";
      st.textContent =
        ".paila-city{box-sizing:border-box;position:fixed;inset:0;margin:auto;height:fit-content;width:min(428px,calc(100% - 32px));border:0;border-radius:20px;padding:28px 24px 24px;text-align:center;background:#fff;font-family:Inter,system-ui,sans-serif;box-shadow:0 24px 60px rgba(15,23,42,.25)}" +
        ".paila-city h3,.paila-city p,.paila-city button{font-family:Inter,system-ui,sans-serif;letter-spacing:normal;text-transform:none}" +
        ".paila-city p{line-height:1.45}.paila-city button{margin:0;padding:0;min-width:0}" +
        ".paila-city::backdrop{background:rgba(15,45,62,.47)}" +
        ".paila-city button{font:500 16px/1 Inter,system-ui,sans-serif;cursor:pointer}" +
        ".paila-city .x{position:absolute;top:12px;right:12px;width:32px;height:32px;border:0;border-radius:50%;background:#f1f5f9;color:#475569;font-size:22px}" +
        ".paila-city .pin{width:52px;height:52px;margin:0 auto 16px;border-radius:50%;background:#eff4ff;display:grid;place-items:center;font-size:26px}" +
        ".paila-city h3{margin:0 0 10px;font-size:19px;line-height:1.3;font-weight:700;color:#0f172a}" +
        ".paila-city p{margin:0 0 24px;font-size:15px;color:#64748b}" +
        ".paila-city .row{display:flex;gap:10px}" +
        ".paila-city .row button{flex:1;height:44px;border-radius:12px;border:1px solid #cbd5e1;background:#fff;color:#000}" +
        ".paila-city .row .go{background:#2563eb;border-color:#2563eb;color:#fff}";
      document.head.appendChild(st);
    }
    var d = document.createElement("dialog");
    d.className = "paila-city";
    // some pages zoom <html> to 82%; undo it so the popup is the same size everywhere
    d.style.zoom = 1 / (parseFloat(getComputedStyle(document.documentElement).zoom) || 1);
    d.setAttribute("aria-labelledby", "paila-city-title");
    d.innerHTML =
      '<button type="button" class="x" aria-label="Close">&times;</button>' +
      '<div class="pin" aria-hidden="true">\uD83D\uDCCD</div>' +
      '<h3 id="paila-city-title"></h3><p>Stock will change to what is available there.</p>' +
      '<div class="row"><button type="button" class="no" autofocus>Cancel</button><button type="button" class="go">Switch city</button></div>';
    d.querySelector("h3").textContent = "Switch from " + from + " to " + to + "?";
    d.addEventListener("click", function (e) {
      e.stopPropagation();
      if (e.target.closest(".go")) { d.close(); select(loc); }
      else if (e.target === d || e.target.closest(".x, .no")) {
        // a click on the padding also targets the dialog, so check it really landed outside
        var r = d.getBoundingClientRect();
        if (e.target !== d || e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) d.close();
      }
    });
    d.addEventListener("close", function () { d.remove(); });
    document.body.appendChild(d);
    d.showModal();
  }

  function select(loc) {
    current = loc;
    writeCookie(loc.id);
    paintName();
    paintSelected();
    document.dispatchEvent(new CustomEvent("paila:location-changed", { detail: loc }));
    global.location.reload();
  }

  function buildOptionsHtml() {
    return areas.map(function (a) {
      var selected = current && current.id === a.id;
      return (
        '<button type="button" class="paila-deliver-to-option' + (selected ? " is-selected" : "") + '" data-area-id="' + a.id + '">' +
          '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 21s7-7.5 7-12a7 7 0 1 0-14 0c0 4.5 7 12 7 12z"/><circle cx="12" cy="9" r="2.5"/></svg>' +
          '<span>' + a.name + '</span>' +
        '</button>'
      );
    }).join("");
  }

  function closePanel() {
    var panel = document.querySelector(".paila-deliver-to-panel");
    var trigger = document.querySelector(".paila-deliver-to-trigger");
    if (panel) panel.hidden = true;
    if (trigger) trigger.setAttribute("aria-expanded", "false");
  }

  function openPanel() {
    var panel = document.querySelector(".paila-deliver-to-panel");
    var trigger = document.querySelector(".paila-deliver-to-trigger");
    if (!panel) return;
    // Search and Deliver To must never be open together.
    if (global.PailaSearch && global.PailaSearch.collapse) global.PailaSearch.collapse();
    panel.hidden = false;
    if (trigger) trigger.setAttribute("aria-expanded", "true");
  }

  function togglePanel() {
    var panel = document.querySelector(".paila-deliver-to-panel");
    if (!panel) return;
    if (panel.hidden) openPanel(); else closePanel();
  }

  // On phones the Deliver-to control lives in a bar under the header instead of inside the hamburger menu.
  // It is the same element (same handlers, same stored city), just re-parented at the breakpoint.
  function placeDeliverTo() {
    var bar = document.getElementById("paila-m-deliver"), li = document.querySelector(".paila-deliver-to");
    if (!bar || !li || !global.matchMedia) return;
    var home = { parent: li.parentNode, next: li.nextSibling }, mq = global.matchMedia("(max-width: 767px)");
    function place() {
      if (mq.matches) bar.insertBefore(li, bar.firstChild);
      else if (li.parentNode !== home.parent) home.parent.insertBefore(li, home.next);
    }
    place();
    if (mq.addEventListener) mq.addEventListener("change", place); else mq.addListener(place);
  }

  function init() {
    placeDeliverTo();
    fetch(BASE + "auth/service-areas.php", { credentials: "same-origin" })
      .then(function (r) { return r.json().then(function (d) { return { status: r.status, body: d }; }); })
      .then(function (res) {
        var panel = document.querySelector(".paila-deliver-to-panel");
        if (!res.body.ok) {
          console.error("PAILA service-areas failed:", res.body.error || ("HTTP " + res.status));
          if (panel) panel.innerHTML = '<div class="paila-deliver-to-empty">Couldn\'t load locations.</div>';
          return;
        }
        areas = res.body.areas || [];
        if (!areas.length) {
          console.error("PAILA service-areas returned 0 rows — check service_areas table has status='active' rows.");
          if (panel) panel.innerHTML = '<div class="paila-deliver-to-empty">No locations available.</div>';
          return;
        }

        var fallback = areas.filter(function (a) { return a.name === DEFAULT_NAME; })[0] || areas[0];
        var shown = areaCookie() || fallback.id; // the city this page was drawn for
        current = areas.filter(function (a) { return a.id === shown; })[0] || fallback;
        writeCookie(current.id);
        // A city that was switched off: redraw once.
        if (shown !== current.id && areaCookie() === current.id) return global.location.reload();

        paintName();
        lockWidth();
        if (document.fonts && document.fonts.ready) document.fonts.ready.then(lockWidth);
        var rt; global.addEventListener("resize", function () { clearTimeout(rt); rt = setTimeout(lockWidth, 150); });

        if (panel) {
          panel.innerHTML = buildOptionsHtml();
          paintSelected();
        }
      })
      .catch(function (err) {
        console.error("PAILA service-areas request failed:", err);
        var panel = document.querySelector(".paila-deliver-to-panel");
        if (panel) panel.innerHTML = '<div class="paila-deliver-to-empty">Couldn\'t load locations.</div>';
      });

    var trigger = document.querySelector(".paila-deliver-to-trigger");
    if (trigger) {
      trigger.addEventListener("click", function (e) {
        e.preventDefault();
        e.stopPropagation();
        togglePanel();
      });
    }

    document.addEventListener("click", function (e) {
      var option = e.target.closest(".paila-deliver-to-option");
      if (option) {
        var id = Number(option.getAttribute("data-area-id"));
        var loc = areas && areas.filter(function (a) { return a.id === id; })[0];
        if (loc && loc.id !== (current && current.id)) confirmSwitch(loc);
        closePanel();
        return;
      }
      if (!e.target.closest(".paila-deliver-to")) closePanel();
    });

    document.addEventListener("keydown", function (e) {
      if (e.key === "Escape") closePanel();
    });
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }

  global.PailaLocation = { get: function () { return current; }, closePanel: closePanel };
})(window);
