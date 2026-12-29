/* PAILA shared product cards + grids.
   Used by: homepage carousels, homepage/mobile New Arrivals, new-arrivals.php, the six *-category.html pages.
   Mobile compaction is scoped to <=767px so the original desktop look is untouched. */
:root{--pc-ink:#0a1b45;--pc-blue:#0b47f5;--pc-soft:#eef3ff;--pc-line:#e3eaf8;--pc-muted:#5f6c8c}
html{-webkit-tap-highlight-color:transparent}

/* ---------- standalone card (new-arrivals.php + homepage New Arrivals) ---------- */
.paila-card{position:relative;display:flex;flex-direction:column;min-width:0;padding:12px;background:#fff;border:1px solid var(--pc-line);border-radius:18px;color:var(--pc-ink);box-sizing:border-box}
.paila-card .pc-media{position:relative;aspect-ratio:1/1;margin-bottom:10px;border-radius:14px;background:var(--pc-soft);overflow:hidden}
.paila-card .pc-media>a{display:block;width:100%;height:100%}
.paila-card .pc-media img.pc-img,.paila-card .pc-media>a>img{display:block;width:100%;height:100%;object-fit:contain;padding:8%;box-sizing:border-box}
.paila-card .product-wishlist{position:absolute!important;top:8px!important;right:8px!important;left:auto!important;width:36px!important;height:36px!important;margin:0;padding:0;display:grid;place-items:center;background:#fff;border-radius:50%;box-shadow:0 2px 8px rgba(10,27,69,.14);cursor:pointer;z-index:2;touch-action:manipulation}
.paila-card .product-wishlist img{width:18px;height:18px;position:static;transform:none}
.paila-card .pc-badge{position:absolute;top:8px;left:8px;padding:3px 8px;border-radius:999px;background:#e11d48;color:#fff;font-size:12px;font-weight:700;z-index:2}
.paila-card .pc-name{margin:0 0 4px;font-size:14px;line-height:1.3;font-weight:700;min-height:2.6em;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.paila-card .pc-name a{color:inherit;text-decoration:none}
.paila-card .pc-price{margin:0 0 10px;font-size:16px;font-weight:800;color:var(--pc-ink)}
.paila-card .cart-button{margin-top:auto;display:flex;align-items:center;justify-content:center;min-height:42px;border-radius:12px;background:#e8efff;color:var(--pc-blue);font-size:14px;font-weight:700;text-decoration:none;touch-action:manipulation;user-select:none;-webkit-user-select:none}
.paila-card .cart-button:active{background:#d8e4ff}
.paila-card .product-wishlist:focus-visible,.paila-card .cart-button:focus-visible,.pa-page a:focus-visible{outline:3px solid #93b4ff;outline-offset:2px}
@media (hover:hover) and (pointer:fine){.paila-card .cart-button:hover{background:#d8e4ff}}

/* ---------- New Arrivals page ---------- */
.pa-page{margin:0;background:#fff;color:var(--pc-ink);font-family:Inter,system-ui,-apple-system,"Segoe UI",Arial,sans-serif}
.pa-top{display:flex;align-items:center;justify-content:space-between;padding:max(12px,env(safe-area-inset-top,0px)) 20px 12px;border-bottom:1px solid var(--pc-line)}
.pa-brand{display:flex;align-items:center;gap:8px;text-decoration:none;color:var(--pc-blue);font-weight:900;font-size:24px}
.pa-brand img{width:30px;height:34px;object-fit:contain}
.pa-links{display:flex;gap:18px}.pa-links a{color:var(--pc-ink);font-weight:700;text-decoration:none;font-size:14px}
.pa-main{max-width:1180px;margin:0 auto;padding:20px 20px 40px}
.pa-crumbs{font-size:13px;color:var(--pc-muted)}.pa-crumbs a{color:var(--pc-blue);text-decoration:none}
.pa-h1{margin:8px 0 2px;font-size:32px;line-height:1.15}
.pa-count{margin:0 0 18px;color:var(--pc-muted);font-size:14px}
.pa-empty{padding:40px 0;text-align:center;color:var(--pc-muted)}
.pa-back{display:inline-block;margin-top:24px;color:var(--pc-blue);font-weight:700;text-decoration:none}
.paila-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:20px}
@media(max-width:1023px){.paila-grid{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:767px){
  .pa-main{padding:16px 16px calc(96px + env(safe-area-inset-bottom,0px))}
  .pa-h1{font-size:26px}
  .paila-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
  .paila-card{padding:10px;border-radius:16px}
  .paila-card .pc-media{border-radius:12px}
  .paila-card .pc-price{font-size:15px}
  .paila-card .cart-button{min-height:40px;font-size:13px}
}

/* ---------- homepage: New Arrivals mobile 2-column grid (filled from new-arrivals.php?fragment=1) ---------- */
.paila-na{display:none}
@media(max-width:767px){
  .paila-na-ready .paila-na{display:block}
  .paila-na-ready .product-tabs{display:none}
  .paila-na-track{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
  .paila-na-all{display:flex;align-items:center;justify-content:center;min-height:48px;margin:14px 0 4px;border-radius:14px;background:var(--pc-blue);color:#fff;font-weight:800;font-size:15px;text-decoration:none;touch-action:manipulation}
  .paila-na-all:active{background:#0a37c4}
}

/* ---------- homepage swiper carousels (Today's Deals, Weekly Popular, Top Picks) + category grids: one compact mobile card ---------- */
@media(max-width:767px){
  .swiper-slide.product-single-item,.grid>.product-single-item{padding:10px!important;border-radius:16px!important;background:#fff!important;border:1px solid var(--pc-line)!important;box-shadow:none!important;height:auto;box-sizing:border-box;min-width:0}
  .swiper-slide.product-single-item .product-thumbnail-wrap,.grid>.product-single-item .product-thumbnail-wrap{aspect-ratio:1/1;height:auto!important;margin:0 0 10px!important;border-radius:12px!important;background:var(--pc-soft)!important;display:grid;place-items:center;overflow:hidden}
  .swiper-slide.product-single-item .product-thumbnail-wrap>img.deal-image,.grid>.product-single-item .product-thumbnail-wrap>img.deal-image{width:100%!important;height:100%!important;object-fit:contain;padding:8%;box-sizing:border-box}
  .swiper-slide.product-single-item .product-wishlist,.grid>.product-single-item .product-wishlist{top:8px!important;right:8px!important;left:auto!important;width:34px!important;height:34px!important}
  .swiper-slide.product-single-item .product-content,.grid>.product-single-item .product-content{display:flex!important;flex-direction:column;flex:1 1 auto;padding:0!important}
  .swiper-slide.product-single-item .btn-wrapper,.grid>.product-single-item .btn-wrapper{display:block!important;width:100%!important}
  .grid>.product-single-item .product-price{position:static!important}
  .grid>.product-single-item .is-magnetic{position:static!important;width:100%}
  .swiper-slide.product-single-item .product-price .text-span,.grid>.product-single-item .product-price small{font-size:inherit!important;vertical-align:baseline!important;position:static!important;top:auto!important}
  .swiper-slide.product-single-item .product-title-wrap,.grid>.product-single-item .product-title-wrap{display:block!important}
  .swiper-slide.product-single-item .product-title,.grid>.product-single-item .product-title{margin:0 0 4px!important;font-size:14px!important;line-height:1.3!important;font-weight:700!important;min-height:2.6em;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
  .swiper-slide.product-single-item .product-price,.grid>.product-single-item .product-price{margin:0 0 10px!important;font-size:15px!important;font-weight:800!important;white-space:nowrap}
  .swiper-slide.product-single-item .product-color,.swiper-slide.product-single-item .product-rating,
  .grid>.product-single-item .product-color,.grid>.product-single-item .product-rating{display:none!important}   /* description/stars are placeholder text, not real data */
  .swiper-slide.product-single-item .is-magnetic,.grid>.product-single-item .is-magnetic{margin-top:auto}
  .swiper-slide.product-single-item .is-magnetic a,.grid>.product-single-item .is-magnetic a{display:flex!important;align-items:center;justify-content:center;width:100%;min-height:40px;padding:0!important;border:0!important;border-radius:12px!important;background:#e8efff!important;box-sizing:border-box}
  .swiper-slide.product-single-item .button-color,.grid>.product-single-item .button-color{color:var(--pc-blue)!important;font-size:13px!important;font-weight:700!important}
  .swiper-slide.product-single-item .is-magnetic .button-content,.grid>.product-single-item .is-magnetic .button-content{padding:0!important}
}

/* ---------- six category pages: no CSS-zoom hack, 4 / 3 / 2 columns ---------- */
.grid{zoom:1!important;grid-template-columns:repeat(4,minmax(0,1fr))!important;gap:20px!important}
@media(max-width:1023px){.grid{grid-template-columns:repeat(3,minmax(0,1fr))!important}}
@media(max-width:767px){.grid{grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:12px!important}}

/* ---------- category pages: toolbar + pill row on phones ---------- */
@media(max-width:767px){
  .pills{flex-wrap:nowrap!important;overflow-x:auto;gap:10px!important;margin-right:-16px;padding-right:16px;scrollbar-width:none;-webkit-overflow-scrolling:touch;overscroll-behavior-x:contain}
  .pills::-webkit-scrollbar{display:none}
  .pill{flex:none;height:42px!important;padding:0 20px!important;font-size:14px!important;white-space:nowrap}
  .ctl{display:grid!important;grid-template-columns:minmax(0,1fr) minmax(0,1.5fr);gap:10px;width:100%}
  .ctl .dd{min-width:0}
  .ctl .ddb{width:100%;min-height:44px;padding:0 12px!important;font-size:13px!important;white-space:nowrap;justify-content:space-between;touch-action:manipulation}
  .ctl .ddb b{font-weight:700}
}

/* ---------- category pages: Filters / Sort become bottom sheets on phones ---------- */
@media(max-width:767px){
  .ddp,.ddp.fp,.ddp#sp{position:fixed!important;left:0!important;right:0!important;top:auto!important;bottom:0!important;width:auto!important;min-width:0!important;max-height:80dvh;overflow-y:auto!important;overscroll-behavior:contain;border-radius:20px 20px 0 0!important;padding-bottom:env(safe-area-inset-bottom,0px);z-index:100001;transform:translateY(100%)!important;box-shadow:0 -12px 40px rgba(8,16,40,.25)!important}
  .dd.open .ddp,.dd.open .ddp#sp{transform:none!important}   /* #sp has ID specificity, so it needs its own open rule */
  .dd.open::after{content:"";position:fixed;inset:0;background:rgba(8,16,40,.45);z-index:100000}
  body:has(.dd.open){overflow:hidden}
}
