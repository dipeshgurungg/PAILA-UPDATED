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
    var d = document.createElement("dialog");
    if (!d.showModal) { if (global.confirm("Do you really want to switch to " + loc.name + "?")) select(loc); return; }
    d.setAttribute("aria-labelledby", "paila-switch-title");
    d.style.cssText = "margin:auto;max-width:340px;width:calc(100% - 32px);border:0;border-radius:14px;padding:22px;box-shadow:0 16px 48px rgba(0,0,0,.25);font-family:inherit;color:#0F172A";
    d.innerHTML = '<form method="dialog"><h3 id="paila-switch-title" style="margin:0 0 8px;font-size:18px;line-height:1.3"></h3>' +
      '<p style="margin:0 0 18px;font-size:14px">Stock will change to what is available there.</p>' +
      '<div style="display:flex;gap:10px;justify-content:flex-end">' +
      '<button value="no" style="padding:9px 16px;border-radius:8px;border:1px solid #cbd5e1;background:#fff;cursor:pointer">Cancel</button>' +
      '<button value="yes" style="padding:9px 16px;border-radius:8px;border:0;background:#0F172A;color:#fff;cursor:pointer">Switch city</button></div></form>';
    d.querySelector("h3").textContent = "Switch from " + current.name + " to " + loc.name + "?";
    d.addEventListener("close", function () { if (d.returnValue === "yes") select(loc); d.remove(); });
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
