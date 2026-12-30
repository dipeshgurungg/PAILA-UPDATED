/**
 * PAILA — Shared wishlist + add-to-cart (single source of truth).
 *
 * Works on any page with product cards (elements carrying
 * data-product-id, with a nested .product-wishlist heart and/or
 * .cart-button) and/or the navbar badges. Also drives standalone
 * hearts such as product-detail's #pmx-main-wishlist-btn, as long as
 * they carry their own data-product-id.
 *
 * Requires assets/js/paila-auth-guard.js loaded first (for login-gating
 * add actions — browsing/painting state never requires login).
 *
 * On pages not at the project root (e.g. user/dashboard.php) set
 *   window.PAILA_BASE = "../";
 * before including this script. Root pages (index.html,
 * product-detail.php, cart.php, checkout.php) need nothing extra.
 */
(function (global) {
  "use strict";

  var BASE = global.PAILA_BASE || "";
  var wishlistIds = null; // Set<string> — null until first loaded
  var cartIds = new Set(); // product ids currently in the cart (from nav-counts.php)

  function toast(o) { if (global.PailaToast) global.PailaToast.show(o); }
  function nameFor(el) {
    var host = el && el.closest("[data-product-id]");
    var t = host && host.querySelector(".product-title, h1, h3");
    return (t && t.textContent.trim()) || "Item";
  }

  /* ------------------------------------------------------------------ */
  /* Painting                                                            */
  /* ------------------------------------------------------------------ */
  function paintProduct(id, on) {
    document.querySelectorAll('[data-product-id="' + id + '"] .product-wishlist').forEach(function (el) {
      el.classList.toggle("active", on);
    });
    document.querySelectorAll('.pmx-main-wishlist[data-product-id="' + id + '"]').forEach(function (el) {
      el.classList.toggle("active", on);
    });
  }

  function paintAll() {
    if (!wishlistIds) return;
    wishlistIds.forEach(function (id) { paintProduct(id, true); });
  }

  // Cart buttons stay in their "Added" state for as long as the product is in the
  // cart (they used to flash back to "Add to Cart" after 2.5s). Idempotent, so it
  // is safe to run from the MutationObserver below.
  function paintCart() {
    document.querySelectorAll("[data-product-id] .cart-button").forEach(function (btn) {
      if (btn.dataset.paBusy) return;
      var id = btn.closest("[data-product-id]").getAttribute("data-product-id");
      var label = btn.querySelector(".button-color");
      var inCart = cartIds.has(id);
      if (label && btn.dataset.paOrig === undefined) btn.dataset.paOrig = label.textContent;
      btn.classList.toggle("added", inCart);
      if (label) {
        var want = inCart ? "Added \u2713" : btn.dataset.paOrig;
        if (label.textContent !== want) label.textContent = want;
      }
    });
  }

  // Cards can be (re)inserted after load — carousels, filters, Webflow — which
  // silently dropped the red heart / "Added" state. Repaint whenever nodes arrive.
  var repaintQueued = false;
  new MutationObserver(function (muts) {
    if (!muts.some(function (m) { return m.addedNodes.length; })) return;
    if (repaintQueued) return;
    repaintQueued = true;
    requestAnimationFrame(function () { repaintQueued = false; paintAll(); paintCart(); });
  }).observe(document.documentElement, { childList: true, subtree: true });

  function setBadge(el, count) {
    if (!el) return;
    if (count > 0) {
      el.textContent = count > 99 ? "99+" : String(count);
      el.hidden = false;
    } else {
      el.hidden = true;
    }
  }

  function refreshCounts() {
    fetch(BASE + "auth/nav-counts.php", { credentials: "same-origin" })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        [
          "paila-wishlist-badge", "paila-wishlist-badge-m",
          "topbarWishlistBadge", "topbarWishlistBadgeM",
        ].forEach(function (id) { setBadge(document.getElementById(id), d.wishlistCount); });
        [
          "paila-cart-badge", "paila-cart-badge-m",
          "topbarCartBadge", "topbarCartBadgeM",
        ].forEach(function (id) { setBadge(document.getElementById(id), d.cartCount); });
        var wc = document.getElementById("wishlistCount");
        if (wc) wc.textContent = d.wishlistCount;
        var cc = document.getElementById("cartCount");
        if (cc) cc.textContent = d.cartCount;
        cartIds = new Set((d.cartProductIds || []).map(String));
        paintCart();
      })
      .catch(function () {});
  }

  function loadWishlistIds(cb) {
    if (wishlistIds) { cb && cb(); return; }
    fetch(BASE + "auth/wishlist-ids.php", { credentials: "same-origin" })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        wishlistIds = new Set((d.ids || []).map(String));
        paintAll();
        cb && cb();
      })
      .catch(function () { wishlistIds = new Set(); cb && cb(); });
  }

  /* ------------------------------------------------------------------ */
  /* Wishlist toggle                                                     */
  /* ------------------------------------------------------------------ */
  function postWishlist(id, add) {
    return fetch(BASE + "user/api-wishlist-" + (add ? "add" : "remove") + ".php", {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ product_id: id }),
    }).then(function (r) { return r.json(); });
  }

  function toggleWishlist(id, heartEl) {
    var willAdd = !wishlistIds.has(id);
    var name = nameFor(heartEl);
    wishlistIds[willAdd ? "add" : "delete"](id);
    paintProduct(id, willAdd);
    refreshCounts();

    if (heartEl) {
      heartEl.style.transform = "scale(1.3)";
      setTimeout(function () { heartEl.style.transform = ""; }, 200);
    }

    postWishlist(id, willAdd).then(function (res) {
      if (!res.ok) { console.error("PAILA wishlist failed:", res.error); revertWishlist(id, willAdd, res.error); return; }
      if (willAdd) {
        toast({ type: "success", title: "Added to wishlist", message: name + " has been added to your wishlist.",
                action: { label: "View Wishlist", href: BASE + "user/dashboard.php#wishlist" } });
      } else {
        toast({ type: "info", title: "Item removed from wishlist", message: "You can restore this item for a few seconds.",
                action: { label: "Undo", onClick: function () { restoreWishlist(id, name); } } });
      }
    }).catch(function () { revertWishlist(id, willAdd); });
  }

  function restoreWishlist(id, name) {
    wishlistIds.add(id); paintProduct(id, true); refreshCounts();
    postWishlist(id, true).then(function (res) {
      if (!res.ok) { revertWishlist(id, true, res.error, "Unable to restore item"); return; }
      toast({ type: "success", title: "Item restored", message: name + " has been restored to your wishlist." });
    }).catch(function () { revertWishlist(id, true, null, "Unable to restore item"); });
  }

  function revertWishlist(id, hadAdded, why, title) {
    wishlistIds[hadAdded ? "delete" : "add"](id);
    paintProduct(id, !hadAdded);
    refreshCounts();
    toast({ type: "error", title: title || "Action failed", message: why || "Something went wrong. Please try again." });
  }

  /* ------------------------------------------------------------------ */
  /* Add to cart                                                         */
  /* ------------------------------------------------------------------ */
  function addToCart(id, btn) {
    if (btn && btn.dataset.paBusy) return; // already mid-flight
    var label = btn && btn.querySelector(".button-color");
    var name = nameFor(btn);
    if (btn) {
      if (btn.dataset.paOrig === undefined && label) btn.dataset.paOrig = label.textContent;
      btn.dataset.paBusy = "1";
      if (label) label.textContent = "Adding\u2026";
    }
    function done() { if (btn) { delete btn.dataset.paBusy; paintCart(); } }

    fetch(BASE + "user/api-cart-add.php", {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ product_id: id, quantity: 1 }),
    })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (res.ok) {
          cartIds.add(String(id));
          toast({ type: "success", title: "Added to cart", message: name + (res.already ? " is already in your cart. Change the quantity there." : " has been moved to your cart."),
                  action: { label: "View Cart", href: BASE + "cart.php" } });
          refreshCounts();
        } else {
          console.error("PAILA cart-add failed:", res.error);
          toast({ type: "error", title: "Unable to add to cart", message: res.error || "Something went wrong. Please try again." });
        }
        done();
      })
      .catch(function () {
        toast({ type: "error", title: "Action failed", message: "Network error. Please try again." });
        done();
      });
  }

  /* ------------------------------------------------------------------ */
  /* Delegated click handling — the only listener attached, ever.        */
  /* ------------------------------------------------------------------ */
  function withLogin(cb) {
    if (typeof global.PailaAuth === "undefined") { cb(); return; }
    global.PailaAuth.check(function (loggedIn) {
      if (!loggedIn) { global.PailaAuth.redirectToLogin(); return; }
      cb();
    });
  }

  document.addEventListener("click", function (e) {
    var heart = e.target.closest(".product-wishlist, .pmx-main-wishlist");
    if (heart) {
      e.preventDefault();
      e.stopPropagation();
      var host = heart.closest("[data-product-id]") || heart;
      var wid = host.getAttribute("data-product-id");
      if (!wid) return;
      withLogin(function () { loadWishlistIds(function () { toggleWishlist(wid, heart); }); });
      return;
    }

    var cartBtn = e.target.closest(".cart-button");
    if (cartBtn) {
      e.preventDefault();
      e.stopPropagation();
      var card = cartBtn.closest("[data-product-id]");
      var pid = card && card.getAttribute("data-product-id");
      if (!pid) return;
      withLogin(function () { addToCart(pid, cartBtn); });
    }
  });

  /* ------------------------------------------------------------------ */
  /* Init — paint hearts + badges for anyone already logged in.          */
  /* ------------------------------------------------------------------ */
  // Note: withLogin() redirects guests, which init must NOT do — painting
  // state on load should silently skip for guests, not gate the page.
  function initSoft() {
    if (typeof global.PailaAuth === "undefined") { loadWishlistIds(); refreshCounts(); return; }
    global.PailaAuth.check(function (loggedIn) {
      if (loggedIn) { loadWishlistIds(); refreshCounts(); }
    });
  }

  global.addEventListener("pageshow", function (e) {
    if (e.persisted) { wishlistIds = null; initSoft(); } // back/forward cache: re-sync with the DB
  });

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", initSoft);
  } else {
    initSoft();
  }

  global.PailaShop = { refreshCounts: refreshCounts, addToCart: addToCart };
})(window);
