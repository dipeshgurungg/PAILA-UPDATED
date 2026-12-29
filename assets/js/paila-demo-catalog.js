/* UI stage only: shows the Admin demo catalog on the storefront. Does nothing until the Admin demo has run in this browser. */
(function () {
  var KEY = 'paila.products.v2';
  function load() {
    try { var a = JSON.parse(localStorage.getItem(KEY)); return Array.isArray(a) && a.some(function (p) { return p.pid; }) ? a : null; }
    catch (e) { return null; }
  }
  var P = load() || [];
  /* Database products (catalog-data.php) win over the browser demo copy: photos always, other details once edited in Admin. */
  (window.PAILA_DB || []).forEach(function (r) {
    var p = P.filter(function (x) { return x.pid === r.pid; })[0];
    if (!p) { if (r.name) P.push(Object.assign({ i: 'db' + r.pid, sub: '', disc: 0 }, r)); return; }
    if (r.edited) { var sub = p.sub; Object.assign(p, r); p.del = 0; p.sub = sub; }
    else {
      if (r.thumb) { p.vcol = r.vcol; p.vimg = r.vimg; p.img = r.img; p.imgs = r.imgs; p.thumb = r.thumb; }
      p.disc = Number(r.disc) || 0; p.dsc = r.dsc || null;
    }
  });
  var NOW = new Date();
  var TAX = {}; try { TAX = JSON.parse(localStorage.getItem('paila.taxonomy')) || {}; } catch (e) {}
  var meta = function (c) { return (TAX.meta || {})[c] || {}; };
  var sale = function (p) {
    var d = p.dsc;
    if (!(p.disc >= 5)) return p.price;
    if (d && (d.on === false || d.start && new Date(d.start) > NOW || d.end && new Date(d.end) < NOW)) return p.price;
    if (d && d.type === 'fixed' && Math.max(1, Math.round(d.value / p.price * 100)) === p.disc) /* same rule as Admin Discounts */ return Math.max(0, p.price - d.value);
    return Math.max(0, Math.round(p.price * (1 - p.disc / 100)));
  };
  var rs = function (n) { return 'Rs. ' + n.toLocaleString('en-US'); };
  var shown = function (p) { return !(p.del || p.status === 'inactive' || meta(p.cat).active === false); };
  var slug = function (s) { return String(s).toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, ''); };
  var PAGE_CAT = { tech: 'Tech', bags: 'Bags', travel: 'Travel', footwear: 'Footwear', books: 'Books', furniture: 'Furniture' };
  var GROUP = { Furniture: 'Furniture Deals', Books: 'Books Deals', Tech: 'Gadgets Deals' };
  var deal = function (p) { return (p.dsc && p.dsc.cat) || GROUP[p.cat] || 'Fashion Deals'; };
  var dealList = function (g) { return P.filter(function (p) { return shown(p) && deal(p) === g && sale(p) < p.price && !(p.dsc && p.dsc.vis === false); }); };
  window.PailaCatalog = {
    grid: function (k, C, IMG) {
      var custom = new URLSearchParams(location.search).get('c'), name = custom || PAGE_CAT[k];
      var list = P.filter(function (p) { return p.cat === name && shown(p); });
      if (custom) { C.n = name; C.s = meta(name).desc || ''; }
      if (meta(name).active === false) C.s = 'This category is currently unavailable.';
      var subs = ((TAX.cats || {})[name] || []).filter(function (s) { return s.active !== false; });
      if (subs.length || custom) C.sub = subs.map(function (s) { return s.name; });
      C.ob = C.tb = list.map(function (p) { return p.brand; }).filter(function (b, i, a) { return b && a.indexOf(b) === i; });
      C.max = Math.max(1000, Math.ceil(Math.max.apply(null, [0].concat(list.map(sale))) / 1000) * 1000);
      ['pmin', 'pmax'].forEach(function (i, n) { var e = document.getElementById(i); if (e) { e.max = C.max; e.step = 1; e.value = n ? C.max : 0; } });
      return list.map(function (p) {
        var u = img(p), s = subs.filter(function (x) { return x.id === p.sub || slug(name + ' ' + x.name) === p.sub; })[0];
        IMG[u] = u;
        var discountPct = p.price > 0 && p.disc >= 5 ? (p.price - sale(p)) / p.price * 100 : 0;
        return [p.name, p.desc || '', sale(p), u, s ? s.name : '', 0, p.brand || '', p.stock <= 0, discountPct];
      });
    },
    deals: function (g, sample, IMG) {
      /* shortcut: groups with no managed products keep nothing, so no unmanaged price is advertised */
      return dealList(g).map(function (p) { var u = img(p); IMG[u] = u; return [p.name, p.desc || '', p.price, u, 0, (p.price - sale(p)) / p.price * 100]; });
    }
  };

  function categories() {
    var off = Object.keys(TAX.meta || {}).filter(function (c) { return meta(c).active === false; });
    Object.keys(PAGE_CAT).forEach(function (k) {
      var hide = off.indexOf(PAGE_CAT[k]) > -1;
      document.querySelectorAll('a[href="' + k + '-category.php"]').forEach(function (a) { if (a.classList.contains('shop-category-single-item')) return; /* the six homepage tiles always show */
        (a.closest('.swiper-slide') || a).style.display = hide ? 'none' : ''; });
    });
  }

  /* promo cards: link to the deals pages; the percentage comes only from active discounts (wording in includes/home-deals.php) */
  function banners() {
    var pages = ['furniture', 'books', 'fashion', 'gadgets'];
    document.querySelectorAll('.get-discount-single-item').forEach(function (b, n) {
      var go = function () { location.href = pages[n] + '-deals.php'; };
      b.style.cursor = 'pointer'; b.setAttribute('role', 'link'); b.tabIndex = 0;
      var h = q('[data-deal]', b);
      if (h) {
        var max = Math.floor(Math.max.apply(null, [0].concat(dealList(h.dataset.deal).map(function (p) { return (p.price - sale(p)) / p.price * 100; }))));
        if (max > 0) { h.textContent = h.dataset.title; h.nextElementSibling.textContent = h.dataset.amount.replace('{percent}', max); }
      }
      b.onclick = go; b.onkeydown = function (e) { if (e.key === 'Enter') go(); };
    });
  }
  var q = function (s, r) { return (r || document).querySelector(s); };
  var off = function (p) { return !shown(p); };
  var key = function (p) { return String(p.pid || 'n' + p.i); };
  var find = function (id) { return P.filter(function (p) { return key(p) === String(id); })[0]; };
  var money = function (p) { return rs(sale(p)); };
  function price(el, p) { if (!el) return; var h = money(p) + (sale(p) < p.price ? ' <del style="opacity:.55;font-size:.8em">' + rs(p.price) + '</del>' : ''); if (el.dataset.pa !== h) { el.dataset.pa = h; el.innerHTML = h; } }
  var url = function (p) { return p.pid ? 'product.php?id=' + p.pid : 'product.php?demo=' + p.i; };
  var img = function (p) { return ((p.vimg || []).filter(Boolean)[0] || p.img || p.thumb || (p.imgs || [])[0] || '').replace(/^\.\.\//, ''); };
  function set(el, v) { if (el && el.textContent !== v) el.textContent = v; }
  function src(el, v) { if (el && v && el.getAttribute('src') !== v) el.setAttribute('src', v); }

  function card(c, p) {
    var box = c.classList.contains('paila-card') || c.classList.contains('product-single-item');
    if (!box) return;
    var hide = off(p) || (c.closest('.headphones-showcase') && !onDeal(p)) ? 'none' : '';
    if (c.style.display !== hide) { c.style.display = hide; var s = c.closest('.swiper'); if (s && s.swiper) s.swiper.update(); }
    set(q('.pc-name a', c) || q('.product-title', c), p.name);
    price(q('.pc-price', c) || q('.product-price', c), p);
    set(q('.product-color', c), p.desc || '');
    src(q('.pc-media img', c) || q('img.deal-image', c), img(p));
    var media = q('.product-thumbnail-wrap, .product-tab-thumbnail-wrap', c), badge = media && q('.paila-discount-badge', media), pct = p.price > 0 ? Math.round((p.price - sale(p)) / p.price * 100) : 0;
    if (media && pct >= 5) {
      if (!badge) { badge = document.createElement('span'); badge.className = 'paila-discount-badge'; media.insertBefore(badge, media.firstChild); }
      set(badge, pct + '% OFF');
    } else if (badge) badge.remove();
    Array.prototype.forEach.call(c.querySelectorAll('.pc-name a, .pc-media a'), function (a) { if (a.getAttribute('href') !== url(p)) a.setAttribute('href', url(p)); });
    var btn = q('.cart-button', c);
    if (btn) {
      var label = q('.button-color', btn) || btn, out = p.stock <= 0;
      if (out) { btn.dataset.paBusy = '1'; btn.setAttribute('aria-disabled', 'true'); btn.style.opacity = '.5'; set(label, 'Out of Stock'); }
      else if (btn.getAttribute('aria-disabled')) { delete btn.dataset.paBusy; btn.removeAttribute('aria-disabled'); btn.style.opacity = ''; set(label, 'Add to Cart'); }
    }
  }

  function onDeal(p) { return shown(p) && sale(p) < p.price && !(p.dsc && p.dsc.vis === false); }
  function prepend(template, p) {
    var list = template.parentNode;
    if (q('[data-product-id="' + key(p) + '"]', list)) return;
    var c = template.cloneNode(true);
    c.setAttribute('data-product-id', key(p)); c.removeAttribute('data-paila-url'); c.removeAttribute('data-db'); c.removeAttribute('style');
    Array.prototype.forEach.call(c.querySelectorAll('.product-rating, .pc-badge' + (p.pid ? '' : ', .product-wishlist')), function (x) { x.remove(); });
    list.insertBefore(c, list.firstChild);
    card(c, p);
    var s = c.closest('.swiper'); if (s && s.swiper) s.swiper.update();
  }

  /* products added in Admin go to the front of the New Arrivals lists */
  function added() {
    var demo = P.filter(function (p) { return !p.pid && !off(p); });
    /* seeded products share one created_at, so anything later was added in Admin */
    var db = (window.PAILA_DB || []).filter(function (r) { return r.created; });
    var seeded = db.map(function (r) { return r.created; }).sort()[0];
    var fresh = db.filter(function (r) { return r.created > seeded; })
      .sort(function (a, b) { return a.created < b.created ? -1 : a.created > b.created ? 1 : a.pid - b.pid; })
      .map(function (r) { return find(r.pid); }).filter(function (p) { return p && !off(p); });
    /* the homepage track and new-arrivals.php already render database products newest first */
    [[q('.paila-na-track > [data-product-id]'), demo], [q('.w-tab-pane[data-w-tab="Sneakers"] .product-single-item[data-product-id]'), demo.concat(fresh)], [q('.paila-card[data-product-id]'), demo]].forEach(function (x, n, all) {
      var a = x[0];
      if (!a || all.some(function (y, m) { return m < n && y[0] === a; }) || a.closest('.paila-similar-grid, .paila-similar-m')) return;
      x[1].forEach(function (p) { prepend(a, p); });
    });
  }

  /* Today's Best Deals: discounted products only */
  function bestDeals() {
    var area = q('.headphones-showcase'), first = area && q('.product-single-item[data-product-id]', area);
    if (!first) return;
    var deals = P.filter(onDeal);
    deals.forEach(function (p) { prepend(first, p); });
    Array.prototype.forEach.call(area.querySelectorAll('.product-single-item[data-product-id]'), function (c) {
      var p = find(c.getAttribute('data-product-id'));
      if (p) card(c, p); else if (c.style.display !== 'none') c.style.display = 'none';
    });
    var hide = deals.length ? '' : 'none';
    if (area.style.display !== hide) area.style.display = hide;
  }

  /* Product page: lay the Admin demo's values over the server data. null = not available. */
  window.PailaCatalog.detail = function (d, hex) {
    var p = d.demo != null ? P.filter(function (x) { return String(x.i) === String(d.demo); })[0] : find(d.id);
    if (!p) return d.demo != null ? null : d;
    if (d.demo == null) { /* database product: the database wins; the demo only fills labels it leaves blank */
      var s = ((TAX.cats || {})[p.cat] || []).filter(function (x) { return x.id === p.sub || slug(p.cat + ' ' + x.name) === p.sub; })[0];
      if (s) d.sub = s.name;
      if (!d.specs.length) d.specs = (p.spec || []).filter(function (r) { return r[0] && r[1]; });
      var v = d.variants[0], c = p.vcol || [];
      if (d.variants.length === 1 && !v.name && c.length === 1) { v.name = c[0]; v.hex = hex(c[0]); }
      return d;
    }
    if (off(p)) return null;
    var path = function (s) { return String(s || '').replace(/^\.\.\//, ''); };
    var uniq = function (a) { return a.map(path).filter(function (s, i, all) { return s && all.indexOf(s) === i; }); };
    var sub = ((TAX.cats || {})[p.cat] || []).filter(function (x) { return x.id === p.sub || slug(p.cat + ' ' + x.name) === p.sub; })[0];
    d.name = p.name; d.desc = p.desc || ''; d.price = p.price; d.sale = sale(p);
    d.sub = sub ? sub.name : '';
    if (!d.specs.length) d.specs = (p.spec || []).filter(function (r) { return r[0] && r[1]; });
    if (!d.sizes.length) d.sizes = (p.sizes || []).slice().sort(function (a, b) { return a - b; }).map(function (v) { return { id: null, value: String(v) }; });
    var cols = p.vcol || [];
    d.category = p.cat; d.categoryHref = PAGE_CAT[p.cat.toLowerCase()] ? p.cat.toLowerCase() + '-category.php' : 'category.php';
    d.variants = (cols.length ? cols : ['']).map(function (c, i) {
      var stock = p.inv && p.inv[i] ? p.inv[i].reduce(function (a, b) { return a + b; }, 0) : p.stock;
      var images = uniq([(p.vimg || [])[i]].concat(i ? [] : [p.img], p.imgs || []));
      return { id: null, name: c, hex: hex(c), stock: stock, images: images.length ? images : uniq([img(p)]) };
    });
    d.similar = P.filter(function (x) { return x !== p && x.cat === p.cat && shown(x); }).slice(0, 4).map(function (x) {
      return { url: url(x), id: key(x), name: x.name, desc: x.desc || '', price: sale(x), list: x.price, disc: x.disc >= 5 ? x.disc : 0, image: img(x), reviews: 0 };
    });
    return d;
  };

  function apply() {
    Array.prototype.forEach.call(document.querySelectorAll('[data-product-id]'), function (c) { var p = !c.hasAttribute('data-db') && find(c.getAttribute('data-product-id')); if (p) card(c, p); });
    added();
    bestDeals();
    /* grid pages render their own cards: match them by name */
    document.querySelectorAll('#g .product-single-item').forEach(function (c) { var p = named(c); if (p) price(q('.product-price', c) || q('.pc-price', c), p); });
  }
  function named(c) { var i = c && q('img.deal-image', c); return i && P.filter(function (p) { return p.name === i.alt && shown(p); })[0]; }

  /* card clicks open the matching detail page; out-of-stock and Admin-only products never reach the cart API */
  window.addEventListener('click', function (e) {
    var c = e.target.closest('.product-single-item[data-product-id], .paila-card[data-product-id]');
    var p = c && !c.hasAttribute('data-db') && find(c.getAttribute('data-product-id'));
    var g = !p && e.target.closest('#g .product-single-item'), n = named(g);
    if (n && !e.target.closest('.cart-button, .product-wishlist')) location.href = url(n);
    if (!p) return;
    var cart = e.target.closest('.cart-button');
    if (cart && (p.stock <= 0 || !p.pid)) {
      e.preventDefault(); e.stopImmediatePropagation();
      if (window.PailaToast) window.PailaToast.show({ type: 'info', title: p.stock <= 0 ? 'Out of stock' : 'Demo product', message: p.stock <= 0 ? p.name + ' is not available right now.' : 'The cart is not connected for demo products yet.' });
    } else if (!cart && !e.target.closest('.product-wishlist')) {
      e.preventDefault(); e.stopImmediatePropagation(); location.href = url(p);
    }
  }, true);

  categories(); banners(); apply();
  var wait;
  new MutationObserver(function () { clearTimeout(wait); wait = setTimeout(apply, 100); }).observe(document.body, { childList: true, subtree: true });
  window.addEventListener('storage', function (e) { if (e.key === KEY) location.reload(); });
})();
