/* Homepage (mobile): fill the New Arrivals carousel with the 8 newest products from the database.
   Server renders the cards (new-arrivals.php?fragment=1) so the markup has one source of truth.
   If the request fails, the original static tabs stay visible. */
(function () {
  var box = document.querySelector('.paila-na');
  if (!box) return;
  fetch('new-arrivals.php?fragment=1&limit=8', { credentials: 'same-origin' })
    .then(function (r) { return r.ok ? r.text() : Promise.reject(); })
    .then(function (html) {
      if (!html.trim()) return;
      box.querySelector('.paila-na-track').innerHTML = html;
      box.closest('.product-tab-area').classList.add('paila-na-ready');
    })
    .catch(function () {});
})();
