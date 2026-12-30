/* Customer Complaints, Support and Returns. All data lives in the database (user/api-support.php). */
(function(){
const root=document.getElementById('psx'),dlg=document.getElementById('psxDlg');
const $=s=>root.parentNode.querySelector(s);
const esc=t=>String(t??'').replace(/[&<>"']/g,c=>'&#'+c.charCodeAt(0)+';');
const svg=d=>`<svg viewBox="0 0 24 24" aria-hidden="true"><path d="${d}"/></svg>`;
const CHAT='M21 11.5a8.4 8.4 0 0 1-12.4 7.4L3 21l2.1-5.3A8.5 8.5 0 1 1 21 11.5z',BOX='M12 3l8 4v10l-8 4-8-4V7zM4 7l8 4 8-4M12 11v10',UNDO='M9 7L4 12l5 5M4 12h11a5 5 0 0 1 0 10';
const K={
 c:{title:'Complaints & Support',sub:'Report an issue and chat with our support team.',btn:'Start Chat',icon:CHAT,bi:CHAT,cls:'t',hist:'Complaint History',find:'Search ticket ID or title',pre:'CMP',first:'Open',view:'View Conversation',empty:'Complaint history will appear here.',st:['Open','In Progress','Resolved','Closed']},
 r:{title:'Returns',sub:'Request product returns for eligible orders.',btn:'Request Return',icon:BOX,bi:UNDO,cls:'',hist:'Returns History',find:'Search request ID or order number',pre:'RET',first:'Pending',view:'View Request Details',empty:'Request history will appear here.',st:['Pending','Under Review','Approved','Rejected','Completed']}};
let mem={c:[],r:[]},pick={c:'All',r:'All'},bought=[],returnable=[],returnsError=null,state='loading';
$('#psxSecs').innerHTML=Object.entries(K).map(([k,s])=>`<section class="card"><div class="top"><span class="ico ${s.cls}">${svg(s.icon)}</span><div><h2>${s.title}</h2><p class="sub">${s.sub}</p><button class="pri" data-new="${k}">${svg(s.bi)}${s.btn}</button></div></div>
<div class="tools"><div><h3>${s.hist}</h3><div class="fl" role="group" aria-label="Filter ${s.hist}">${['All',...s.st].map(f=>`<button aria-pressed="${f=='All'}" type="button" data-k="${k}" data-f="${f}">${f}</button>`).join('')}</div></div><input id="q${k}" type="search" placeholder="${s.find}" aria-label="${s.find}" data-q="${k}"></div><div id="l${k}"></div></section>`).join('');
function draw(k){const s=K[k],note=state=='loading'?'Loading…':state=='failed'?'Could not load your history. Refresh the page to try again.':k=='r'&&returnsError;
 if(note){$('#l'+k).innerHTML=`<p class="empty">${esc(note)}</p>`;return}
 const q=$('#q'+k).value.trim().replace(/^#/,'').toLowerCase(),L=mem[k].filter(x=>(pick[k]=='All'||x.status==pick[k])&&(x.id+' '+x.title).toLowerCase().includes(q));
 $('#l'+k).innerHTML=L.map(x=>`<div class="row"><span class="ico">${svg('M6 3h12v18H6zM9 8h6M9 12h6M9 16h4')}</span><div><h3>#${esc(x.id)}</h3><p class="sub">${esc(x.title)}</p></div><span class="pill">${esc(x.status)}</span><button type="button" data-view="${k}" data-id="${x.dbid}">${s.view}</button></div>`).join('')||`<p class="empty">${mem[k].length?'Nothing matches.':s.empty}</p>`}
const HEAD='M4 14v-2a8 8 0 0 1 16 0v2M4 14h3v6H4zM17 14h3v6h-3z',CLIP='M20 11l-8 8a5 5 0 0 1-7-7l9-9a3.5 3.5 0 0 1 5 5l-9 9a2 2 0 0 1-3-3l8-8';
let files=[];
const REQ='<em>*</em>';
function show(title,sub,pill,body,foot,send){
 files=[];
 dlg.innerHTML=`<div class="dh"><span class="av">${svg(HEAD)}</span><div><h2 id="dt">${title}</h2><p class="sub">${sub}</p></div>${pill}<button type="button" class="x" aria-label="Close" data-close>×</button></div><form novalidate>${body}<p role="alert" id="err"></p>${foot}</form>`;
 let busy=false;dlg.querySelector('form').onsubmit=async e=>{e.preventDefault();if(busy||!send)return;busy=true;try{await send()}catch(x){$('#err').textContent=x.message}finally{busy=false}};
 const f=$('#f');if(f)f.onchange=()=>addFiles([...f.files]).then(()=>f.value='');
 const d=dlg.querySelector('.drop');if(d){d.ondragover=e=>e.preventDefault();d.ondrop=e=>{e.preventDefault();addFiles([...e.dataTransfer.files])}}
 if(!dlg.open)dlg.showModal()}
const picker='<input type="file" id="f" accept="image/jpeg,image/png,image/webp" multiple aria-label="Attach photos">';
function place(){const b=$('.ddb'),l=$('#ddl');if(!l?.matches(':popover-open'))return;const r=b.getBoundingClientRect(),h=l.scrollHeight+2,below=innerHeight-r.bottom-12,up=below<Math.min(h,220)&&r.top>below,max=up?r.top-12:below;
 Object.assign(l.style,{left:r.left+'px',width:r.width+'px',maxHeight:max+'px',top:(up?r.top-6-Math.min(h,max):r.bottom+6)+'px',transformOrigin:up?'bottom':'top'})}
dlg.addEventListener('toggle',e=>{if(e.target.id!='ddl'||e.newState!='open')return;place();(e.target.querySelector(':checked')||e.target.querySelector('input')).focus({preventScroll:true})},true);
dlg.addEventListener('scroll',e=>{if(e.target.id!='ddl')$('#ddl')?.hidePopover()},true);addEventListener('resize',place);
dlg.addEventListener('keydown',e=>{if(e.key=='Enter'&&e.target.name=='w'){e.preventDefault();$('#ddl').hidePopover();$('.ddb').focus()}});
// Photos are resized before upload so they fit in the database.
async function shrink(f){const img=await createImageBitmap(f),s=Math.min(1,1000/Math.max(img.width,img.height)),c=document.createElement('canvas');
 c.width=img.width*s;c.height=img.height*s;const g=c.getContext('2d');g.fillStyle='#fff';g.fillRect(0,0,c.width,c.height);g.drawImage(img,0,0,c.width,c.height);return{n:f.name,u:c.toDataURL('image/jpeg',.7)}}
async function addFiles(list){let bad='';const to=files;for(const x of list){if(!['image/jpeg','image/png','image/webp'].includes(x.type)||x.size>5*1048576)bad='Only JPG, PNG or WEBP photos up to 5MB.';else if(to.length>=5)bad='Up to 5 photos.';else try{to.push(await shrink(x))}catch(e){bad='That photo could not be read.'}}
 if(to===files){$('#err').textContent=bad;thumbs()}}
function thumbs(){const t=$('#th');if(!t)return;t.innerHTML=files.map((x,i)=>`<div><img src="${x.u}" alt="Photo ${i+1}"><button type="button" data-rm="${i}">Remove</button></div>`).join('')}
async function api(url,body){let j;try{j=await(await fetch(url,body?{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:JSON.stringify(body)}:{credentials:'same-origin',cache:'no-store'})).json()}catch(e){throw new Error('Could not reach the server. Please try again.')}
 if(!j.ok)throw new Error(j.error||'Something went wrong.');return j}
async function load(){try{const j=await api('api-support.php');mem={c:j.c,r:j.r};bought=j.items;returnable=j.returnable;returnsError=j.returnsError;state='ready'}catch(e){if(state!='ready')state='failed'}draw('c');draw('r')}
// Dropdown of the customer's bought items. Returns only offer the returnable ones.
let chosen=0;
function picker_(r){const box=$('.pick'),q=$('#pq'),list=$('#pl'),all=r?bought.filter(i=>returnable.includes(i.id)):bought;chosen=0;
 const row=i=>`<button type="button" class="pi" data-item="${i.id}" aria-pressed="${i.id==chosen}"><img src="${esc(i.image)}" alt="" onerror="this.onerror=null;this.src='../assets/images/misc/card1.png'"><span><b>${esc(i.name)}</b><small>PID-${i.pid} · PAI-${i.order} · ${i.price}</small></span></button>`;
 function paint(open){const t=q.value.trim().toLowerCase(),sel=all.find(i=>i.id==chosen);
  const L=all.filter(i=>`${i.name} pid-${i.pid} pai-${i.order}`.toLowerCase().includes(t));
  list.innerHTML=open?L.map(row).join('')||`<p class="empty">${all.length?'Nothing matches.':r?'No delivered items can be returned yet.':'You have not bought anything yet.'}</p>`:sel?`<div class="sel">${row(sel)}<button type="button" class="x" data-clear aria-label="Remove selected product">×</button></div>`:''}
 q.onfocus=q.oninput=()=>paint(true);
 // deferred: redrawing inside the blur event itself throws
 box.addEventListener('focusout',()=>setTimeout(()=>{if(!box.contains(document.activeElement))paint(false)}));
 list.onclick=e=>{if(e.target.closest('[data-clear]')){e.stopPropagation();chosen=0;paint(false);q.focus();return}const b=e.target.closest('.pi');if(!b)return;e.stopPropagation();if(b.closest('.sel')){q.focus();return}chosen=+b.dataset.item;q.value='';paint(false);list.querySelector('.pi').focus({preventScroll:true})}}
function create(k){const r=k=='r',opts=r?['Damaged item','Wrong item','Missing parts','Not as described','Other']:['Delivery delayed','Wrong or damaged item','Payment problem','Delivery rider','My account','Other'];
 show(r?'PAILA Returns':'PAILA Support',r?'Tell us what you want to return.':'Tell us about your issue and we’ll help you resolve it.','',
  `<div class="db"><div class="pick"><label for="pq">${r?`Product ${REQ}`:'Product (optional)'}</label><input id="pq" type="search" autocomplete="off" placeholder="Search product name or ID"><div id="pl" class="plist" tabindex="-1"></div></div><p class="lb">${r?'Why are you returning it?':'What do you need help with?'} ${REQ}</p><button type="button" class="ddb" popovertarget="ddl" aria-haspopup="true"><span id="ddv">Choose one…</span></button><div id="ddl" class="ddl" popover role="radiogroup" aria-label="Options">${opts.map(o=>`<label><input type="radio" name="w" value="${o}" >${o}</label>`).join('')}</div><label for="b">Give your reason ${REQ}</label><textarea id="b" rows="4" maxlength="500" placeholder="Tell us what happened, so our support team can help you."></textarea><div class="count"><span id="n">0</span>/500</div><label for="f">Attach Photos (Optional)</label><label class="drop">${svg(CLIP)} <b>Click to upload or drag and drop</b><small>JPG, PNG, WEBP · max 5MB each · up to 5</small>${picker}</label><div class="files" id="th"></div></div>`,
  `<div class="acts"><button type="button" data-close>Cancel</button><button class="pri">Submit Request</button></div>`,async()=>{
  const w=$('#ddl input:checked')?.value,b=$('#b').value.trim(),it=bought.find(i=>i.id==chosen);
  if((r&&!it)||!w||b.length<10)return $('#err').textContent=`${r?'Choose a product, a':'Choose a'} reason and write at least 10 characters.`;
  const j=await api(r?'api-support.php':'api-complaint-add.php',r?{action:'return',item_id:it.id,reason:w,text:b,photos:files}:{issue:w,details:it?`${b}\n\nProduct: ${it.name} (PID-${it.pid}, PAI-${it.order})`:b,order_id:it?it.order:null,photos:files});
  await load();const id=r?j.id:j.complaint_id;mem[k].some(x=>x.dbid==id)?view(k,id):dlg.close()});
 picker_(r);
 $('#b').oninput=e=>$('#n').textContent=e.target.value.length}
function view(k,id,sent){const x=mem[k].find(v=>v.dbid==id);if(!x)return;const open=!['Resolved','Closed','Rejected','Completed'].includes(x.status);
 show(k=='r'?'PAILA Returns':'PAILA Support',`#${esc(x.id)} · ${esc(x.title)}`,`<span class="pill">${esc(x.status)}</span>`,'<div class="db chat" id="log"></div>',
  open?`<div class="files" id="th" style="padding:0 16px"></div><div class="acts"><label class="att">${svg(CLIP)}${picker}</label><textarea id="b" maxlength="500" placeholder="Type a message…" aria-label="Message"></textarea><button class="pri">Send</button></div>`:'',async()=>{
  const b=$('#b').value.trim();if(!b&&!files.length)return $('#err').textContent='Write a message or add a photo.';
  await api('api-support.php',{action:'message',kind:k,id:x.dbid,text:b,photos:files});await load();view(k,id,true)});
 $('#log').innerHTML=x.messages.map((m,j)=>{const t=m.me?'':' them';return `<p class="who${t}">${m.me?'You':'PAILA Support'}</p><div class="msg${t}${sent&&j==x.messages.length-1?' new':''}">${esc(m.text)}${m.photos.map(u=>`<img src="${esc(u)}" alt="Attached photo">`).join('')}</div><p class="when${t}">${new Date(m.at).toLocaleString('en',{month:'short',day:'numeric',hour:'2-digit',minute:'2-digit'})}</p>`}).join('');
 $('#log').scrollTop=1e6}
root.parentNode.addEventListener('click',e=>{const t=e.target.closest('button,input');if(!t)return;const d=t.dataset;
 if(d.new){create(d.new);return}
 if(d.view){view(d.view,d.id);return}
 if(d.f){pick[d.k]=d.f;t.parentElement.querySelectorAll('button').forEach(b=>b.setAttribute('aria-pressed',b==t));draw(d.k);return}
 if(d.close!==undefined){dlg.close();return}
 if(d.rm!==undefined){files.splice(+d.rm,1);thumbs();return}
 if(t.name=='w'&&e.detail)$('#ddl').hidePopover()});
root.parentNode.addEventListener('change',e=>{if(e.target.name=='w')$('#ddv').textContent=e.target.value});
root.addEventListener('input',e=>{if(e.target.dataset.q)draw(e.target.dataset.q)});
draw('c');draw('r');
window.PailaSupport={load};
})();
