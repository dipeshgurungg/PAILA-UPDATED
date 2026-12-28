/**
 * PAILA — Deliver To location selector.
 *
 * No delivery-location state existed anywhere in the project before this
 * (checked: no session/cookie/localStorage/JS var named anything like
 * deliveryLocation/selectedLocation/deliver_to). This is the one and only
 * place that state now lives — localStorage, so it survives Home → Product
 * → Cart → Checkout without a login requirement (guests can pick a
 * delivery destination same as any storefront). If a real backend
 * location system gets built later, this is the single spot to repoint.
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
  var STORAGE_KEY = "paila_delivery_location";
  var DEFAULT_NAME = "Kathmandu"; // used only if present in the real fetched list
  var areas = null; // [{id,name}, ...] once loaded
  var current = null; // {id,name}

  function readStored() {
    try {
      var raw = localStorage.getItem(STORAGE_KEY);
      return raw ? JSON.parse(raw) : null;
    } catch (e) { return null; }
  }

  function writeStored(loc) {
    try { localStorage.setItem(STORAGE_KEY, JSON.stringify(loc)); } catch (e) {}
  }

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

  function select(loc) {
    current = loc;
    writeStored(loc);
    paintName();
    paintSelected();
    document.dispatchEvent(new CustomEvent("paila:location-changed", { detail: loc }));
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

        var stored = readStored();
        var byId = stored && areas.filter(function (a) { return a.id === stored.id; })[0];
        current = byId || areas.filter(function (a) { return a.name === DEFAULT_NAME; })[0] || areas[0];
        if (!byId) writeStored(current);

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
        if (loc) select(loc);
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
