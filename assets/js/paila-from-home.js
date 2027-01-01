// Page opened straight from the home page: phones show "Back to Home" instead of the breadcrumb trail.
(function () {
  try {
    var r = new URL(document.referrer), dir = location.pathname.replace(/[^\/]*$/, '');
    if (r.origin === location.origin && [dir, dir + 'index.php', dir + 'index.html'].indexOf(r.pathname) > -1)
      document.documentElement.classList.add('paila-from-home');
  } catch (e) {}
})();
