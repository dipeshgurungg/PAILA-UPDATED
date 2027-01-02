/* Adds the CSRF token to every same-site request that changes something. */
(function () {
  var send = window.fetch;
  window.fetch = function (input, init) {
    var method = ((init && init.method) || (input && input.method) || "GET").toUpperCase();
    var url = new URL((input && input.url) || input, location.href);
    if (method !== "GET" && method !== "HEAD" && url.origin === location.origin) {
      var token = /(?:^|; )paila_csrf=([a-f0-9]+)/.exec(document.cookie);
      if (token) {
        var headers = new Headers((init && init.headers) || (input && input.headers) || {});
        if (!headers.has("X-CSRF-Token")) headers.set("X-CSRF-Token", token[1]); // a page's own token wins
        init = Object.assign({}, init, { headers: headers });
      }
    }
    return send.call(this, input, init);
  };
})();
