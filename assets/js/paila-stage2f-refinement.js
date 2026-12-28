/* PAILA Stage 2F refinements
   - Reproduce original discount-banner background scroll scaling.
   - Stabilize product Swiper after images/fonts/layout settle.
*/
(function () {
  'use strict';

  function initDiscountBannerScroll() {
    var banner = document.querySelector('.discount-banner');
    var bg = banner && banner.querySelector('.discount-banner-bg-image');
    if (!banner || !bg) return;

    var ticking = false;

    function update() {
      ticking = false;
      var rect = banner.getBoundingClientRect();
      var vh = window.innerHeight || document.documentElement.clientHeight;
      var progress = (vh - rect.top) / (vh + rect.height);
      progress = Math.max(0, Math.min(1, progress));

      /* Original Webflow continuous action:
         20% -> scale 1, 50% -> 1.2, 80% -> 1.
         Linear interpolation between the keyframes reproduces the same motion.
      */
      var scale;
      if (progress <= 0.2) {
        scale = 1;
      } else if (progress <= 0.5) {
        scale = 1 + ((progress - 0.2) / 0.3) * 0.2;
      } else if (progress <= 0.8) {
        scale = 1.2 - ((progress - 0.5) / 0.3) * 0.2;
      } else {
        scale = 1;
      }

      bg.style.transform = 'scale(' + scale.toFixed(4) + ')';
      bg.style.transformOrigin = '50% 50%';
    }

    function requestUpdate() {
      if (ticking) return;
      ticking = true;
      window.requestAnimationFrame(update);
    }

    window.addEventListener('scroll', requestUpdate, { passive: true });
    window.addEventListener('resize', requestUpdate);
    requestUpdate();
  }

  function stabilizeProductCarousels() {
    if (!window.jQuery || !window.Swiper) return;
    var $ = window.jQuery;

    function refreshAll() {
      $('.product-outer-wrap.swiper-container').each(function () {
        var el = this;
        var sw = el.swiper;
        if (!sw || sw.destroyed) return;
        sw.updateSize();
        sw.updateSlides();
        sw.updateProgress();
        sw.updateSlidesClasses();
      });
    }

    /* Images can change the measured height/width after Swiper's first pass. */
    $('.product-outer-wrap.swiper-container img').on('load', refreshAll);

    if (document.fonts && document.fonts.ready) {
      document.fonts.ready.then(refreshAll).catch(function () {});
    }

    if (window.ResizeObserver) {
      $('.product-outer-wrap.swiper-container').each(function () {
        var observer = new ResizeObserver(refreshAll);
        observer.observe(this);
      });
    }

    requestAnimationFrame(refreshAll);
    setTimeout(refreshAll, 300);
    setTimeout(refreshAll, 1000);
  }

  function init() {
    initDiscountBannerScroll();
    stabilizeProductCarousels();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }

  /* STAGE 2I (deterministic slide sizing) used to sit here — defined but
     never called (init() above only calls initDiscountBannerScroll and
     stabilizeProductCarousels), and its own comment already noted
     "Stage 2M owns slide measurement... running both passes produces
     double spacing." Removed as unused. */

})();

/* STAGE 2L (carousel controls) and its scroll-driven deal-artwork zoom
   used to live here — the whole IIFE self-disabled via an early return()
   ("Superseded by the focused Stage 2M carousel/banner pass"), so none
   of it ever actually ran. Removed rather than left as dead code that
   looks live: paila-stage2m-refinement.js owns both carousel controls
   and the deal-artwork scroll zoom now. */
