// Blue loading screen once per browser session: sets the flag the approved pages already read (top.__booted).
// Load first in <head> on every admin page that has the #preloader.
try{if(sessionStorage.getItem('paila.booted'))window.__booted=true;else sessionStorage.setItem('paila.booted','1')}catch(e){}
// signing out ends the session, so the next sign-in shows it once again
document.addEventListener('click',function(e){if(e.target.closest('a[href="logout.php"]'))try{sessionStorage.removeItem('paila.booted')}catch(x){}},true);
// paila.* records live in the database (api-state.php), never in browser storage; display preferences stay local.
// Old browser values stay untouched and unread, so export-browser-data.php can still export them.
(function(){
  var P=window.Storage&&Storage.prototype; if(!P) return;
  var mem=new Map(), saved=new Map(), keys=[], csrf='', used=false, queue=Promise.resolve(), get=P.getItem, set=P.setItem, del=P.removeItem;
  try{
    var x=new XMLHttpRequest(); x.open('GET','api-state.php',false); x.send(); // synchronous: page scripts read storage immediately
    var j=JSON.parse(x.responseText); if(j.ok){ window.PAILA_CITIES=j.cities; var off=j.citiesOff||[]; addEventListener('DOMContentLoaded',function(){ [].forEach.call(document.querySelectorAll('option'),function(o){ if(off.indexOf(o.textContent.trim())>-1) o.remove(); }); }); keys=j.keys; csrf=j.csrf; for(var k in j.state){ saved.set(k,j.state[k]); mem.set(k,j.state[k]); } }
  }catch(e){ console.error('Saved data could not be loaded',e); }
  // Writes made while the page loads are sample data, not edits: only save after the Admin does something.
  ['pointerdown','keydown','change'].forEach(function(t){ addEventListener(t,function(){ used=true; },true); });
  function seeding(){ var s=document.currentScript; return !!s && /demo-(data|seed)/.test(s.src); }
  function push(k,v){
    if(!used || keys.indexOf(k)<0 || saved.get(k)===v) return;
    saved.set(k,v);
    var body=JSON.stringify({key:k,value:v});
    queue=queue.then(function(){ return fetch('api-state.php',{method:'POST',keepalive:body.length<60000,headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},body:body}); })
      .then(function(r){ if(!r.ok) return r.json().then(function(j){ throw new Error(j.error); }); }).catch(function(e){ saved.delete(k); console.error('Not saved: '+k,e); if(window.__T) window.__T(e.message||'Change not saved. Refresh and try again.','err'); });
  }
  function held(s,k){ try{ return s===window.localStorage && /^paila\./.test(k) && k!=='paila.navTop'; }catch(e){ return false; } }
  P.getItem=function(k){ return held(this,k) ? (mem.has(String(k))?mem.get(String(k)):null) : get.call(this,k); };
  P.setItem=function(k,v){ if(!held(this,k)) return set.call(this,k,v); k=String(k); v=String(v); if(seeding()&&saved.has(k)) return; mem.set(k,v); push(k,v); };
  P.removeItem=function(k){ if(!held(this,k)) return del.call(this,k); k=String(k); if(seeding()&&saved.has(k)) return; mem.delete(k); if(saved.has(k)) push(k,null); };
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
