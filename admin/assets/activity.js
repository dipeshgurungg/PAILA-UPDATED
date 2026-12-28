// Real use of an Admin page counts against the idle timer. Polls and scripted events do not.
(function(){
  var last = 0;
  function ping(e){
    if (!e.isTrusted || Date.now() - last < 30000) return;
    last = Date.now();
    fetch('api-activity.php', { method: 'POST', credentials: 'same-origin', keepalive: true, headers: { 'X-Paila-Activity': '1' } })
      .then(function(r){ if (r.status === 401) location.href = 'login.php'; }).catch(function(){});
  }
  ['pointerdown', 'keydown', 'input', 'wheel', 'touchstart'].forEach(function(t){ addEventListener(t, ping, { capture: true, passive: true }); });
})();
