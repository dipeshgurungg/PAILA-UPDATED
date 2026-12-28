// Another tab saved newer records: keep typed input, never write the old copy over them.
(function(){
function bar(t){var b=document.createElement('div');b.id='staleBar';b.setAttribute('role','alert');
  b.style.cssText='position:fixed;left:12px;right:12px;top:12px;z-index:99999;background:#B42318;color:#fff;padding:12px 16px;border-radius:12px;font-weight:600';
  b.textContent=t;document.body.appendChild(b)}
addEventListener('click',function(e){if(window.__stale&&window.__PG==='settings'&&e.target.closest('[data-reset]'))location.reload()},true);
addEventListener('input',function(e){if(e.target.closest('#f'))window.__dirty=true},true);
addEventListener('click',function(e){if(!e.target.closest('#cx'))return;window.__dirty=false;if(window.__stale&&window.__PG==='profile')location.reload()},true);
addEventListener('storage',function(e){
  if(window.__PG==='profile'){
    if(window.__stale||e.key!=='paila.admin.v1')return;
    if(!window.__dirty)return location.reload();
    window.__stale=true;return bar('Another tab saved a newer profile, so these changes can’t be saved. Copy what you need, then press Cancel.');
  }
  if(window.__PG==='settings'){
    if(window.__stale||!/^paila\.(settings\.v1|hubs\.v1|rider\.maxactive)$/.test(e.key))return;
    if(!document.querySelector('button[type=submit].primary:not([disabled])'))return location.reload();
    window.__stale=true;return bar('Another tab saved newer settings, so these changes can’t be saved. Copy what you need, then press Reset.');
  }
  if(window.__stale||(e.key!=='paila.shared.v3'&&e.key!=='paila.expenses.v1'))return;
  window.__stale=true; // set before any reload, so pagehide cannot save the old copy
  var m=document.getElementById('epModal');
  if(!m||!m.classList.contains('open'))return location.reload();
  bar('Another tab saved newer records, so this form can’t be saved. Copy what you need, then close it to load them.');
  new MutationObserver(function(){if(!m.classList.contains('open'))location.reload()}).observe(m,{attributes:true});
});
['click','submit'].forEach(function(t){addEventListener(t,function(e){
  if(!window.__stale)return;
  if(t==='click'&&(!e.target.closest('#epModal button,#epModal a')||e.target.closest('[data-close]')))return;
  e.preventDefault();e.stopImmediatePropagation();
},true)});
})();
