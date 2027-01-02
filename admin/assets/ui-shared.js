/* PAILA notifications: compares stored records with the last seen state, so reloads never repeat an alert */
(function(){
var NK='paila.dnotif.v1',SK='paila.nstate.v1',LOW=5; /* shortcut: one threshold for every variant; store it per variant when products move to the database */
function J(k,d){try{var v=JSON.parse(localStorage.getItem(k));return v==null?d:v}catch(e){return d}}
function W(k,v){try{localStorage.setItem(k,JSON.stringify(v))}catch(e){console.error('Notification save failed',e)}}
function cfg(){return Object.assign({inapp:true,orders:true,tickets:true,reviews:true,stock:true,out:true},(J('paila.settings.v1',{})||{}).notify)}
function sync(){
 var st=J(SK,{}),n=cfg(),add=[];
 function push(kind,msg,page,oid,who,ref){if(n.inapp&&n[kind])add.push({id:'N'+Date.now()+Math.random().toString(36).slice(2,6),to:'admin',type:kind,msg:msg,who:who,page:page,oid:oid,ref:ref,at:Date.now(),read:false})}
 function diff(sec,key,val,cb){var list=J(key,null);if(!Array.isArray(list))return;var old=st[sec],now=Object.assign({},old);
  list.forEach(function(x){if(!x||!x.id)return;var v=val(x);if(old)cb(x,old[x.id],v);now[x.id]=v});st[sec]=now}
 diff('r','paila.reviews.v2',function(){return 1},function(r,was){if(!was)push('reviews',r.customer+' left a '+r.rating+'-star review for '+r.product,'reviews','',r.customer,r.id)});
 var P=J('paila.products.v2',null);
 if(Array.isArray(P)){
  var hubs=J('paila.hubs.v1',[]).map(function(h){return h.name});if(!hubs.length)hubs=['Kathmandu','Pokhara','Butwal','Chitwan','Biratnagar'];
  var old=st.s,now={},hit={};
  P.forEach(function(p){if(!p||p.del||p.status==='inactive')return;var vc=p.vcol||[],rows=p.inv;
   if(!rows){var c=Math.max(1,vc.length);rows=[];for(var v=0;v<c;v++){var t=Math.floor(p.stock/c)+(v<p.stock%c?1:0);rows.push(hubs.map(function(_,j){return Math.floor(t/hubs.length)+(j<t%hubs.length?1:0)}))}}
   rows.forEach(function(cells,v){var name=p.name+(vc[v]?' ('+vc[v][0]+')':'');cells.forEach(function(q,j){
    var k=(p.sku||p.name)+'|'+v+'|'+(hubs[j]||j),lv=q<=0?2:q<=LOW?1:0;now[k]=lv;
    if(old&&lv>(old[k]||0)){var id=(p.i!=null?p.i:p.name)+'|'+lv,g=hit[id]||(hit[id]={p:p,lv:lv,at:[]});g.at.push({name:name,hub:hubs[j]||'hub '+(j+1),q:q})}})})});
  Object.keys(hit).forEach(function(id){var g=hit[id],p=g.p,s=g.at[0],out=g.lv===2,head=(out?'Out of stock: ':'Low stock: ');
   var msg=g.at.length===1?head+s.name+' at '+s.hub+(out?' (0 available)':', '+s.q+' left (threshold '+LOW+')')
    :head+p.name+', '+g.at.length+' variant/hub stocks '+(out?'at 0':'at '+LOW+' or fewer');
   push(out?'out':'stock',msg,'products','',p.name,p.i)});
  st.s=now}
 W(SK,st);
 var all=add.concat(J(NK,[])),seen={},dirty=add.length;
 all.forEach(function(x){if(x.to!=='admin'||x.gone||(x.type!=='stock'&&x.type!=='out'))return;var k=x.type+'|'+x.who;if(seen[k]){x.gone=x.read=true;dirty=1}else seen[k]=1});
 if(dirty)W(NK,all.slice(0,300));
}
function mine(){return J(NK,[]).filter(function(x){return x.to==='admin'&&!x.gone})}
var csrf='';
function edit(fn){var a=J(NK,[]),ids=[];a.forEach(function(x){if(x.to!=='admin')return;var was=x.read;fn(x);if(!was&&x.read&&x.id.charAt(0)==='S')ids.push(+x.id.slice(1))});W(NK,a);paint();
 if(ids.length&&csrf)fetch('api-orders.php',{method:'POST',keepalive:true,credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},body:JSON.stringify({action:'read',ids:ids})}).catch(function(){})}
/* new-order alerts come from the database; localStorage only caches them for this panel */
function server(){if(document.hidden)return;fetch('api-orders.php?notes=1',{credentials:'same-origin',cache:'no-store'}).then(function(r){if(r.status===401)location.href='login.php';return r.json()}).then(function(d){
 if(!d.ok)return;csrf=d.csrf;if(d.counts){var ob=document.getElementById('ordersBadge'),tb=document.getElementById('tkBadge');if(ob)ob.textContent=d.counts.orders;if(tb){tb.textContent=d.counts.tickets;tb.hidden=!d.counts.tickets}}var gone={},n=cfg(),a=J(NK,[]);a.forEach(function(x){if(x.gone)gone[x.id]=1});
 var srv=n.inapp?d.notes.filter(function(x){return n[x.type]}):[];srv.forEach(function(x){if(gone[x.id])x.gone=true});
 W(NK,srv.concat(a.filter(function(x){return !(x.to==='admin'&&(x.type==='orders'||x.id.charAt(0)==='S'))})));paint()}).catch(function(){})}
setTimeout(server,400);setInterval(server,20000);
var missing=null,all=false;
function openNote(x){var to=dest(x);missing=to?null:x.id;edit(function(y){if(y.id===x.id)y.read=true});if(to)location.href=({orders:'orders.php',products:'products.php',reviews:'reviews.php','support-tickets':'support.php?v=support-tickets',returns:'returns.php'}[to[0]]||'index.php')+to[1];return to}
/* [page,hash] for the exact record, or null when it cannot be identified or no longer exists */
function dest(x){
 var m=String(x.msg);
 if(x.id.charAt(0)==='S')return x.type==='tickets'?['support-tickets','#'+x.ref]:['orders','#order/'+x.oid];
 function find(k,fn){var a=J(k,null);return Array.isArray(a)?a.find(fn):null}
 if(x.oid)return !Array.isArray(J('paila.orders.v1',null))||find('paila.orders.v1',function(o){return o.id===x.oid})?['orders','#order/'+x.oid]:null;
 if(x.type==='tickets'){var id=x.ref||(m.match(/TKT-\d+/)||[])[0],t=find('paila.tickets.v1',function(y){return y.id===id});return t?['support-tickets','#'+t.id]:null}
 if(x.type==='reviews'){var r=find('paila.reviews.v2',function(y){return x.ref!=null?y.id===x.ref:m===y.customer+' left a '+y.rating+'-star review for '+y.product});return r?['reviews','#review-'+r.id]:null}
 if(x.type==='stock'||x.type==='out'){var p=find('paila.products.v2',function(y){return !y.del&&(x.ref!=null?y.i===x.ref:y.name===x.who)});return p?['products','#name/'+encodeURIComponent(p.name)]:null}
 return null;
}
function paint(){
 var d=document,h=d&&d.querySelector('#ph .np'),p=h||d&&d.getElementById('notifPanel');if(!p)return;
 /* the shared header (#ph) replaces each page's own bell, so prefer it */
 var bell=h?d.querySelector('#ph [data-a=bell]'):d.getElementById('bellBtn');if(!bell)return;
 var box=d.getElementById('pnBox');
 if(!box){
  p.setAttribute('data-pn','');bell.setAttribute('data-pnb','');
  var css=d.createElement('style');css.textContent='[data-pn]>:not(#pnBox),[data-pnb]>:not(svg):not(#pnDot),#ph [data-pnb] .n{display:none!important}#pnBox{width:100%;box-sizing:border-box;padding:12px;cursor:default;text-align:left;color:var(--ink,#0f172a)}#pnBox button{border:0;background:none;color:inherit;cursor:pointer;font:inherit;text-align:left;margin:0;padding:0}#pnBox#pnBox .h{display:flex;align-items:center;justify-content:space-between;padding:0 2px 8px;margin-bottom:4px;border-bottom:1px solid #8882}#ph .np[data-pn]{width:330px}#pnBox#pnBox .h b{font-size:16px;font-weight:800}#pnBox#pnBox .h button{font-size:22px;line-height:1;opacity:.55}#pnBox .l{max-height:min(360px,calc(70vh - 240px));min-height:60px;overflow:auto}#pnBox#pnBox .r{display:flex;width:100%;box-sizing:border-box;gap:10px;align-items:flex-start;padding:9px;margin-top:4px;border-radius:12px}#pnBox#pnBox .r.u{background:#3b62d91f}#pnBox#pnBox .r:hover{background:#3b62d914}#pnBox#pnBox .r.u:hover{background:#3b62d92e}#pnBox button:focus-visible{outline:2px solid #2152d5;outline-offset:-2px}#pnBox .i{position:relative;flex:0 0 34px;height:34px;border-radius:50%;display:grid;place-items:center;color:#fff;font-weight:700;font-size:12px}#pnBox .i:after{content:"";position:absolute;right:0;bottom:0;width:9px;height:9px;border:2px solid var(--card,#fff);border-radius:50%;background:#16a34a}#pnBox .i.bad:after{background:#dc2626}#pnBox#pnBox .m{flex:1;min-width:0;font-size:13px;line-height:1.45;overflow-wrap:anywhere}#pnBox .t{opacity:.7}#pnBox .m strong{opacity:1;font-weight:700}#pnBox small{display:block;margin-top:2px;font-size:11.5px;opacity:.55}#pnBox small.n{opacity:1;color:#d97706;font-weight:600}#pnBox .l.x{max-height:calc(70vh - 220px)}#pnBox#pnBox .all{display:block;width:100%;box-sizing:border-box;margin-top:8px;min-height:38px;text-align:center;border:1px solid #8884;border-radius:9px;font-size:12.5px;font-weight:700}#pnBox .f{margin-top:6px}@media(pointer:coarse){#pnBox#pnBox .all,#pnBox#pnBox .f button{min-height:44px}}@media(max-height:500px){#ph .np[data-pn]{max-height:calc(100vh - 72px);overflow:auto}#pnBox#pnBox{padding-top:10px;padding-bottom:10px}#pnBox#pnBox .l{max-height:calc(100vh - 270px);min-height:70px}}#pnBox .e{padding:28px 8px;text-align:center;font-size:13px;opacity:.65}#pnBox .f{display:flex;gap:8px;margin-top:14px}#pnBox#pnBox .f button{flex:1;text-align:center;padding:8px;min-height:38px;border:1px solid #8884;border-radius:9px;font-size:12.5px;font-weight:700}#pnBox .f button:disabled{opacity:.4;cursor:default}#pnDot{position:absolute;top:-3px;right:-3px;min-width:16px;border-radius:9px;background:#e5484d;color:#fff;font:700 10px/16px sans-serif;text-align:center}';
  d.head.appendChild(css);
  var toast=function(e){var t=e.target.closest&&e.target.closest('[data-n]');if(!t||e.target.closest('button')||(e.type==='keydown'&&e.key!=='Enter'))return;var x=mine().filter(function(y){return y.id===t.dataset.n})[0];t.remove();if(x&&!openNote(x))d.defaultView.__T('No linked page: this item is unavailable.','warn')};
  d.addEventListener('click',toast,true);d.addEventListener('keydown',toast,true);box=d.createElement('div');box.id='pnBox';p.appendChild(box);box.addEventListener('click',function(e){e.stopPropagation()});
  var dot=d.createElement('span');dot.id='pnDot';bell.style.position='relative';bell.appendChild(dot);
 }
 var list=mine(),un=list.filter(function(x){return !x.read}).length,dt=d.getElementById('pnDot');dt.textContent=un>99?'99+':un;dt.hidden=!un;
 function el(tag,cls,text,click,parent){var e=d.createElement(tag);e.className=cls;if(text)e.textContent=text;if(click){e.type='button';e.onclick=click}parent.appendChild(e);return e}
 var old=box.querySelector('.l'),top=old?old.scrollTop:0;box.textContent='';
 var TYPE={orders:['Orders','#1677FF'],tickets:['Support','#7c3aed'],reviews:['Reviews','#8b5cf6'],stock:['Inventory','#d97706'],out:['Inventory','#e5484d'],accept:['Delivery','#0891b2'],pickup:['Delivery','#0891b2'],deliver:['Delivery','#16a34a'],reject:['Delivery','#e5484d'],issue:['Delivery','#d97706']};
 function ago(t){var m=Math.floor((Date.now()-new Date(t))/60000);return m<1?'Just now':m<60?m+' min ago':m<1440?Math.floor(m/60)+' hr ago':new Date(t).toLocaleDateString('en-US',{month:'short',day:'numeric',year:'numeric'})}
 /* bold the name and record ids, built as text nodes so stored text is never parsed as HTML */
 function rich(msg,who,parent){var esc=function(x){return x.replace(/[.*+?^${}()|[\]\\]/g,'\\$&')};
  var re=new RegExp('('+(who?esc(who)+'|':'')+'#[\\w-]+|TKT-\\d+)');String(msg).split(re).forEach(function(part,i){if(part)el(i%2?'strong':'span',i%2?'':'t',part,null,parent)})}
 var h=el('div','h','',null,box);el('b','','Notification',null,h);
 el('button','','\u00d7',function(){missing=null;all=false;if(p.closest('#ph'))p.hidden=true;else p.classList.remove('open')},h).setAttribute('aria-label','Close');
 var l=el('div','l'+(all?' x':''),'',null,box);if(!list.length)el('div','e',cfg().inapp?'No notifications':'Notifications are turned off in Settings.',null,l);
 list.forEach(function(x){var r=el('button','r'+(x.read?'':' u'),'',null,l),k=TYPE[x.type]||['Orders','#64748b'];
  r.type='button';
  el('span','i'+(/^(out|reject|issue)$/.test(x.type)?' bad':''),String(x.who||k[0]).split(' ').map(function(w){return w[0]}).slice(0,2).join('').toUpperCase(),null,r).style.background=k[1];
  var body=el('span','m','',null,r);rich(x.msg,x.who,body);el('small','',k[0]+' \u00b7 '+ago(x.at),null,body);
  if(x.id===missing)el('small','n','No linked page: this item is unavailable.',null,body);
  if(!x.read)r.setAttribute('aria-description','Unread');
  r.onclick=function(){openNote(x)}});
 if(list.length>3)el('button','all',all?'Show less':'View All Notifications',function(){all=!all;paint()},box).setAttribute('aria-expanded',all);
 l.scrollTop=top;
 var f2=el('div','f','',null,box);
 el('button','','Mark all as read',function(){edit(function(x){x.read=true})},f2).disabled=!un;
 el('button','','Clear all',function(){edit(function(x){x.gone=true;x.read=true})},f2).disabled=!list.length;
}
var tm;function soon(){clearTimeout(tm);tm=setTimeout(function(){sync();paint()},150)}
window.addEventListener('storage',soon);
document.addEventListener('load',function(e){if(e.target.tagName==='IFRAME')setTimeout(soon,100)},true);
window.paintNotes=paint;
soon();
})();


