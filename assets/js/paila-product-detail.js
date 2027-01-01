/* Fills the product detail template (product-detail.php) with one product's data. */
(function () {
  "use strict";
  var $ = function (id) { return document.getElementById(id); };
  var all = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };
  var esc = function (s) { return String(s == null ? "" : s).replace(/[&<>"']/g, function (c) { return "&#" + c.charCodeAt(0) + ";"; }); };
  var rs = function (n) { return "Rs. " + Number(n).toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
  var toast = function (type, title, message) { if (window.PailaToast) window.PailaToast.show({ type: type, title: title, message: message }); };
  var toLogin = function () { location.href = "login/index.php?next=" + encodeURIComponent(location.pathname.split("/").pop() + location.search); };

  /* Colour name -> swatch, same palette as Admin > Products (plus its custom colours). */
  var HEX = { black: "#1E2433", white: "#FFFFFF", red: "#E5484D", blue: "#2F6BFF", green: "#22B45A", grey: "#8A93A6", gray: "#8A93A6", yellow: "#F5C518", orange: "#F97316", pink: "#EC4899", purple: "#8B5CF6", silver: "#E7E9EE" };
  try { JSON.parse(localStorage.getItem("paila.colors") || "[]").forEach(function (c) { HEX[c[0].toLowerCase()] = c[1]; }); } catch (e) {}
  var hex = function (name) { return HEX[String(name).toLowerCase()] || "#CBD5E1"; };

  var d = JSON.parse($("paila-pd-data").textContent);
  if (window.PailaCatalog && window.PailaCatalog.detail) d = window.PailaCatalog.detail(d, hex);
  else if (d.demo != null) d = null;
  if (!d) {
    document.querySelector(".paila-page-main .container").innerHTML = '<div class="pmx-reviews-empty"><h4>This product is no longer available.</h4><p><a href="index.html">Back to shop</a></p></div>';
    return;
  }

  if (!d.variants.length) d.variants = [{ id: null, name: "", stock: 0, images: [] }];
  d.variants.forEach(function (v) {
    if (!v.images.length) v.images = ["assets/images/logos/paila-mark.png"];
    if (!/^#[0-9a-f]{3,8}$/i.test(v.hex || "")) v.hex = hex(v.name);
  });

  /* ---------------- Product information ---------------- */
  var label = d.sub || d.category;
  document.title = d.name + " | PAILA";
  $("paila-title").textContent = d.name;
  $("paila-badge").textContent = label;
  $("paila-badge").hidden = !label;
  $("paila-desc").textContent = d.desc;
  $("paila-long-desc").textContent = d.desc || "No description has been added for this product yet.";
  $("paila-long-desc").style.whiteSpace = "pre-line";
  var original = $("paila-original-desc"); /* printed by product-detail.php for AirPods Max only */
  if (original) { $("paila-desc").textContent = original.dataset.tagline; $("paila-long-desc").replaceWith(original.content); }
  $("paila-breadcrumb").innerHTML = '<a href="./index.html">Home</a><span>&gt;</span><a href="' + esc(d.categoryHref) + '">' + esc(d.category) + "</a><span>&gt;</span>" +
    (d.sub ? "<span>" + esc(d.sub) + "</span><span>&gt;</span>" : "") + "<span>" + esc(d.name) + "</span>";
  $("paila-view-all").href = d.categoryHref;

  $("paila-price").textContent = rs(d.sale);
  if (d.sale < d.price) {
    $("paila-old-price").hidden = false;
    $("paila-old-price").innerHTML = '<span class="pmx-old-price">' + rs(d.price) + '</span> <span class="pmx-emi-unit">Save ' + Math.round((1 - d.sale / d.price) * 100) + "%</span>";
    $("paila-price").style.marginBottom = "4px";
  }

  var half = Math.ceil(d.specs.length / 2);
  $("paila-specs").innerHTML = d.specs.length ? [d.specs.slice(0, half), d.specs.slice(half)].map(function (col) {
    return '<div class="pmx-spec-col">' + col.map(function (r) { return '<div class="pmx-spec-row"><span>' + esc(r[0]) + "</span><span>" + esc(r[1]) + "</span></div>"; }).join("") + "</div>";
  }).join("") : '<p class="pmx-desc-text">No specifications have been added for this product yet.</p>';

  /* ---------------- Buy box: colour, size, quantity, stock ---------------- */
  var mainImg = $("paila-main-img"), card = $("paila-image-card");
  var variant = d.variants.filter(function (v) { return v.stock > 0; })[0] || d.variants[0];
  var size = d.sizes.length === 1 ? d.sizes[0] : null;
  var qty = 1, shownImage = variant.images[0];
  var cartQty = {};
  var inCart = []; /* "variantId:sizeId" lines of the database cart */
  var lineKey = function () { return variant.id + ":" + ((size && size.id) || 0); };
  var isInCart = function () { return d.demo == null && inCart.indexOf(lineKey()) !== -1; };
  var addBtn = $("paila-add-to-cart"), buyBtn = $("paila-buy-now"), addHtml = addBtn.innerHTML;
  var colourName = function (v) { return v.name ? d.name + " " + v.name : d.name; };

  function fallbackImage(v) {
    if (Number(d.id) === 1 || /airpods max/i.test(d.name || "")) {
      var colour = String(v && v.name || "").toLowerCase();
      var colours = { black: "black", white: "silver", silver: "silver", blue: "blue", pink: "pink" };
      return colours[colour] ? "assets/images/products/electronics/airpod-max-" + colours[colour] + ".png" : "assets/images/products/electronics/airpod-max.png";
    }
    return "assets/images/logos/paila-mark.png";
  }
  function showMain(src) { mainImg.onerror = function () { this.onerror = null; this.src = fallbackImage(variant); }; mainImg.src = src; mainImg.alt = colourName(variant); }

  /* One thumbnail per colour, as the original page; a colour with several photos shows its own photos. */
  function thumbs() {
    var perImage = d.variants.length === 1 || variant.images.length > 1;
    var list = perImage ? variant.images.map(function (src) { return { v: variant, src: src }; })
                        : d.variants.map(function (v) { return { v: v, src: v.images[0] }; });
    $("paila-thumbs").innerHTML = list.map(function (t) {
      var on = perImage ? t.src === shownImage : t.v === variant;
      return '<button type="button" class="paila-thumb' + (on ? " is-active" : "") + '" data-v="' + d.variants.indexOf(t.v) + '" data-src="' + esc(t.src) + '" aria-label="' + esc(t.v.name || d.name) + '"><img src="' + esc(t.src) + '" alt="' + esc(colourName(t.v)) + '" onerror="this.onerror=null;this.src=\'' + fallbackImage(t.v) + '\'"></button>';
    }).join("");
  }

  function paint() {
    showMain(shownImage);
    thumbs();
    all(".paila-swatch").forEach(function (b) { b.classList.toggle("is-active", d.variants[b.dataset.v] === variant); });
    all(".paila-size").forEach(function (b) { b.classList.toggle("is-active", d.sizes[b.dataset.s] === size); });
    var max = Math.min(variant.stock, 10); /* the cart API allows 10 per line */
    qty = Math.max(1, Math.min(qty, max));
    $("paila-qty-val").textContent = qty;
    $("paila-qty-minus").disabled = qty <= 1;
    $("paila-qty-plus").disabled = qty >= max;
    var n = variant.stock + (variant.stock === 1 ? " item" : " items");
    $("paila-stock-line").innerHTML = variant.stock <= 0 ? "<strong>Out of stock</strong>" : variant.stock <= 12 ? "Only <strong>" + n + "</strong> left!" : "<strong>" + n + "</strong> in stock";
    $("paila-stock-sub").textContent = variant.stock <= 0 ? "Currently unavailable" : variant.stock <= 12 ? "Don't miss it" : "Ready to order";
    addBtn.innerHTML = addHtml;
    addBtn.disabled = buyBtn.disabled = variant.stock <= 0;
    buyBtn.style.opacity = variant.stock <= 0 ? 0.6 : "";
    /* A line already in the cart changes quantity only on the cart page. */
    if (isInCart()) {
      $("paila-qty-val").textContent = cartQty[lineKey()] || qty;
      addBtn.textContent = "Added ✓";
      addBtn.disabled = $("paila-qty-minus").disabled = $("paila-qty-plus").disabled = true;
      $("paila-stock-sub").textContent = "In your cart. Change the quantity there.";
    }
  }
  /* pageshow also covers coming back with the Back button after editing the cart. */
  window.addEventListener("pageshow", function () {
    fetch("auth/nav-counts.php", { credentials: "same-origin" })
      .then(function (r) { return r.json(); })
      .then(function (res) { inCart = res.cartLines || []; cartQty = res.cartQty || {}; paint(); })
      .catch(function () {});
  });

  function setVariant(v) { variant = v; shownImage = v.images[0]; paint(); }

  var coloured = d.variants.filter(function (v) { return v.name; });
  $("paila-color-block").hidden = !coloured.length;
  $("paila-swatches").innerHTML = d.variants.map(function (v, i) {
    if (!v.name) return "";
    var title = v.name + (v.stock > 0 ? "" : " (out of stock)");
    return '<button type="button" class="paila-swatch' + (v.stock > 0 ? "" : " is-out") + '" style="--swatch: ' + v.hex + '" data-v="' + i + '" aria-label="' + esc(title) + '" title="' + esc(title) + '"></button>';
  }).join("");
  $("paila-size-block").hidden = !d.sizes.length;
  $("paila-sizes").innerHTML = d.sizes.map(function (s, i) { return '<button type="button" class="paila-size" data-s="' + i + '">' + esc(s.value) + "</button>"; }).join("");

  $("paila-swatches").onclick = function (e) { var b = e.target.closest(".paila-swatch"); if (b) setVariant(d.variants[b.dataset.v]); };
  $("paila-sizes").onclick = function (e) { var b = e.target.closest(".paila-size"); if (b) { size = d.sizes[b.dataset.s]; paint(); } };
  $("paila-qty-minus").onclick = function () { qty--; paint(); };
  $("paila-qty-plus").onclick = function () { qty++; paint(); };

  var thumbBar = $("paila-thumbs");
  thumbBar.onclick = function (e) {
    var b = e.target.closest(".paila-thumb");
    if (!b) return;
    var v = d.variants[b.dataset.v];
    if (v !== variant) return setVariant(v);
    shownImage = b.dataset.src; paint();
  };
  /* Hover zoom: previews the hovered thumbnail and magnifies the main image (original behaviour). */
  thumbBar.addEventListener("mousemove", function (e) {
    var b = e.target.closest(".paila-thumb");
    if (!b) return;
    var r = b.getBoundingClientRect();
    showMain(b.dataset.src);
    mainImg.style.transformOrigin = ((e.clientX - r.left) / r.width) * 100 + "% " + ((e.clientY - r.top) / r.height) * 100 + "%";
    card.classList.add("is-zoomed");
  });
  thumbBar.addEventListener("mouseleave", function () { card.classList.remove("is-zoomed"); showMain(shownImage); });
  paint();

  /* ---------------- Add to Cart / Shop Now ---------------- */
  function order(buyNow) {
    if (d.demo != null) return toast("info", "Demo product", "The cart is not connected for demo products yet.");
    if (d.sizes.length && !size) return toast("info", "Choose a size", "Please select a size first.");
    if (size && !size.id) return toast("info", "Size not available for ordering", "This size is not saved in the store database yet.");
    if (isInCart()) { location.href = "cart.php"; return; } /* Shop Now must not reset the quantity */
    addBtn.disabled = buyBtn.disabled = true;
    fetch("user/api-cart-add.php", {
      method: "POST", credentials: "same-origin", headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ product_id: d.id, variant_id: variant.id, size_id: size && size.id, quantity: qty, set: buyNow })
    }).then(function (r) {
      if (r.status === 401) { toLogin(); return; }
      return r.json().then(function (res) {
        if (res.ok && buyNow) { location.href = "checkout.php"; return; }
        paint();
        if (!res.ok) return toast("error", "Unable to add to cart", res.error || "Please try again.");
        inCart.push(lineKey());
        cartQty[lineKey()] = res.quantity;
        paint();
        toast("success", res.already ? "Already in your cart" : "Added to cart", res.already ? "Change the quantity on the cart page." : d.name + " has been added to your cart.");
        if (window.PailaShop) window.PailaShop.refreshCounts();
      });
    }).catch(function () { paint(); toast("error", "Action failed", "Network error. Please try again."); });
  }
  addBtn.onclick = function () { order(false); };
  buyBtn.onclick = function () { order(true); };

  if (d.demo != null) $("pmx-main-wishlist-btn").addEventListener("click", function () { toast("info", "Demo product", "The wishlist is not connected for demo products yet."); });

  $("paila-check-postal").onclick = function () {
    var code = $("paila-postal").value.trim();
    $("paila-postal-msg").textContent = code ? "Delivery is available for " + code + "." : "Please enter a postal code.";
  };

  /* ---------------- You May Also Like (the site's product card) ---------------- */
  var star = '<img src="assets/icons/star.svg" loading="lazy" alt="" class="product-star">';
  var db = d.demo == null ? " data-db" : ""; /* keeps the demo catalogue off database cards */
  $("paila-similar").innerHTML = d.similar.map(function (p) {
    return '<div class="product-single-item"' + db + ' data-paila-url="' + esc(p.url) + '" data-product-id="' + esc(p.id) + '">' +
      '<div class="product-thumbnail-wrap cursor-off">' + (p.disc >= 5 ? '<span class="paila-discount-badge">' + Math.round(p.disc) + '% OFF</span>' : '') + '<img src="' + esc(p.image) + '" loading="lazy" alt="' + esc(p.name) + '" class="deal-image" onerror="this.onerror=null;this.src=\'assets/images/logos/paila-mark.png\'">' +
      '<div class="product-wishlist"><img src="assets/icons/icon-product.svg" loading="lazy" alt=""></div></div>' +
      '<div class="product-content"><div class="product-title-wrap"><h3 class="product-title">' + esc(p.name) + '</h3><div class="product-price">' + rs(p.price) + (p.list > p.price ? ' <del style="opacity:.55;font-size:.8em">' + rs(p.list) + '</del>' : '') + '</div></div>' +
      '<div class="product-color">' + esc(p.desc) + "</div>" +
      (p.reviews ? '<div class="product-rating mb-15"><div class="star-wrap">' + new Array(Math.round(p.rating) + 1).join(star) + '</div><div class="total-rating">(' + p.reviews + ")</div></div>" : "") +
      '<div class="is-magnetic"><div class="btn-wrapper"><a href="#" class="primary-button border cart-button w-inline-block"><div class="button-content"><div class="button-color color-black">Add to Cart</div></div></a></div></div></div></div>';
  }).join("");

  /* Phones: the homepage card (same markup as paila_card() in config/products.php, styled by paila-cards.css). */
  var phone = document.createElement("div");
  phone.className = "paila-grid paila-similar-m";
  phone.innerHTML = d.similar.map(function (p) {
    var link = esc(p.url);
    return '<div class="paila-card"' + db + ' data-product-id="' + esc(p.id) + '"><div class="pc-media"><a href="' + link + '" aria-label="' + esc(p.name) + '"><img src="' + esc(p.image) + '" alt="" loading="lazy" decoding="async" onerror="this.onerror=null;this.src=\'assets/images/logos/paila-mark.png\'"></a>' +
      (p.disc > 0 ? '<span class="pc-badge">-' + Number(p.disc) + "%</span>" : "") +
      '<div class="product-wishlist" role="button" tabindex="0" aria-label="Add to wishlist"><img src="assets/icons/icon-product.svg" alt=""></div></div>' +
      '<h3 class="pc-name"><a href="' + link + '">' + esc(p.name) + '</a></h3><div class="pc-price">' +
      (p.list > p.price ? rs(p.price) + ' <del style="opacity:.55;font-size:.8em">' + rs(p.list) + "</del>"
        : "Rs. " + Number(p.price).toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 })) +
      '</div><a href="#" class="cart-button" role="button">Add to Cart</a></div>';
  }).join("");
  $("paila-similar").after(phone);

  /* ---------------- Ratings and reviews ---------------- */
  var reviews = d.reviews, visible = 3;
  var filter = $("pmx-review-filter"), sort = $("pmx-review-sort"), list = $("pmx-reviews-list"), more = $("pmx-load-more-reviews");
  var helpful = {};

  function stars(rating) {
    var pct = (rating / 5) * 100;
    return '<span class="pmx-star-fill"><span class="pmx-star-fill-bg">★★★★★</span><span class="pmx-star-fill-fg" style="width:' + pct + '%">★★★★★</span></span>';
  }

  function summary() {
    var n = reviews.length, dist = [0, 0, 0, 0, 0, 0], sum = 0;
    reviews.forEach(function (r) { dist[r.rating]++; sum += r.rating; });
    var avg = n ? (sum / n).toFixed(1) : 0, word = n === 1 ? " review" : " reviews";
    $("paila-rating-row").setAttribute("aria-label", n ? "Rated " + avg + " out of 5" : "Not rated yet");
    $("paila-rating-row").innerHTML = '<span class="pmx-stars" aria-hidden="true">' + stars(Number(avg)) + "</span>" +
      (n ? '<span class="pmx-rating-score">' + avg + '</span><span class="pmx-rating-sep">|</span><a href="#" data-to-reviews>' + n + word + "</a>" : '<a href="#" data-to-reviews>No reviews yet</a>') +
      (d.sold > 0 ? '<span class="pmx-rating-sep">|</span><span>Sold ' + d.sold + "</span>" : "");
    $("pmx-reviews-tab-label").textContent = "Reviews (" + n + ")";
    $("pmx-reviews-list-heading").textContent = "All Reviews (" + n + ")";
    $("pmx-reviews-heading").textContent = "Based on " + n + word;
    $("pmx-reviews-score").textContent = avg;
    $("pmx-stars-lg").innerHTML = stars(Number(avg));
    $("pmx-rating-bars").innerHTML = [5, 4, 3, 2, 1].map(function (s) {
      var pct = n ? Math.round((dist[s] / n) * 100) : 0;
      return '<div class="pmx-rating-bar-row"><span>' + s + ' ★</span><div class="pmx-bar"><div style="width:' + pct + '%"></div></div><span>' + pct + "% (" + dist[s] + ")</span></div>";
    }).join("");
    ["pmx-reviews-top", "pmx-reviews-controls", "pmx-reviews-list-heading"].forEach(function (id) { $(id).hidden = !n; });
  }

  function reviewCard(r) {
    var on = !!helpful[r.id];
    var menu = r.mine ? "" : '<div class="pmx-review-more"><button type="button" class="pmx-more-btn" aria-label="More options" data-more>⋮</button><div class="pmx-more-menu" hidden>' +
      (r.reported ? '<button type="button" disabled>Already reported</button>'
                  : ["spam", "inappropriate", "misleading", "other"].map(function (x) { return '<button type="button" data-reason="' + x + '">Report: ' + x + "</button>"; }).join("")) + "</div></div>";
    return '<div class="pmx-review" data-id="' + r.id + '"><div class="pmx-review-head"><div class="pmx-avatar">' + esc(r.initial) + '</div><div class="pmx-review-meta"><div class="pmx-review-name">' + esc(r.name) +
      (r.verified ? '<span class="pmx-verified">✓ Verified Purchase</span>' : "") + '</div><div class="pmx-review-sub"><span class="pmx-stars-sm" aria-hidden="true">' + stars(r.rating) + '</span><span class="pmx-review-time">' + esc(r.dateLabel) + "</span></div></div>" + menu + "</div>" +
      '<p class="pmx-review-title">' + esc(r.title) + '</p><p class="pmx-review-text">' + esc(r.text) + "</p>" +
      '<div class="pmx-review-actions"><button type="button" class="pmx-helpful-btn' + (on ? " is-active" : "") + '" data-helpful>' +
      '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M7 11v9H4a1 1 0 0 1-1-1v-7a1 1 0 0 1 1-1h3Zm0 0 4.5-8a2 2 0 0 1 3.6 1.5L14 9h5a2 2 0 0 1 2 2.3l-1.2 7A2 2 0 0 1 17.8 20H10a3 3 0 0 1-3-3v-6Z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/></svg>' +
      "Helpful (" + (on ? 1 : 0) + ")</button></div></div>";
  }

  function render() {
    var out = reviews.filter(function (r) { return filter.value === "all" || r.rating === Number(filter.value); });
    if (sort.value === "recent") out.sort(function (a, b) { return b.ts - a.ts; });
    if (sort.value === "highest") out.sort(function (a, b) { return b.rating - a.rating; });
    if (sort.value === "lowest") out.sort(function (a, b) { return a.rating - b.rating; });
    list.hidden = !reviews.length;
    $("pmx-reviews-empty").hidden = !!reviews.length;
    list.innerHTML = out.slice(0, visible).map(reviewCard).join("") || '<p style="color: var(--pmx-muted); font-size: 14px; padding: 24px 0;">No reviews match this filter.</p>';
    more.hidden = visible >= out.length;
  }

  filter.onchange = sort.onchange = function () { visible = 3; render(); };
  more.onclick = function () { visible += 3; render(); };

  function post(url, body) {
    return fetch(url, { method: "POST", credentials: "same-origin", headers: { "Content-Type": "application/json" }, body: JSON.stringify(body) })
      .then(function (r) { if (r.status === 401) { toLogin(); throw 0; } return r.json(); });
  }

  list.addEventListener("click", function (e) {
    var row = e.target.closest(".pmx-review");
    if (!row) return;
    var r = reviews.filter(function (x) { return String(x.id) === row.dataset.id; })[0];
    if (e.target.closest("[data-helpful]")) { helpful[r.id] = !helpful[r.id]; return render(); }
    if (e.target.closest("[data-more]")) { var m = row.querySelector(".pmx-more-menu"); m.hidden = !m.hidden; return; }
    var reason = e.target.closest("[data-reason]");
    if (reason) post("user/api-review-report.php", { review_id: r.id, reason: reason.dataset.reason }).then(function (res) {
      if (!res.ok) return toast("error", "Could not report", res.error);
      r.reported = true; render(); toast("success", "Reported", "Thanks. This review was sent for moderation.");
    }).catch(function () {});
  });
  document.addEventListener("click", function (e) {
    if (!e.target.closest(".pmx-review-more")) all(".pmx-more-menu", list).forEach(function (m) { m.hidden = true; });
    var link = e.target.closest("[data-to-reviews]");
    if (link) { e.preventDefault(); $("pmx-reviews-tab-label").click(); $("pmx-tabs-card").scrollIntoView({ behavior: "smooth" }); }
  });

  /* ---------------- Write a review ---------------- */
  var panel = $("pmx-write-review"), prompt_ = $("pmx-write-review-prompt"), form = $("pmx-review-form"), error = $("pmx-form-error");
  var title = $("pmx-review-title"), body = $("pmx-review-body"), starBtns = all(".pmx-star-input-btn"), rating = 0;

  function paintStars(v) { starBtns.forEach(function (b) { var on = Number(b.dataset.value) <= v; b.classList.toggle("is-filled", on); b.textContent = on ? "★" : "☆"; }); }
  starBtns.forEach(function (b) {
    b.onmouseenter = function () { paintStars(Number(b.dataset.value)); };
    b.onclick = function () { rating = Number(b.dataset.value); paintStars(rating); };
  });
  $("pmx-star-input").onmouseleave = function () { paintStars(rating); };
  title.oninput = function () { $("pmx-title-count-val").textContent = title.value.length; };
  body.oninput = function () { $("pmx-char-count-val").textContent = body.value.length; };

  function closePanel() {
    panel.hidden = true; prompt_.hidden = false; rating = 0; paintStars(0); form.reset(); form.hidden = false; error.hidden = true;
    $("pmx-title-count-val").textContent = $("pmx-char-count-val").textContent = "0";
  }
  all("[data-action='open-write-review']").forEach(function (b) {
    b.onclick = function () {
      if (d.demo != null) return toast("info", "Demo product", "Reviews are not connected for demo products yet.");
      if (d.loggedIn && !d.canReview) return toast("info", "Buy to review", "Only customers who bought this product can write a review.");
      prompt_.hidden = true; panel.hidden = false; $("pmx-review-success").hidden = true;
      form.hidden = !d.loggedIn; $("pmx-login-prompt").hidden = d.loggedIn;
      $("pmx-login-link").href = "login/index.php?next=" + encodeURIComponent(location.pathname.split("/").pop() + location.search);
      panel.scrollIntoView({ behavior: "smooth", block: "center" });
    };
  });
  $("pmx-write-review-close").onclick = $("pmx-cancel-review").onclick = closePanel;
  function fail(msg) { error.hidden = false; error.textContent = msg; }
  form.onsubmit = function (e) {
    e.preventDefault();
    if (!rating) return fail("Please select a star rating.");
    if (!title.value.trim()) return fail("Please add a short review title.");
    if (body.value.trim().length < 10) return fail("Your review should be at least 10 characters.");
    error.hidden = true;
    var mine = { rating: rating, title: title.value.trim(), text: body.value.trim() };
    post("user/api-review-submit.php", { product_id: d.id, rating: mine.rating, title: mine.title, body: mine.text }).then(function (res) {
      if (!res.ok) return fail(res.error);
      reviews.unshift({ id: res.review_id, name: "You", initial: "Y", rating: mine.rating, title: mine.title, text: mine.text, mine: true, verified: false, ts: Date.now(), dateLabel: "Just now" });
      filter.value = "all"; sort.value = "recent"; summary(); render();
      form.hidden = true; $("pmx-review-success").hidden = false;
    }).catch(function (x) { if (x !== 0) fail("Could not save your review. Please try again."); });
  };

  summary();
  render();
})();
