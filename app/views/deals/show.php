<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?> — PAILA</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link href="assets/css/webflow.css" rel="stylesheet" type="text/css">
<link href="assets/css/paila-overrides.css?v=20261230" rel="stylesheet" type="text/css">
<link href="assets/css/paila-customer-mobile.css?v=20261230" rel="stylesheet" type="text/css">
<?php require __DIR__ . '/../partials/base-styles.php'; ?>
</style><style>
h1{color:#231f1e;font-size:38px;letter-spacing:-.02em}
.crumb{display:flex;align-items:center;gap:8px;font-size:14px}.crumb svg{width:14px;height:14px;fill:none;stroke:#94a3b8;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.promo{display:flex;align-items:center;gap:14px;flex-wrap:wrap;margin:22px 0 26px;padding:14px 20px;background:#EEF4FF;border:1px solid #dbe7ff;border-radius:14px;font-size:15px;color:#1e3a8a}
.promo svg{width:22px;height:22px;fill:none;stroke:#2f6fe4;stroke-width:2;stroke-linecap:round;stroke-linejoin:round;flex:none}.promo b{font-weight:700}.promo .end{margin-left:auto;font-size:13.5px;color:#475569}
.pills{border:0;padding-bottom:0;margin:0}.pill{height:46px;padding:0 22px;font-size:15px}.pill:disabled{opacity:.4;cursor:not-allowed}.pill:disabled:hover{border-color:#cbd0d6;color:#1f2937}
.bar{margin:26px 0 30px}
.product-price{display:flex;flex-direction:column;justify-content:flex-end;bottom:0;letter-spacing:0}
.product-price .was{font-size:12.5px;line-height:15px;font-weight:500;color:#94a3b8;text-decoration:line-through}
.product-price .now{font-size:16.32px;font-weight:800;line-height:21px;letter-spacing:-.1632px}
.dbadge{position:absolute;top:12px;left:12px;z-index:10;padding:5px 11px;border-radius:999px;background:#EF4444;color:#fff;font-size:12px;font-weight:700;letter-spacing:.02em;line-height:16px;box-shadow:0 4px 10px rgba(239,68,68,.3)}
.empty{grid-column:1/-1;padding:70px 20px;text-align:center;color:#64748b;font-size:16px}
</style>
<style>
<?php require __DIR__ . '/../partials/card-styles.php'; ?>

.rh{display:inline-flex;align-items:center;justify-content:center;gap:9px;min-height:46px;padding:0 18px;margin:0 0 16px;border:1px solid #d7e2f0;border-radius:12px;background:#fff;color:#1E40AF;font-weight:650;font-size:15px;box-shadow:0 3px 12px rgba(15,23,42,.06);transition:background .18s,border-color .18s,transform .18s}.rh:hover{background:#eef4ff;border-color:#b8cdf4;color:#1E40AF;transform:translateY(-1px)}.rh svg{width:18px;height:18px;stroke:currentColor;fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round;flex:none}
:root{--pt-top:16px}
.navbar-logo-left{zoom:1.22}
.pills{scrollbar-width:none}.pills::-webkit-scrollbar{display:none}
.pt-wrap{zoom:1.22}
.grid{zoom:1!important;transition:opacity .15s cubic-bezier(.23,1,.32,1)}.grid.out{opacity:0}
.grid>.product-single-item{zoom:1.22;min-width:0;animation:up .3s cubic-bezier(.23,1,.32,1) backwards;animation-delay:var(--d,0s)}
.grid .product-wishlist{width:32px;height:32px}.grid .product-wishlist svg{width:14px;height:14px}
.grid .product-wishlist svg{display:none}
.grid .product-rating{display:flex;align-items:center;gap:6px}
.grid .product-price .was{text-decoration:line-through}
.pill,.pills{animation:none!important}
button,.cart-button,.product-wishlist{touch-action:manipulation}
@media(hover:none){.grid .product-single-item:hover{transform:none}}
.promo .end{white-space:normal}
@media(max-width:767px){h1{font-size:28px}.pills{flex-wrap:nowrap;overflow-x:auto}.pill{flex:none}.promo .end{margin-left:0}.rh{min-height:44px;padding:0 16px;font-size:14px}}
@media(min-width:1200px) and (max-width:1459px){.navbar-logo-left{zoom:1.08}}
@media(min-width:992px) and (max-width:1023px){.navbar-logo-left{zoom:.75}}
@media(min-width:1024px) and (max-width:1199px){.navbar-logo-left{zoom:.82}}
@media(min-width:768px) and (max-width:1023px){.grid{grid-template-columns:repeat(2,minmax(0,1fr))!important}}
@media(min-width:1024px) and (max-width:1199px){.grid{grid-template-columns:repeat(3,minmax(0,1fr))!important}}
@media(prefers-reduced-motion:reduce){.grid,.grid>.product-single-item{animation:none;transition:none}}
.bar>.ctl{display:flex!important;margin-left:auto!important;justify-content:flex-end;width:auto!important}
.bar .ddb{width:auto!important}
.bar .dd{flex:none!important;width:auto!important;margin-left:auto}
.bar .ddb svg{width:16px;height:16px;flex:none}
</style>
</head>
<body>
<?php require __DIR__ . '/../layouts/header.php'; ?>
<main class="wrap">
<a class="rh" href="index.html"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 18-6-6 6-6M9 12h11"/></svg><span>Back to Home</span></a>
<h1 id="h1"></h1><div class="sub" id="hsub"></div>
<div class="promo" id="promo"></div>
<div class="pills" id="chips"></div>
<div class="bar"><div class="count" id="cnt"></div>
<div class="ctl"><div class="dd" id="ddS"><button class="ddb" type="button"><svg class="ico" viewBox="0 0 24 24"><path d="M7 4v16M7 20l-3-3M7 20l3-3M17 20V4M17 4l-3 3M17 4l3 3"/></svg>Sort by: <b id="sl">Popularity</b><svg class="chv" viewBox="0 0 24 24"><path d="M6 9l6 6 6-6"/></svg></button><div class="ddp" id="sp"></div></div></div></div>
<div class="grid" id="g"></div>
</main><div class="toast" id="t"></div>
<script src="assets/js/paila-demo-seed.js"></script>
<script src="catalog-data.php"></script>
<script src="assets/js/paila-demo-catalog.js?v=20261231"></script>
<script>
var C=<?= $catalog ?>,IMG=<?= $images ?>;

var el$=function(i){return document.getElementById(i)},rs=function(n){return"Rs. "+n.toLocaleString("en-US")},
star="<svg class=\"product-star\" viewBox=\"0 0 12 12\"><path d=\"M9.45251 7.35337C9.30143 7.49979 9.23201 7.71154 9.26643 7.91921L9.78502 10.7892C9.82876 11.0325 9.7261 11.2786 9.52251 11.4192C9.32301 11.565 9.0576 11.5825 8.84001 11.4659L6.25643 10.1184C6.1666 10.0705 6.06685 10.0449 5.96476 10.042H5.80668C5.75185 10.0501 5.69818 10.0676 5.64918 10.0945L3.06501 11.4484C2.93726 11.5125 2.7926 11.5353 2.65085 11.5125C2.30551 11.4472 2.0751 11.1182 2.13168 10.7711L2.65085 7.90112C2.68526 7.69171 2.61585 7.47879 2.46476 7.33004L0.358348 5.28837C0.182181 5.11746 0.120931 4.86079 0.201431 4.62921C0.279598 4.39821 0.479098 4.22962 0.720015 4.19171L3.61918 3.77112C3.83968 3.74837 4.03335 3.61421 4.13251 3.41587L5.41001 0.796707C5.44035 0.738374 5.47943 0.684707 5.52668 0.639207L5.57918 0.598374C5.6066 0.568041 5.6381 0.542957 5.6731 0.522541L5.73668 0.499207L5.83585 0.458374H6.08143C6.30076 0.481124 6.49385 0.612374 6.59476 0.808374L7.88918 3.41587C7.98251 3.60662 8.16393 3.73904 8.37335 3.77112L11.2725 4.19171C11.5175 4.22671 11.7223 4.39587 11.8033 4.62921C11.8798 4.86312 11.8138 5.11979 11.6342 5.28837L9.45251 7.35337Z\"/></svg>",heart="<svg viewBox=\"0 0 20 17\"><path fill-rule=\"evenodd\" clip-rule=\"evenodd\" d=\"M9.99984 2.15022C12.1593 0.215364 15.4804 0.285555 17.5556 2.36079C19.7035 4.50867 19.7035 7.99108 17.5556 10.139L11.2962 16.3984C10.5802 17.1143 9.41944 17.1143 8.70348 16.3984L2.44408 10.139C0.2962 7.99108 0.2962 4.50867 2.44408 2.36079C4.51932 0.285555 7.84033 0.215364 9.99984 2.15022ZM11.0738 3.65715L10.648 4.08291C10.29 4.44089 9.70964 4.44089 9.35166 4.08291L8.9259 3.65715C7.49397 2.22523 5.17237 2.22523 3.74045 3.65715C2.30852 5.08908 2.30852 7.41068 3.74045 8.8426L9.99984 15.102L16.2592 8.8426C17.6912 7.41068 17.6912 5.08908 16.2592 3.65715C14.8273 2.22523 12.5057 2.22523 11.0738 3.65715Z\"/><path class=\"hf\" d=\"M9.99984 2.15022C12.1593 0.215364 15.4804 0.285555 17.5556 2.36079C19.7035 4.50867 19.7035 7.99108 17.5556 10.139L11.2962 16.3984C10.5802 17.1143 9.41944 17.1143 8.70348 16.3984L2.44408 10.139C0.2962 7.99108 0.2962 4.50867 2.44408 2.36079C4.51932 0.285555 7.84033 0.215364 9.99984 2.15022Z\"/></svg>",wl={},cart=0,min=0,so="pop",
SO=[["pop","Popularity"],["lo","Price: Low to High"],["hi","Price: High to Low"],["new","Newest"]],MINS=[0,5,10,15,20,25,30],now=Date.now();
/* item: [name, description, original price, image, reviews, discount %, starts, ends] */
C.items=PailaCatalog.deals(<?= json_encode($group) ?>,C.items,IMG);
var rows=C.items.map(function(x,i){var o=x[2],sale=Math.round(o*(1-x[5]/100)),sv=o-sale;
 return{i:i,name:x[0],desc:x[1],orig:o,sale:sale,saving:sv,pct:o?Math.round(sv/o*100):0,img:x[3],rv:x[4],pc:x[5],s:x[6]?Date.parse(x[6]):0,e:x[7]?Date.parse(x[7]):0}})
 .filter(function(r){return r.pc>0&&r.pc<100&&(!r.s||r.s<=now)&&(!r.e||r.e>now)});
var maxSave=rows.reduce(function(m,r){return Math.max(m,r.saving)},0),ends=rows.filter(function(r){return r.e}).map(function(r){return r.e}).sort()[0];
document.title=C.title+" \u2014 PAILA";el$("h1").textContent=C.title;el$("hsub").textContent=C.desc;
el$("promo").innerHTML=rows.length?'<svg viewBox="0 0 24 24"><path d="M20.6 13.4l-7.2 7.2a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1.2"/></svg><span>'+C.heading+' \u2014 save up to <b>'+rs(maxSave)+'</b> on '+rows.length+' product'+(rows.length==1?"":"s")+'</span>'+(ends?'<span class="end">Offers end '+new Date(ends).toLocaleDateString("en-GB",{day:"numeric",month:"short",year:"numeric"})+'</span>':""):'<span>There are no active discounts in this collection right now.</span>';
function chips(){el$("chips").innerHTML=MINS.map(function(m){var has=m==0||rows.some(function(r){return r.pct>=m});
 return'<button type="button" class="pill'+(m==min?" on":"")+'" data-m="'+m+'"'+(has?"":" disabled")+(m?' title="'+m+'% off or more"':"")+'>'+(m==0?"All Discounts":m==30?"30%+ Off":m+"% Off")+'</button>'}).join("")}
function sopts(){el$("sp").innerHTML=SO.map(function(x){return'<button type="button" class="opt'+(x[0]==so?" on":"")+'" data-o="'+x[0]+'"><span class="rd"></span>'+x[1]+'</button>'}).join("");el$("sl").textContent=SO.filter(function(x){return x[0]==so})[0][1]}
function card(r,i){var nm=r.name.replace(/"/g,"&quot;");
return'<div class="product-single-item" style="--d:'+(i%12*.05)+'s"><div class="product-thumbnail-wrap"><span class="dbadge">'+r.pct+'% OFF</span><img src="'+IMG[r.img]+'" alt="'+nm+'" class="deal-image"><div class="product-wishlist'+(wl[r.name]?" active":"")+'" data-w="'+nm+'" role="button" aria-label="Wishlist">'+heart+'</div></div><div class="product-content"><div class="product-title-wrap"><h3 class="product-title">'+r.name+'</h3></div><div class="product-color">'+r.desc+'</div><div class="product-rating"><div class="star-wrap">'+star+star+star+star+star+'</div><div class="total-rating">('+r.rv+')</div></div><div class="product-price"><span class="was">'+rs(r.orig)+'</span><span class="now">'+rs(r.sale)+'</span></div><div class="is-magnetic"><a href="#" class="primary-button cart-button"><div class="button-content"><div class="button-color">Add to Cart</div></div></a></div></div></div>'}
function render(){var t="",l=rows.filter(function(r){return r.pct>=min&&r.name.toLowerCase().indexOf(t)>-1});
 l.sort(function(a,b){return so=="lo"?a.sale-b.sale:so=="hi"?b.sale-a.sale:so=="new"?b.i-a.i:(b.rv-a.rv)||(b.pct-a.pct)});
 el$("cnt").innerHTML='<span class="ct">'+(min?min+"%+ Off":"All Deals")+'</span><span class="cb">'+l.length+" item"+(l.length==1?"":"s")+"</span>";
 el$("g").innerHTML=l.length?l.map(card).join(""):'<div class="empty">No deals match this filter.</div>'}
function toast(m){var t=el$("t");t.textContent=m;t.classList.add("on");clearTimeout(toast.i);toast.i=setTimeout(function(){t.classList.remove("on")},1800)}
function bump(id){var e=el$(id);e.classList.remove("pop");void e.offsetWidth;e.classList.add("pop")}
el$("chips").onclick=function(e){var b=e.target.closest(".pill");if(b&&!b.disabled){min=+b.dataset.m;chips();el$("g").classList.add("out");clearTimeout(render.t);render.t=setTimeout(function(){render();el$("g").classList.remove("out")},150)}};
el$("ddS").querySelector(".ddb").onclick=function(e){e.stopPropagation();el$("ddS").classList.toggle("open")};
el$("sp").onclick=function(e){var o=e.target.closest(".opt");if(o){so=o.dataset.o;sopts();render();el$("ddS").classList.remove("open")}};
document.addEventListener("click",function(e){if(e.target.isConnected&&!e.target.closest("#ddS"))el$("ddS").classList.remove("open")});
document.addEventListener("keydown",function(e){if(e.key=="Escape")el$("ddS").classList.remove("open")});

el$("g").onclick=function(e){var h=e.target.closest(".product-wishlist"),a=e.target.closest(".cart-button");
 if(a){e.preventDefault();if(!a.classList.contains("added")){a.classList.add("added");a.querySelector(".button-color").textContent="Added \u2713";++cart;document.querySelectorAll(".paila-cart-badge,.paila-cart-badge-m").forEach(function(x){x.textContent=(+x.textContent||0)+1});toast("Added to cart")}}
 if(h){wl[h.dataset.w]=!wl[h.dataset.w];h.classList.toggle("active");toast(wl[h.dataset.w]?"Added to wishlist":"Removed from wishlist")}};
chips();sopts();render();
</script>
<script>
/* Category pages (phones): tapping the dimmed backdrop (the .dd's ::after) closes the open Filters/Sort sheet. */
document.addEventListener('click', function (e) {
  var t = e.target;
  if (t && t.classList && t.classList.contains('dd') && t.classList.contains('open')) t.classList.remove('open');
});
document.addEventListener('keydown', function (e) {
  if (e.key === 'Escape') document.querySelectorAll('.dd.open').forEach(function (d) { d.classList.remove('open'); });
});

</script>
<script>
<?php require __DIR__ . '/../partials/toast.php'; ?>

</script>
<script>
var lastName="Item";
document.addEventListener("click",function(e){var c=e.target.closest(".product-single-item");if(c)lastName=c.querySelector(".product-title").textContent},true);
toast=function(m){var n=lastName;
if(/Removed/.test(m))PailaToast.show({type:"info",title:"Item removed from wishlist",message:"You can restore this item for a few seconds.",action:{label:"Undo",onClick:function(){var h=[].find.call(document.querySelectorAll("#g .product-wishlist"),function(x){return x.dataset.w===n});if(h&&!h.classList.contains("active"))h.click()}}});
else if(/wishlist/.test(m))PailaToast.show({type:"success",title:m,message:n+" has been added to your wishlist.",action:{label:"View Wishlist",href:"user/dashboard.php#wishlist"}});
else PailaToast.show({type:"success",title:m,message:n+" has been moved to your cart.",action:{label:"View Cart",href:"cart.php"}})};

</script>
<?php require __DIR__ . '/../layouts/scripts.php'; ?>
</body></html>
