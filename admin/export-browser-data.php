<?php
require_once __DIR__ . '/includes/core.php';
admin_user();
// Loads no demo scripts on purpose: ui-demo-data.js can clear paila.* keys.
?><!doctype html><meta charset="utf-8"><title>Export browser data</title>
<p><button id="b">Download this browser's PAILA data</button> <span id="s"></span></p>
<script>
b.onclick = () => {
  const d = {};
  Object.keys(localStorage).filter(k => k.startsWith('paila.')).forEach(k => d[k] = localStorage.getItem(k));
  const a = document.createElement('a');
  a.href = URL.createObjectURL(new Blob([JSON.stringify(d, null, 2)], {type: 'application/json'}));
  a.download = 'paila-browser-data.json';
  a.click();
  s.textContent = Object.keys(d).length + ' keys exported';
};
</script>
