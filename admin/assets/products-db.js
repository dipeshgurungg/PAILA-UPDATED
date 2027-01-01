/* Sends Add / Edit Product to the server. Loaded by admin/includes/products-ui.php. */
(function () {
  var busy = false;

  window.saveToServer = function (f, v) {
    if (busy) return;
    var p = editing > -1 ? D[editing] : null;
    var locations = {};
    LOC.forEach(function (city, j) { locations[city] = !!f.locs[j]; });
    var body = {
      pid: p ? p.pid : null, name: v.name, category: f.cat, sub: f.sub || '', desc: v.desc, price: v.price, disc: v.disc, status: f.status,
      useVar: f.useVar, vid: (f.vid || [])[0] || null, image: f.img, images: f.cat === 'Footwear' ? [] : f.imgs,
      colors: f.useVar ? f.vcol.map(function (name, i) {
        return { vid: (f.vid || [])[i] || null, name: name, hex: sw(name), image: f.vimg[i] || '', gallery: (f.vgal || [])[i] || [], stock: parseInt(f.vstock[i], 10) || 0 };
      }) : [],
      sizes: f.sizes, specs: v.spec, locations: locations
    };
    if (!f.useVar) body.stock = parseInt(f.vstock[0], 10) || 0;

    busy = true;
    toast('Saving and uploading images…');
    fetch('api-product-save.php', {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': window.PAILA_CSRF },
      body: JSON.stringify(body)
    }).then(function (r) {
      return r.text().then(function (t) {
        try { return JSON.parse(t); }
        catch (e) { throw new Error(r.status === 403 || r.redirected ? 'Your session expired. Sign in again in another tab, then reload.' : 'The server did not accept the save (HTTP ' + r.status + ').'); }
      });
    }).then(function (res) {
      if (!res.ok) throw new Error(res.error);
      sessionStorage.setItem('paila.savedProduct', res.pid);
      history.replaceState(null, '', location.pathname + location.search);
      location.reload();
    }).catch(function (e) { busy = false; toast(e.message || 'Could not reach the server.', 'err'); });
  };

  /* Manage Inventory saves through inventory.php, which takes a +/- change, not a total */
  window.saveStock = function (p, v, j, n, kind) {
    if (busy) return;
    var old = p.inv[v][j], change = n - old, vid = (p.vid || [])[v];
    ivEdit = -1;
    if (!change) return invPage();
    if (!vid) { invPage(); return toast('Save this product before changing its stock.', 'err'); }
    busy = true;
    fetch('inventory.php', {
      method: 'POST', credentials: 'same-origin', headers: { 'Accept': 'application/json' },
      body: new URLSearchParams({ csrf_token: window.PAILA_CSRF, variant_id: vid, service_area_id: window.PAILA_AREAS[j], quantity_change: change })
    }).then(function (r) {
      return r.json().catch(function () { throw new Error('Stock was not confirmed. Reload the page and check it.'); });
    }).then(function (res) {
      if (!res.ok) throw new Error(res.error);
      p.inv[v][j] = res.quantity; p.stock = sumInv(p); p.upd = new Date();
      p.log.unshift({ t: new Date().toISOString(), c: p.vcol[v] || 'Standard', l: LOC[j], a: res.quantity - change, b: res.quantity, k: kind || 'Manual adjustment' });
      saveD(); render(); okToast('Stock updated successfully.');
    }).catch(function (e) { invPage(); toast(e.message || 'Could not reach the server.', 'err'); })
      .then(function () { busy = false; });
  };

  /* after the reload, open the product that was just saved */
  window.addEventListener('load', function () {
    var pid = sessionStorage.getItem('paila.savedProduct');
    if (!pid) return;
    sessionStorage.removeItem('paila.savedProduct');
    var p = D.filter(function (x) { return String(x.pid) === pid; })[0];
    if (p) location.hash = '#product-' + p.i;
    okToast('Product saved. The shop now shows these images.');
  });
})();

// Status changes and deletes go to the database too. Deleting hides the product; old orders keep it.
// This file loads before the page script that defines saveD and D.
addEventListener('DOMContentLoaded', function () {
  if (typeof saveD !== 'function') return;
  var state = function (p) { return p.del ? 'deleted' : p.status === 'inactive' ? 'inactive' : 'active'; };
  var last = {}; D.forEach(function (p) { if (p.pid) last[p.pid] = state(p); });
  var local = saveD;
  saveD = function () {
    local.apply(this, arguments);
    D.forEach(function (p) {
      if (!p.pid || last[p.pid] === undefined || last[p.pid] === state(p)) return;
      var now = last[p.pid] = state(p);
      fetch('products.php', { method: 'POST', body: new URLSearchParams({ pid: p.pid, set_state: now, csrf_token: window.PAILA_CSRF }) })
        .then(function (r) { if (r.status !== 204) throw 0; })
        .catch(function () { alert('"' + p.name + '" was not saved. Refresh and try again.'); });
    });
  };
});
