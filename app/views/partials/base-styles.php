<style>
*{box-sizing:border-box;margin:0;padding:0}
html{zoom:.82}
.grid{zoom:1.2195}
body{font-family:Inter,system-ui,sans-serif;background:#F8FAFC;color:#0f172a}
a{text-decoration:none;color:inherit}button{font-family:inherit}
.nav{background:linear-gradient(90deg,#1E40AF,#2851c9 55%,#119ba9);height:64px;display:flex;align-items:center;gap:24px;padding:0 6vw;box-shadow:0 2px 12px rgba(30,64,175,.18);position:sticky;top:0;z-index:30}
.brand{display:flex;align-items:center;gap:8px;font-weight:800;font-size:26px;color:#1E40AF;letter-spacing:.5px}
.brand img{height:34px}.brand img[hidden]+svg{display:block}.brand svg{display:block}
.search{flex:1;max-width:560px;position:relative}
.search input{width:100%;padding:11px 16px 11px 40px;border:0;border-radius:999px;background:#fff;font:inherit;font-size:14px;outline:0}
.search svg{position:absolute;left:13px;top:50%;transform:translateY(-50%);width:16px;height:16px;stroke:#0f172a;fill:none;stroke-width:2}
.nr{margin-left:auto;display:flex;gap:26px;font-size:14px;font-weight:600;color:#fff}
.nr a{position:relative}.b{position:absolute;top:-9px;right:-12px;background:#F59E0B;color:#fff;font-size:10px;border-radius:50%;width:16px;height:16px;display:grid;place-items:center}
.wrap{max-width:1760px;margin:0 auto;padding:22px 6vw 70px}
.crumb{font-size:13px;color:#64748b}.crumb a:hover{color:#2f6fe4}
h1{font-size:40px;font-weight:700;color:#1E40AF;margin:8px 0 4px}.sub{font-size:15px;color:#475569}
.pills{display:flex;gap:16px;flex-wrap:wrap;margin:20px 0 0;padding-bottom:20px;border-bottom:1px solid #e2e8f0}
.pill{display:inline-flex;align-items:center;height:52px;padding:0 30px;border-radius:999px;background:transparent;border:1px solid #cbd0d6;box-shadow:none;font-size:16px;font-weight:500;color:#1f2937;cursor:pointer;transition:all .2s}
.pill:hover{border-color:#2f6fe4;color:#2f6fe4}
.pill.on{background:linear-gradient(90deg,#1E40AF,#2f6fe4 60%,#119ba9);border-color:transparent;color:#fff;font-weight:600}
.pill svg{display:none}
.bar{display:flex;align-items:center;justify-content:space-between;margin:22px 0;gap:12px;flex-wrap:wrap}
.count{font-size:20px;color:#64748b;font-weight:500}.count b{color:#0f172a;font-weight:800;font-size:26px;margin:0 2px}.ctl{display:flex;gap:16px}
.dd{position:relative}
.ddb{display:flex;align-items:center;gap:12px;height:56px;padding:0 24px;background:#fff;border:1px solid #dbe2ec;border-radius:16px;font:600 16px Inter,sans-serif;color:#1f2937;cursor:pointer;transition:all .2s}
.ddb:hover,.dd.open .ddb{border-color:#2f6fe4;box-shadow:0 0 0 4px rgba(47,111,228,.12)}
.ddb b{font-weight:700;color:#2f6fe4}.ico{width:20px;height:20px;fill:none;stroke:#1f2937;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.chv{width:19px;height:19px;fill:none;stroke:#64748b;stroke-width:2.2;stroke-linecap:round;stroke-linejoin:round;transition:transform .25s;margin-left:2px}.dd.open .chv{transform:rotate(180deg)}
.fbd{display:none;min-width:18px;height:18px;padding:0 5px;border-radius:9px;background:#2f6fe4;color:#fff;font:700 11px/18px Inter,sans-serif;text-align:center;font-style:normal}.fbd.on{display:block}
.ddp{position:absolute;top:calc(100% + 10px);right:0;min-width:260px;padding:10px;background:#fff;border:1px solid #e6ebf4;border-radius:16px;box-shadow:0 20px 45px -10px rgba(15,23,42,.2);opacity:0;visibility:hidden;transform:translateY(-6px);transition:all .2s;z-index:40}
.dd.open .ddp{opacity:1;visibility:visible;transform:none}
.opt{display:flex;align-items:center;justify-content:space-between;gap:16px;width:100%;padding:13px 16px;border:0;border-radius:10px;background:transparent;font:500 15.5px Inter,sans-serif;color:#1f2937;cursor:pointer;text-align:left}
.opt:hover{background:#eef4ff}.opt.on{background:#eef4ff;color:#2f6fe4;font-weight:600}
.opt svg{width:16px;height:16px;fill:none;stroke:#2f6fe4;stroke-width:2.6;stroke-linecap:round;stroke-linejoin:round;opacity:0}.opt.on svg{opacity:1}
.ddp.fp{width:400px;padding:0;overflow:hidden}
.fhd{display:flex;justify-content:space-between;align-items:center;padding:18px 22px;border-bottom:1px solid #eef1f6;font-size:18px;font-weight:700;color:#0f172a}
.rst{border:0;background:none;font:600 14px Inter,sans-serif;color:#2f6fe4;cursor:pointer;padding:4px 0}.rst:hover{text-decoration:underline}
.fsec{padding:20px 22px 4px}.fsec+.fsec{padding-top:16px}
.fh{display:flex;justify-content:space-between;align-items:center;font-size:13px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#64748b;margin-bottom:14px}
.pv{font-size:14px;letter-spacing:0;text-transform:none;color:#2f6fe4;background:#eef4ff;padding:5px 12px;border-radius:999px}
.qs{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.qs button{height:46px;border:1px solid #dbe2ec;border-radius:12px;background:#fff;font:600 15px Inter,sans-serif;color:#1f2937;cursor:pointer;transition:all .2s}
.qs button:hover{border-color:#2f6fe4;color:#2f6fe4}
.qs button.on{background:linear-gradient(90deg,#1E40AF,#2f6fe4 60%,#119ba9);border-color:transparent;color:#fff}
#mx{-webkit-appearance:none;appearance:none;width:100%;height:6px;border-radius:99px;outline:0;cursor:pointer;background:linear-gradient(90deg,#2f6fe4 var(--p,100%),#e2e8f0 var(--p,100%))}
#mx::-webkit-slider-thumb{-webkit-appearance:none;width:24px;height:24px;border-radius:50%;background:#fff;border:3px solid #2f6fe4;box-shadow:0 2px 8px rgba(47,111,228,.35);transition:transform .15s}
#mx::-webkit-slider-thumb:hover{transform:scale(1.12)}
#mx::-moz-range-thumb{width:18px;height:18px;border-radius:50%;background:#fff;border:3px solid #2f6fe4}
.rl{display:flex;justify-content:space-between;margin-top:10px;font-size:12.5px;color:#94a3b8}
.shw{display:block;width:calc(100% - 44px);margin:20px 22px 22px;height:52px;border:0;border-radius:14px;background:linear-gradient(90deg,#1E40AF,#2f6fe4 60%,#119ba9);color:#fff;font:700 16px Inter,sans-serif;cursor:pointer;transition:transform .2s,box-shadow .2s}
.shw:hover{transform:translateY(-2px);box-shadow:0 10px 22px -8px rgba(47,111,228,.6)}
.bar{margin:26px 0 22px!important}
.fpn{display:none;grid-template-columns:1.5fr 1fr auto;gap:40px;align-items:end;margin:0 0 30px;padding:26px 30px;background:#fff;border:1px solid #e6ebf4;border-radius:20px;box-shadow:0 10px 30px -14px rgba(15,23,42,.12);animation:fin .25s}
.fpn.on{display:grid}@keyframes fin{from{opacity:0;transform:translateY(-8px)}}
.fpn .qs{grid-template-columns:repeat(4,1fr)}
.rst2{height:46px;padding:0 22px;border:1px solid #dbe2ec;border-radius:12px;background:#fff;font:600 15px Inter,sans-serif;color:#2f6fe4;cursor:pointer;transition:all .2s}.rst2:hover{background:#eef4ff;border-color:#2f6fe4}
.count{display:flex;align-items:center;gap:12px}.ct{font-size:28px;font-weight:800;color:#0f172a;letter-spacing:-.02em}
.cb{font-size:14px;font-weight:600;color:#2f6fe4;background:#eaf1ff;padding:6px 14px;border-radius:999px}
@media(max-width:900px){.fpn{grid-template-columns:1fr;gap:22px}.fpn .qs{grid-template-columns:1fr 1fr}}
.ddp.fp{width:420px;padding:0;overflow:hidden;right:0}
.fhd{display:flex;align-items:center;gap:14px;padding:14px 20px;border-bottom:1px solid #eef1f6}
.ftl{display:flex;align-items:center;gap:12px;font-size:17px;font-weight:700;color:#0f172a;margin-right:auto}.ftl #fcn{color:#2f6fe4}
.rst{border:0;background:none;font:600 13.5px Inter,sans-serif;color:#2f6fe4;cursor:pointer}.rst:hover{text-decoration:underline}
.sep{width:1px;height:26px;background:#e2e8f0}
.xb{width:34px;height:34px;border:0;border-radius:50%;background:none;cursor:pointer;display:grid;place-items:center}.xb:hover{background:#f1f5f9}
.xb svg{width:20px;height:20px;fill:none;stroke:#0f172a;stroke-width:2.2;stroke-linecap:round}
.fsec{padding:14px 20px;border-bottom:1px solid #eef1f6}
.frow{display:flex;justify-content:space-between;align-items:center;margin-bottom:12px}
.ftt{display:flex;align-items:center;gap:10px;font-size:15px;font-weight:700;color:#0f172a}.fsec>.ftt{margin-bottom:10px}.frow .ftt{margin:0}
.fval{font-size:13px;color:#475569}
.dual{position:relative;height:26px}
.dual .trk{position:absolute;left:0;right:0;top:10px;height:6px;border-radius:9px;background:linear-gradient(90deg,#dbe2ec var(--a,0%),#2f6fe4 var(--a,0%),#119ba9 var(--b,100%),#dbe2ec var(--b,100%))}
.dual input{position:absolute;left:0;top:0;width:100%;height:26px;margin:0;background:none;pointer-events:none;-webkit-appearance:none;appearance:none}
.dual input::-webkit-slider-runnable-track{background:none;height:26px}
.dual input::-webkit-slider-thumb{-webkit-appearance:none;pointer-events:auto;width:24px;height:24px;border-radius:50%;background:#fff;border:3.5px solid #2f6fe4;box-shadow:0 2px 8px rgba(47,111,228,.3);cursor:pointer;margin-top:1px}
.dual input::-moz-range-track{background:none}.dual input::-moz-range-thumb{pointer-events:auto;width:18px;height:18px;border-radius:50%;background:#fff;border:3.5px solid #2f6fe4;cursor:pointer}
.rl{display:flex;justify-content:space-between;margin-top:6px;font-size:12.5px;color:#475569}
.bt{display:grid;grid-template-columns:repeat(4,1fr);gap:10px}
.bk{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:6px;height:68px;border:1px solid #e2e8f0;border-radius:12px;background:#fff;font:500 13px Inter,sans-serif;color:#334155;cursor:pointer;transition:all .2s}
.bk:hover{border-color:#2f6fe4}.bk.on{background:#eef4ff;border-color:#2f6fe4;color:#2f6fe4}
.bk .lg{height:26px;display:flex;align-items:center;font-weight:800;letter-spacing:.04em;font-size:14px;color:#0f172a}.bk svg{height:24px;width:24px;fill:#0f172a}
.bk .lg.jb{font-family:Arial Black,Arial,sans-serif;font-size:15px;color:#ff6900;letter-spacing:.02em}.bk .lg.sn{font-family:Georgia,serif;font-size:15px}.bk .lg.sm{font-size:11.5px;letter-spacing:.08em;color:#1428a0}
.bk .dots{width:28px;height:28px;border-radius:50%;background:#e8efff;color:#2f6fe4;font-size:16px;letter-spacing:1px;display:grid;place-items:center;line-height:1}
.av{display:flex;gap:32px}
.ck{display:flex;align-items:center;gap:10px;font-size:14px;color:#1f2937;cursor:pointer}.ck input{display:none}
.bx{width:21px;height:21px;border:1.5px solid #cbd5e1;border-radius:7px;display:grid;place-items:center;transition:all .2s;background:#fff}
.ck input:checked+.bx{background:#2f6fe4;border-color:#2f6fe4}.ck input:checked+.bx:after{content:"";width:6px;height:11px;border:solid #fff;border-width:0 2.6px 2.6px 0;transform:rotate(45deg) translate(-1px,-1px)}
.rt{display:flex;gap:10px}
.rc{flex:1;display:flex;align-items:center;justify-content:center;gap:7px;height:40px;border:1px solid #dbe2ec;border-radius:999px;background:#fff;font:500 14px Inter,sans-serif;color:#1f2937;cursor:pointer;transition:all .2s}
.rc svg{width:16px;height:16px;fill:#FADD09}.rc:hover{border-color:#2f6fe4}.rc.on{background:#eef4ff;border-color:#2f6fe4;color:#2f6fe4;font-weight:600}
.ffoot{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:14px 20px}
.clr{border:0;background:none;padding:0 18px;font:600 15px Inter,sans-serif;color:#2f6fe4;cursor:pointer}.clr:hover{text-decoration:underline}
.app{flex:1;max-width:260px;height:48px;display:flex;align-items:center;justify-content:center;gap:12px;border:0;border-radius:14px;background:linear-gradient(90deg,#1E40AF,#2f6fe4 65%,#119ba9);color:#fff;font:700 15px Inter,sans-serif;cursor:pointer;transition:transform .2s,box-shadow .2s}
.app:hover{transform:translateY(-2px);box-shadow:0 12px 24px -10px rgba(47,111,228,.65)}.app svg{width:20px;height:20px;fill:none;stroke:#fff;stroke-width:2.4;stroke-linecap:round;stroke-linejoin:round}
.ddp#sp{width:320px;padding:10px}
.opt{justify-content:flex-start!important;gap:16px!important;padding:14px 16px!important;border-radius:12px!important;font-size:16px!important}
.opt .rd{width:24px;height:24px;border:1.8px solid #cbd5e1;border-radius:50%;flex:none;display:grid;place-items:center;transition:all .2s}
.opt.on .rd{border-color:#2f6fe4}.opt.on .rd:after{content:"";width:12px;height:12px;border-radius:50%;background:#2f6fe4}
.opt .oi{width:20px;height:20px;fill:none;stroke:#0f172a;stroke-width:2;stroke-linecap:round;stroke-linejoin:round;opacity:1!important;flex:none}.opt.on .oi{stroke:#2f6fe4}
.opt svg.oi.f{fill:#0f172a;stroke:none}.opt.on svg.oi.f{fill:#2f6fe4}
.primary-button.oos{border-color:#cbd5e1;cursor:not-allowed}.primary-button.oos:hover{background:none;transform:none}.primary-button.oos .button-color,.primary-button.oos:hover .button-color{color:#94a3b8}
.sa{display:flex;align-items:center;gap:6px;border:0;background:none;font:600 13.5px Inter,sans-serif;color:#2f6fe4;cursor:pointer}.sa svg{width:16px;height:16px;fill:none;stroke:#2f6fe4;stroke-width:2.4;stroke-linecap:round;stroke-linejoin:round;transition:transform .2s}.sa.up svg{transform:rotate(180deg)}
.bk{position:relative}.bk .chk{position:absolute;top:-8px;right:-8px;width:24px;height:24px;border-radius:50%;background:#2f6fe4;display:grid;place-items:center;box-shadow:0 2px 6px rgba(47,111,228,.4)}.bk .chk svg{width:13px;height:13px;fill:none;stroke:#fff;stroke-width:3;stroke-linecap:round;stroke-linejoin:round}
.bx2{display:none;margin-top:16px}.bx2.on{display:block;animation:fin .2s}
.bsr{display:flex;align-items:center;gap:10px;height:42px;padding:0 18px;border:1px solid #dbe2ec;border-radius:999px;background:#fff}.bsr:focus-within{border-color:#2f6fe4;box-shadow:0 0 0 4px rgba(47,111,228,.12)}
.bsr svg{width:19px;height:19px;fill:none;stroke:#2f6fe4;stroke-width:2.2;stroke-linecap:round}.bsr input{flex:1;border:0;outline:0;background:none;font:500 15px Inter,sans-serif;color:#1f2937}
.bl{display:grid;grid-template-columns:1fr 1fr;gap:12px 20px;margin-top:14px}.bl .none{grid-column:1/-1;color:#94a3b8;font-size:14px}
/* animations */
@keyframes up{from{opacity:0;transform:translateY(24px)}}
@keyframes pop{from{opacity:0;transform:translateY(30px) scale(.7)}}
@keyframes fl{50%{translate:0 -9px}}
@keyframes drop{from{transform:translateY(-100%)}}
@keyframes slide{from{opacity:0;transform:scaleX(.4)}}
@keyframes beat{40%{transform:scale(1.45)}}
@keyframes pulse{40%{transform:scale(1.12)}}
.nav{animation:drop .5s cubic-bezier(.2,.8,.2,1)}
.crumb,.hero h1,.hero .sub,.chips{animation:up .6s cubic-bezier(.2,.8,.2,1) backwards}
.hero h1{animation-delay:.08s}.hero .sub{animation-delay:.16s}.chips{animation-delay:.24s}
.hshow:before{transform-origin:right;animation:slide .7s .15s cubic-bezier(.2,.8,.2,1) backwards}
.hshow img{animation:pop .8s cubic-bezier(.2,.8,.2,1) backwards,fl 5s ease-in-out infinite}
.hshow img:nth-child(1){animation-delay:.2s,.9s}.hshow img:nth-child(2){animation-delay:.3s,1.4s}.hshow img:nth-child(3){animation-delay:.4s,.2s}
.hshow img:nth-child(4){animation-delay:.5s,2s}.hshow img:nth-child(5){animation-delay:.6s,1.1s}
.pill{animation:up .5s cubic-bezier(.2,.8,.2,1) backwards}
.pills .pill:nth-child(2){animation-delay:.05s}.pills .pill:nth-child(3){animation-delay:.1s}.pills .pill:nth-child(4){animation-delay:.15s}.pills .pill:nth-child(5){animation-delay:.2s}
.bar{animation:up .5s .25s cubic-bezier(.2,.8,.2,1) backwards}
.product-single-item{animation:up .55s cubic-bezier(.2,.8,.2,1) backwards;animation-delay:var(--d,0s)}
.product-wishlist.active svg{animation:beat .45s cubic-bezier(.2,.8,.2,1)}
.primary-button.added{animation:pulse .4s}
.ddp{transform-origin:top right;transform:translateY(-8px) scale(.97)}.dd.open .ddp{transform:none}
.bk,.rc,.opt,.app{transition:all .2s cubic-bezier(.2,.8,.2,1)}.bk:active,.rc:active,.pill:active{transform:scale(.95)}
.bk.on,.rc.on{animation:pulse .3s}
@media(prefers-reduced-motion:reduce){*,*:before{animation:none!important;transition:none!important}}
.bk .lg.tx{font-size:11.5px;letter-spacing:0;max-width:100%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;padding:0 4px}
.bk svg.w{width:64px}.bk.on svg{fill:#2f6fe4}.bk .lg.tx{font-size:13px;font-weight:700;color:#334155;letter-spacing:0}.bk.on .lg.tx{color:#2f6fe4}
.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:28px}
/* PAILA product card — values taken from the computed styles of index.html */
.product-single-item{position:relative;display:flex;flex-direction:column;padding:15.2px;background:#F1F5F9;border:1px solid rgba(203,213,225,.4);border-radius:22px;box-shadow:0 10px 30px rgba(0,0,0,.03);font-size:14px;line-height:20px;transition:all .3s cubic-bezier(.4,0,.2,1)}
.product-single-item:hover{transform:translateY(-8px);background:#F8FAFC;box-shadow:0 20px 40px rgba(0,0,0,.06);border-color:#3B5BDB}
.product-thumbnail-wrap{position:relative;width:100%;aspect-ratio:1/1;margin-bottom:15.2px;background:#E2E8F0;border-radius:20px;overflow:hidden}
.deal-image{display:block;width:100%;height:100%;object-fit:cover;border-radius:20px}
.product-wishlist{position:absolute;top:12px;right:12px;width:28px;height:28px;display:flex;align-items:center;justify-content:center;background:rgba(255,255,255,.9);border-radius:50%;box-shadow:0 4px 12px rgba(0,0,0,.08);cursor:pointer;z-index:10;transition:all .2s}
.product-wishlist:hover{background:#fff}
.product-wishlist svg{width:14px;height:12px;fill:#4F4F4F;transition:all .2s}
.product-wishlist .hf{display:none}.product-wishlist.active svg{fill:#EF4444}.product-wishlist.active .hf{display:block}
.product-content{position:relative;z-index:2;display:flex;flex-direction:column;flex:1;min-height:105px;padding:0 4.48px 54px}
.product-title-wrap{display:flex;justify-content:space-between;align-items:flex-start;gap:12px}
.product-title{margin:0 0 4.8px;font-size:15.68px;font-weight:700;line-height:19.76px;letter-spacing:-.3136px;color:#1F2937}
.product-price{position:absolute;left:0;bottom:2px;font-size:16.32px;font-weight:800;line-height:20px;letter-spacing:-.1632px;color:#1F2937;white-space:nowrap}
.product-price small{font-size:12px;font-weight:700;position:relative;top:-4px}.product-price small:first-child{margin-right:2px}
.product-color{margin:0 0 5.44px;min-height:35.42px;overflow:hidden;font-size:13.12px;line-height:17.58px;color:#6B7280}
.product-rating{display:flex;align-items:center;gap:5px;margin:0 0 5.44px}
.star-wrap{display:flex;gap:1px}.product-star{width:12px;height:12px;fill:#FADD09}
.total-rating{margin-left:2px;font-size:14.4px;font-weight:500;line-height:14.4px;color:#6B7280}
.is-magnetic{position:absolute;right:0;bottom:0}
.primary-button{position:relative;display:flex;align-items:center;justify-content:center;min-height:38px;padding:8px 17.6px;border:1px solid #2f6fe4;border-radius:999px;overflow:hidden;text-decoration:none;white-space:nowrap;transition:all .2s;cursor:pointer}
.primary-button:hover{background:#2f6fe4}.primary-button:hover .button-color{color:#fff}
.button-color{font-size:12.8px;font-weight:700;line-height:12.8px;color:#2f6fe4;transition:color .2s}
.primary-button.added{background:rgba(47,111,228,.12);cursor:default}
.empty{grid-column:1/-1;padding:60px;text-align:center;color:#64748b}
@media(max-width:991px){.grid{grid-template-columns:repeat(2,1fr)}}
@media(max-width:520px){.grid{grid-template-columns:1fr}h1{font-size:30px}.nr a:not(:last-child){display:none}}
.hero{position:relative;margin:18px 0 0;padding:44px 48px;border-radius:24px;background:linear-gradient(135deg,#bfe3ef,#dff1f7 60%,#eef8fb);display:flex;justify-content:space-between;align-items:center;gap:20px;min-height:300px;overflow:hidden}
.hero .crumb,.hero .crumb a{color:#4a6fa5}
.hero h1{margin:8px 0 8px;font-size:52px;background:linear-gradient(90deg,#1E40AF,#2f6fe4 60%,#119ba9);-webkit-background-clip:text;background-clip:text;color:transparent;width:fit-content}
.hero .sub{color:#46689c;font-size:17px;max-width:380px}
.chips{display:flex;gap:10px;flex-wrap:wrap;margin-top:22px}.chips span{background:rgba(255,255,255,.8);color:#1E40AF;padding:9px 16px;border-radius:999px;font-size:13px;font-weight:600;box-shadow:0 2px 8px rgba(30,64,175,.1)}
.hshow{position:relative;flex:1;max-width:640px;height:260px;min-width:300px}
.hshow:before{content:"";position:absolute;right:0;bottom:0;width:78%;height:46%;background:#FCD66B;border-radius:18px;box-shadow:-60px -34px 0 -6px #FDE08D}
.hshow img{position:absolute;object-fit:contain;filter:drop-shadow(0 14px 14px rgba(15,23,42,.22));transition:transform .4s}
.hshow img:hover{transform:translateY(-8px) scale(1.04)}
@media(max-width:800px){.hshow{display:none}.hero h1{font-size:38px}}
.tool{position:relative;z-index:20}
.pills{border:0;padding-bottom:0}.bar{margin:26px 0 34px}
.toast{position:fixed;bottom:26px;left:50%;transform:translate(-50%,90px);background:#0f172a;color:#fff;padding:13px 22px;border-radius:12px;font-size:14px;opacity:0;transition:.35s;z-index:30}.toast.on{transform:translate(-50%,0);opacity:1}
.b.pop{animation:pop .4s}@keyframes pop{50%{transform:scale(1.6)}}
.nav .search input:focus{box-shadow:0 0 0 2px #2f6fe4 inset;background:#fff}