/* desktop quick view: the page behind does not scroll; phones keep the approved full-screen view */
(function(){var c=document.createElement('style');c.textContent='@media(min-width:641px){html:has(.qv.open){overflow:hidden;scrollbar-gutter:stable}.qv .qb{overscroll-behavior:contain}}';document.head.appendChild(c)})();
/* PAILA search: a working top-bar search plus suggestion dropdowns on the Orders, Customers and Discounts search boxes.
   Suggestions only list records that contain what is typed; picking one fills the box (section) or opens the record (top bar).
   shortcut: the top bar reads records saved in this browser (it loads missing sections unseen at start-up) and shows 2 hits per kind; transactions are not indexed. */
(function(){
var PG=[['Dashboard','admin-dashboard'],['Orders','orders'],['Customers','customers'],['Products','products'],['Discounts','discounts'],['Categories','categories'],['Riders','riders'],['Reviews','reviews'],['Support Tickets','support-tickets'],['Audit Logs','audit-logs'],['Analytics','analytics'],['Reports','reports'],['Expenses & Purchases','expenses'],['Suppliers','suppliers'],['Settings','settings'],['Returns & Cancellations','returns'],['Customer Transactions','transactions'],['Profile','profile']];
var CSS='.search{position:relative}.search input{flex:1;min-width:0;border:0;outline:0;background:none;font:inherit;font-size:14px;color:var(--ink)}.search input::placeholder{color:#7F8DA8}.search:focus-within{border-color:var(--blue);box-shadow:0 0 0 3px rgba(22,119,255,.14)}.fsearch{position:relative}'
+'.gsg{position:absolute;left:0;right:0;top:calc(100% + 6px);z-index:300;background:var(--card);border:1px solid var(--line);border-radius:10px;box-shadow:0 14px 34px -12px rgba(15,27,51,.3);padding:6px;max-height:340px;overflow:auto}.gsg[hidden]{display:none}'
+'.gsg .o{display:flex;align-items:center;gap:10px;padding:9px 10px;border-radius:8px;cursor:pointer;font-size:13.5px;color:var(--ink);min-width:0}.gsg .o.on{background:var(--search-bg)}.gsg .l{font-weight:600;white-space:nowrap}.gsg .s{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:var(--muted);font-size:12.5px}'
+'.gsg b{color:var(--blue)}.gsg .t{margin-left:auto;font-style:normal;font-size:11px;font-weight:600;color:var(--muted);background:var(--search-bg);border-radius:6px;padding:2px 7px}';
function raw(k){var v=null;try{v=localStorage.getItem(k)}catch(e){}if(v==null){try{v=top.__mem.localStorage[k]}catch(e){}}try{return JSON.parse(v)}catch(e){return null}}
function store(k){var a=raw(k);return Array.isArray(a)?a:[]}
var low=function(s){return String(s==null?'':s).toLowerCase()},flat=function(s){return low(s).replace(/[\s-]/g,'')};
function has(v,q){v=low(v);return v.indexOf(q)>=0||(flat(q).length>2&&flat(v).indexOf(flat(q))>=0)}
/* record = {f:[[label,value?],...], t:kind, go:fn}; the first field containing q is the suggestion, the others become its subtitle */
function find(recs,raw,per,max){var q=low(raw).trim();if(!q)return[];var seen={},out=[],n={};
 recs.forEach(function(r){var i=-1;for(var k=0;k<r.f.length;k++)if(r.f[k][0]&&has(r.f[k][0],q)){i=k;break}
  if(i<0&&r.force)i=0;if(i<0)return;var f=r.f[i],v=f.length>1?f[1]:f[0],key=(r.t||'')+'|'+low(v);if(seen[key])return;
  seen[key]=1;
  out.push({l:f[0],v:v,t:r.t,rec:r,s:r.f.filter(function(_,j){return j!==i&&r.f[j][0]}).map(function(x){return x[0]}).join(' \u00b7 '),r:low(f[0]).indexOf(q)===0?0:1})});
 return out.sort(function(a,b){return a.r-b.r}).filter(function(h){return!per||(n[h.t]=(n[h.t]||0)+1)<=per}).slice(0,max||8)}
function box(doc,inp,host,items,pick,per,max){
 var L=doc.createElement('div'),cur=-1,hits=[],quiet=false;L.className='gsg';L.id='sg'+Math.random().toString(36).slice(2,6);L.hidden=true;L.setAttribute('role','listbox');host.appendChild(L);
 inp.setAttribute('role','combobox');inp.setAttribute('aria-autocomplete','list');inp.setAttribute('aria-controls',L.id);inp.setAttribute('aria-expanded','false');
 function shut(){L.hidden=true;cur=-1;inp.setAttribute('aria-expanded','false')}
 function mark(){[].forEach.call(L.children,function(e,i){e.classList.toggle('on',i===cur);e.setAttribute('aria-selected',i===cur)})}
 function bold(p,t,q){var i=low(t).indexOf(q);if(i<0){p.textContent=t;return}p.appendChild(doc.createTextNode(t.slice(0,i)));var b=doc.createElement('b');b.textContent=t.slice(i,i+q.length);p.appendChild(b);p.appendChild(doc.createTextNode(t.slice(i+q.length)))}
 function draw(){var q=low(inp.value).trim();hits=find(items(),inp.value,per,max);L.textContent='';cur=-1;
  hits.forEach(function(h){var o=doc.createElement('div');o.className='o';o.setAttribute('role','option');
   var l=doc.createElement('span');l.className='l';bold(l,h.l,q);o.appendChild(l);
   if(h.s){var s=doc.createElement('span');s.className='s';s.textContent=h.s;o.appendChild(s)}
   if(h.t){var t=doc.createElement('em');t.className='t';t.textContent=h.t;o.appendChild(t)}
   o.addEventListener('mousedown',function(e){e.preventDefault();go(h)});L.appendChild(o)});
  L.hidden=!hits.length;inp.setAttribute('aria-expanded',String(!!hits.length))}
 function go(h){quiet=true;shut();pick(h,inp);quiet=false}
 inp.addEventListener('input',function(){if(!quiet&&!inp.__mute)draw()});
 inp.addEventListener('focus',function(){if(inp.value.trim())draw()});
 inp.addEventListener('blur',shut);
 inp.addEventListener('keydown',function(e){var k=e.key;if(k==='Escape'){shut();return}if(L.hidden||!hits.length)return;
  if(k==='ArrowDown'||k==='ArrowUp'){e.preventDefault();cur=(cur+(k==='ArrowDown'?1:-1)+hits.length)%hits.length;mark();L.children[cur].scrollIntoView({block:'nearest'})}
  else if(k==='Enter'){e.preventDefault();go(hits[cur<0?0:cur])}});
 return{redraw:function(){if(doc.activeElement===inp&&inp.value.trim())draw()}}}
/* open a section and fill its search box once it has finished loading */
var QID={suppliers:'gSearch',expenses:'gSearch',categories:'lq'};
function openWith(page,q){if(window.__PG===page){fill(q)}else{sessionStorage.setItem('paila.q',q);nav(page)}}
function fill(q){var i=document.getElementById(QID[window.__PG]||'q');if(i){i.value=q;i.__mute=1;i.dispatchEvent(new Event('input',{bubbles:true}));i.__mute=0}}
var SEC={orders:function(w){return(w.ORDERS||[]).map(function(o){return{f:[['#'+o.id,o.id],[o.customer],[o.phone]]}})},
 customers:function(w){return(w.D||[]).filter(function(c){return!c.del}).map(function(c){return{f:[[c.name],[c.phone],[c.email]]}})},
 products:function(w){return(w.D||[]).filter(function(p){return!p.del}).map(function(p){return{f:[[p.name],[p.sku]]}})},
 discounts:function(w){return(w.D||[]).filter(function(p){return w.hasD&&w.hasD(p)}).map(function(p){return{f:[[p.name],[p.sku]]}})}};
function globalRecs(){var r=[],add=function(t,pg,f,go){r.push({t:t,pg:pg,f:f,go:go})};
 PG.forEach(function(p){add('Page',p[1],[[p[0]]],function(){nav(p[1])})});
 var gone=((raw('paila.customers.v1')||{}).x)||[],seenC={},sh=raw('paila.shared.v3')||{},tax=raw('paila.taxonomy')||{};
 store('paila.orders.v1').forEach(function(o){if(!o||!o.id)return;add('Order','orders',[['#'+o.id,o.id],[o.customer],[o.phone]],function(){nav('orders','#order/'+o.id)});
  var k=String(o.phone||'').replace(/\D/g,'').slice(-10);if(k&&!seenC[k]&&gone.indexOf(k)<0){seenC[k]=1;add('Customer','customers',[[o.customer],[o.phone],[o.email]],k.length>6?function(){nav('customers','#customer/'+k)}:null)}});   /* customers are one per phone number, built from orders */
 store('paila.products.v2').forEach(function(p){if(!p||!p.name||p.del)return;add('Product','products',[[p.name],[p.sku]],p.i!=null?function(){nav('products','#product-'+p.i)}:null);if(p.dsc)add('Discount','discounts',[[p.name],[p.sku]])});
 DISC.forEach(function(p){add('Discount','discounts',[[p.name],[p.sku]])});
 store('paila.riders.v1').forEach(function(x){add('Rider','riders',[[x.name],[x.id],[x.phone],[x.email]],function(){nav('riders','#rider-'+x.id)})});
 store('paila.reviews.v2').forEach(function(x){add('Review','reviews',[[x.customer],[x.product],[x.id]],function(){nav('reviews','#review-'+x.id)})});
 store('paila.tickets.v1').forEach(function(x){add('Ticket','support-tickets',[[x.id],[x.subject],[x.name],[x.order]],function(){nav('support-tickets','#'+x.id)})});
 ((sh.SUP)||[]).forEach(function(x){add('Supplier','suppliers',[[x.name],[x.id],[x.phone],[x.email]],function(){nav('suppliers','#profile/'+x.id+'/overview')})});
 ((sh.EXP)||[]).forEach(function(x){add('Expense','expenses',[[x.desc],[x.id],[x.cat]])});
 ((sh.PUR)||[]).forEach(function(x){add('Purchase','expenses',[[x.id],[x.ref]],x.sup?function(){nav('expenses','#purchase/'+x.id+'/sup/'+x.sup)}:null)});
 ((raw('paila.rcm.v1')||{}).returns||[]).forEach(function(x){add('Return','returns',[[x.id],[x.orderId],[x.reason]],function(){nav('returns','#return/'+x.id)})});
 ((raw('paila.rcm.v1')||{}).cancels||[]).forEach(function(x){if(x&&x.id)add('Cancellation','returns',[[x.id],[x.orderId],[x.reason]],function(){nav('returns','#cancel/'+x.id)})});
 Object.keys(tax.cats||{}).forEach(function(c){add('Category','categories',[[c]],function(){nav('categories','#'+encodeURIComponent(c))})});
 SRV.list.slice().reverse().forEach(function(x){r.unshift({t:x.t,pg:'',force:true,f:[[x.l],[x.s]],go:function(){location.href=x.u}})});
 return r}
/* sections open on first use otherwise have no saved records yet, so load them once, unseen, in the background */
var DISC=[],SRV={ok:false,list:[]};   /* discounts are only kept in the Discounts page until someone saves a change, so copy them out when it loads */
function grab(w){try{if(w&&w.__PG==='discounts'&&w.D&&w.hasD)DISC=w.D.filter(w.hasD).map(function(p){return{name:p.name,sku:p.sku}})}catch(e){}}
function enhance(d){if(!d||!d.body||d.__sg)return;d.__sg=1;var w=d.defaultView;grab(w);var st=d.createElement('style');st.textContent=CSS;d.head.appendChild(st);
 var s=d.querySelector('.topbar .search'),sp=s&&s.querySelector('span');
 var own=/^(suppliers|reports)$/.test(w.__PG)&&d.getElementById('gSearch');
 if(own)s=own.parentNode;
 if(sp||own){var g=own||d.createElement('input');if(!own){g.type='text';g.placeholder=sp.textContent;g.setAttribute('aria-label','Search products, orders, customers');g.autocomplete='off';sp.replaceWith(g)}
  var bx=box(d,g,s,globalRecs,function(h){g.value='';if(own)g.dispatchEvent(new Event('input',{bubbles:true}));(h.rec.go||function(){openWith(h.rec.pg,h.v)})()},3,12),tm=0,seq=0;
  g.addEventListener('input',function(){clearTimeout(tm);var t=g.value.trim(),me=++seq;if(t.length<2){SRV.list=[];return}
   tm=setTimeout(function(){fetch('api-search.php?q='+encodeURIComponent(t),{credentials:'same-origin',cache:'no-store'}).then(function(r){if(r.status===401)location.href='login.php';return r.json()}).then(function(j){if(me!==seq||!j||!j.ok)return;SRV.ok=true;SRV.list=j.results||[];bx.redraw()}).catch(function(){})},200)})}
 var q=d.getElementById('q'),src=SEC[w.__PG];
 if(q&&src&&q.closest('.fsearch'))box(d,q,q.closest('.fsearch'),function(){return src(w)},function(h,i){i.value=h.v;i.dispatchEvent(new w.Event('input',{bubbles:true}))})}
function nav(n,h){location.href=({'admin-dashboard':'index.php',orders:'orders.php',customers:'customers.php',transactions:'transactions.php',returns:'returns.php',products:'products.php',inventory:'products.php',discounts:'discounts.php',categories:'categories.php',riders:'riders.php',reviews:'reviews.php',expenses:'expenses.php',suppliers:'suppliers.php',profile:'profile.php',analytics:'analytics.php',reports:'reports.php',settings:'settings.php','support-tickets':'support.php?v=support-tickets','audit-logs':'logs.php?v=audit-logs'}[n]||'index.php')+(h||'')}
enhance(document);var q=sessionStorage.getItem('paila.q');if(q){sessionStorage.removeItem('paila.q');setTimeout(function(){fill(q)},200)}
})();

