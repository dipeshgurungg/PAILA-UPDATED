/* Shared mobile navigation. Kept deliberately presentation-only: data and routes remain existing sources of truth. */
(function(){
  if(document.querySelector('.paila-bottom-nav'))return;
  var path=location.pathname.toLowerCase();
  var active=path.indexOf('category')>-1?'categories':path.indexOf('dashboard')>-1?'profile':path.indexOf('search')>-1?'search':'home';
  var icon={home:'<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1Z"/>',search:'<circle cx="11" cy="11" r="6"/><path d="m20 20-4-4"/>',categories:'<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',profile:'<circle cx="12" cy="8" r="4"/><path d="M4 21c.8-4 3.4-6 8-6s7.2 2 8 6"/>'};
  // Search has its own focused screen; it is deliberately not a duplicate top-bar
  // action.  The other links point at the existing customer routes.
  // Links are built from the site root (derived from this script's own URL), so Home works from /user/, /login/ etc.
  var root=(function(){var el=document.currentScript,src=(el&&el.src)||'',i=src.indexOf('/assets/js/');return i>-1?src.slice(0,i+1):'';})();
  var links=[['home','Home',root+'index.html'],['search','Search',root+'search.php'],['categories','Categories',root+'category.php'],['profile','Profile',root+'user/dashboard.php']];
  var nav=document.createElement('nav');nav.className='paila-bottom-nav';nav.setAttribute('aria-label','Customer navigation');
  nav.innerHTML=links.map(function(x){return '<a class="'+(active===x[0]?'is-active':'')+'" href="'+x[2]+'"><svg viewBox="0 0 24 24" aria-hidden="true">'+icon[x[0]]+'</svg><span>'+x[1]+'</span></a>'}).join('');document.body.appendChild(nav);
  // The legacy Webflow catalogue used dollar placeholders in a few static
  // cards. Customer-visible money is presented consistently as NPR while the
  // live cart/checkout continue to calculate from their existing server data.
  function normaliseCurrency(root){
    var walker=document.createTreeWalker(root||document.body,NodeFilter.SHOW_TEXT);
    var node; while((node=walker.nextNode())){
      if(!node.parentElement || /script|style/i.test(node.parentElement.tagName)) continue;
      var text=node.nodeValue;
      if(text.indexOf('USD')>-1 || text.indexOf('$')>-1) node.nodeValue=text.replace(/USD\s*/g,'NPR ').replace(/\$/g,'Rs. ');
    }
  }
  normaliseCurrency();
  new MutationObserver(function(records){records.forEach(function(r){r.addedNodes.forEach(function(n){if(n.nodeType===1)normaliseCurrency(n);});});}).observe(document.body,{childList:true,subtree:true});
})();
