/**
 * PAILA — Auth Guard
 * Gates "Add to Cart" / "Buy Now" / checkout actions behind login.
 * Browsing, viewing products, and everything else remains fully open.
 *
 * Include this on any page that needs to know login state, then call
 * PailaAuth.check(callback) once and PailaAuth.requireLogin(event) on
 * the click handlers you want to protect.
 */
(function (global) {
  "use strict";

  var _loggedIn = null;
  var _pending = [];

  function resolvePending() {
    _pending.forEach(function (cb) { cb(_loggedIn); });
    _pending = [];
  }

  function check(cb) {
    if (_loggedIn !== null) { cb(_loggedIn); return; }
    _pending.push(cb);
    if (_pending.length > 1) return; // fetch already in flight

    // Path to auth/check-session.php is the same from any page at
    // project root (index.html, product-detail.php, cart.php,
    // checkout.php are all at root).
    fetch("auth/check-session.php", { credentials: "same-origin" })
      .then(function (r) { return r.json(); })
      .then(function (d) { _loggedIn = !!d.loggedIn; resolvePending(); })
      .catch(function () { _loggedIn = false; resolvePending(); });
  }

  /**
   * Attach to a click handler in the CAPTURE phase so it runs before
   * any existing (bubble-phase) click handlers on the same element.
   * If not logged in: blocks the action and redirects to login.
   * If logged in: does nothing, lets the existing behaviour proceed.
   */
  function guardClick(selector, opts) {
    opts = opts || {};
    document.querySelectorAll(selector).forEach(function (el) {
      el.addEventListener(
        "click",
        function (e) {
          if (_loggedIn === true) return; // allowed — let it proceed
          e.preventDefault();
          e.stopImmediatePropagation();
          redirectToLogin();
        },
        true // capture phase — runs before existing bubble-phase handlers
      );
    });
  }

  function redirectToLogin() {
    var next = encodeURIComponent(window.location.pathname + window.location.search);
    window.location.href = "login/index.php?next=" + next;
  }

  /** Redirect immediately if the current page itself requires login
   *  (used on checkout.html, which has no server-side guard of its own). */
  function requirePageLogin() {
    check(function (loggedIn) {
      if (!loggedIn) redirectToLogin();
    });
  }

  global.PailaAuth = {
    check: check,
    guardClick: guardClick,
    requirePageLogin: requirePageLogin,
    redirectToLogin: redirectToLogin,
  };
})(window);