/* real use of the page keeps the Admin signed in */
(function(){var s=document.createElement('script');s.src='assets/activity.js';document.head.appendChild(s)})();
/* name -> record links (no-ops when the record can't be found) */
(function(){
 var st=document.createElement('style'); st.textContent='.lk{color:inherit;text-decoration:none}.lk:hover,.lk:focus-visible{color:var(--blue);text-decoration:underline}'; document.head.appendChild(st);
 function ls(k){ try{ var a=JSON.parse(localStorage.getItem(k)||'[]'); return Array.isArray(a)?a:[]; }catch(e){ return []; } }
 function a(h,t){ return h?'<a class="lk" href="'+h+'">'+t+'</a>':t; }
 window.__lkc=function(phone,t){ var k=String(phone||'').replace(/\D/g,'').slice(-10); return a(k.length>6?'customers.php#customer/'+k:'',t); };
 window.__lkp=function(key,t){ var p=ls('paila.products.v2').filter(function(x){ return x&&!x.del&&x.i!=null&&(x.name===key||x.sku===key); })[0]; return a(p?'products.php#product-'+p.i:'',t); };
})();

/* admin name and email in the phone drawer come from the signed-in account, never from fixed text */
(function(){function p(){try{var a=JSON.parse(localStorage.getItem('paila.admin.v1'))||{};document.querySelectorAll('.dr-user small').forEach(function(e){e.textContent=a.email||''});document.querySelectorAll('.dr-user b').forEach(function(e){if(a.name)e.textContent=a.name})}catch(e){}}p();addEventListener('load',p);setTimeout(p,800);addEventListener('storage',p)})();

/* one Back link style everywhere: blue arrow + label, no box */
(function(){var s=document.createElement('style'),q=function(x){return['a.back','button.back','.xback','.backln','.pback','.uback','.sp-back','.dr-back','.cp-back','.ep-back'].map(function(c){return'html body '+c+x}).join(',')};
s.textContent=q('')+'{background:none!important;border:0!important;box-shadow:none!important;border-radius:0!important;width:auto!important;min-height:0!important;padding:0!important;margin:0 0 14px!important;color:var(--blue,#1677FF)!important;font-size:16px!important;font-weight:600!important;line-height:24px!important;text-decoration:none!important;gap:0!important;align-items:center;cursor:pointer}'
+q(' svg')+'{display:none!important}'+q('::before')+'{content:"\\2190";margin-right:10px}'+q('')+','+q(':hover')+','+q(':focus')+','+q(':active')+','+q(' *')+'{text-decoration:none!important}';
document.head.appendChild(s)})();
