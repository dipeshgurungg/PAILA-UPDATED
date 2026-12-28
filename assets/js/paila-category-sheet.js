/* Category pages (phones): tapping the dimmed backdrop (the .dd's ::after) closes the open Filters/Sort sheet. */
document.addEventListener('click', function (e) {
  var t = e.target;
  if (t && t.classList && t.classList.contains('dd') && t.classList.contains('open')) t.classList.remove('open');
});
document.addEventListener('keydown', function (e) {
  if (e.key === 'Escape') document.querySelectorAll('.dd.open').forEach(function (d) { d.classList.remove('open'); });
});
