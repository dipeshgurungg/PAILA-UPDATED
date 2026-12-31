// Blue loading screen once per browser session: sets the flag the approved pages already read (top.__booted).
// Load first in <head> on every admin page that has the #preloader.
try{if(sessionStorage.getItem('paila.booted'))window.__booted=true;else sessionStorage.setItem('paila.booted','1')}catch(e){}
// signing out ends the session, so the next sign-in shows it once again
document.addEventListener('click',function(e){if(e.target.closest('a[href="logout.php"]'))try{sessionStorage.removeItem('paila.booted')}catch(x){}},true);
// Records never touch browser storage: paila.* keys live in memory, except display preferences.
// Old browser values stay untouched and unread, so export-browser-data.php can still export them.
(function(){
  var P=window.Storage&&Storage.prototype; if(!P) return;
  var mem=new Map(), get=P.getItem, set=P.setItem, del=P.removeItem;
  function held(s,k){ try{ return s===window.localStorage && /^paila\./.test(k) && !/^paila\.(theme|navTop|motion)$/.test(k); }catch(e){ return false; } }
  P.getItem=function(k){ return held(this,k) ? (mem.has(String(k))?mem.get(String(k)):null) : get.call(this,k); };
  P.setItem=function(k,v){ if(held(this,k)) mem.set(String(k),String(v)); else set.call(this,k,v); };
  P.removeItem=function(k){ if(held(this,k)) mem.delete(String(k)); else del.call(this,k); };
})();

// Smooth section changes: sidebar and top bar stay put, only the page content cross-fades.
(function(){
  var st=document.createElement('style');
  st.textContent='@view-transition{navigation:auto}'
   +'@media(min-width:861px){.sidebar{view-transition-name:sidebar}.topbar{view-transition-name:topbar}}'
   +'::view-transition-group(sidebar),::view-transition-group(topbar),::view-transition-old(sidebar),::view-transition-new(sidebar),::view-transition-old(topbar),::view-transition-new(topbar){animation:none!important}'
   +'::view-transition-old(root){animation:ptOut .12s ease both}::view-transition-new(root){animation:ptIn .2s ease both}'
   +'@keyframes ptOut{to{opacity:0}}@keyframes ptIn{from{opacity:0}}'
   +'@media(prefers-reduced-motion:reduce){::view-transition-group(*),::view-transition-old(*),::view-transition-new(*){animation:none!important}}'
   +'html body .content{animation:none!important}';
  document.head.appendChild(st);
})();
