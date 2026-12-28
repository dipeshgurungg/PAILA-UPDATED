/* PAILA Stage 2M
   Final carousel pass: let Swiper own sizing/spacing, wire navigation to
   real DOM buttons, and preserve native mouse/touch dragging. */
(function () {
  'use strict';

  function perView() {
    var w = window.innerWidth || document.documentElement.clientWidth;
    if (w >= 1025) return 3;
    if (w >= 480) return 2;
    return 2.15; /* phones: ~2 cards with a peek of the next */
  }

  function gap() {
    var w = window.innerWidth || document.documentElement.clientWidth;
    if (w >= 1280) return 28;
    if (w >= 1025) return 24;
    if (w >= 768) return 18;
    if (w >= 500) return 16;
    return 12;
  }

  function hostFor(container) {
    return container.closest('.best-deal-for-you-area, .most-selling-product-area') || container.parentElement;
  }

  function ensureControls(container, index) {
    var host = hostFor(container);
    var parent = container.parentElement;
    if (!host || !parent) return null;

    /* The original initializer creates controls beside the swiper inside the
       .container. Older refinement passes could also create a second set on
       the section itself. Keep exactly one set and place it beside this
       carousel so the arrows are visible and unambiguous. */
    var controls = parent.querySelector(':scope > .paila-swiper-controls');
    var sectionControls = host.querySelectorAll(':scope > .paila-swiper-controls');

    if (!controls && sectionControls.length) {
      controls = sectionControls[0];
      parent.appendChild(controls);
    }

    if (!controls) {
      controls = document.createElement('div');
      controls.className = 'paila-swiper-controls';
      controls.innerHTML =
        '<button type="button" class="paila-swiper-btn paila-swiper-prev-' + index + '" aria-label="Previous slide">&#10094;</button>' +
        '<button type="button" class="paila-swiper-btn paila-swiper-next-' + index + '" aria-label="Next slide">&#10095;</button>';
      parent.appendChild(controls);
    }

    /* Remove any duplicate section-level controls left by earlier passes. */
    host.querySelectorAll(':scope > .paila-swiper-controls').forEach(function (node) {
      if (node !== controls) node.remove();
    });

    return controls;
  }

  function repairNavigation(sw, controls) {
    if (!sw || sw.destroyed || !controls) return;
    var prev = controls.querySelector('[class*="paila-swiper-prev-"]');
    var next = controls.querySelector('[class*="paila-swiper-next-"]');
    if (!prev || !next) return;

    sw.params.navigation = { prevEl: prev, nextEl: next, disabledClass: 'swiper-button-disabled' };
    if (sw.navigation) {
      try { sw.navigation.destroy(); } catch (e) {}
      try { sw.navigation.init(); } catch (e) {}
      try { sw.navigation.update(); } catch (e) {}
    }
  }

  function repairOne(container, index) {
    var sw = container && container.swiper;
    if (!sw || sw.destroyed) return;

    var controls = ensureControls(container, index);
    repairNavigation(sw, controls);

    sw.params.slidesPerView = perView();
    sw.params.spaceBetween = gap();
    sw.params.grabCursor = true;
    sw.params.simulateTouch = true;
    sw.params.allowTouchMove = true;
    sw.params.touchRatio = 1;
    sw.params.threshold = 4;
    sw.params.followFinger = true;
    sw.params.freeMode = false;
    sw.allowTouchMove = true;

    /* Remove the previous deterministic width/margin overrides. Swiper 8
       calculates the slide width and spaceBetween itself. */
    container.querySelectorAll('.swiper-wrapper > .swiper-slide').forEach(function (slide) {
      slide.style.removeProperty('width');
      slide.style.removeProperty('flex-basis');
      slide.style.removeProperty('margin-right');
    });

    sw.updateSize();
    sw.updateSlides();
    sw.updateProgress();
    sw.updateSlidesClasses();
    repairNavigation(sw, controls);
  }

  function repairAll() {
    document.querySelectorAll('.product-outer-wrap.swiper-container').forEach(function (container, index) { repairOne(container, index); });
  }

  function schedule() {
    window.requestAnimationFrame(repairAll);
    setTimeout(repairAll, 100);
    setTimeout(repairAll, 500);
    setTimeout(repairAll, 1200);
  }

  function initDealScrollMotion() {
    var banner = document.querySelector('.discount-banner-two');
    var artwork = banner && banner.querySelector('.discount-card-thumbnail-wrap');
    if (!banner || !artwork) return;
    /* The former continuous scroll-scale rewrote the transform of a large,
       layered image stack on every animation frame. It competed with the
       section's entrance animation and caused visible flicker on lower-end
       GPUs. Keep the artwork stable; the text keeps its one-time observer
       entrance animation from paila-scroll-animations.js. */
    artwork.style.setProperty('--paila-deal-scroll-scale', '1');
  }

  function init() {
    if (!window.Swiper) return;
    schedule();
    initDealScrollMotion();
    window.addEventListener('resize', schedule, { passive: true });
    window.addEventListener('load', schedule);
    document.addEventListener('click', function (event) {
      if (event.target.closest && event.target.closest('.product-tabs-menu .product-tab-link')) {
        setTimeout(repairAll, 60);
        setTimeout(repairAll, 300);
      }
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
