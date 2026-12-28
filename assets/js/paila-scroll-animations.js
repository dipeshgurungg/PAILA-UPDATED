/* Reference-matched section entrance animations, independent of Webflow IX2. */
(function () {
  'use strict';

  function addReveal(selector, variant, delay) {
    document.querySelectorAll(selector).forEach(function (element) {
      if (element.closest('.swiper-slide')) return;
      element.classList.add('paila-scroll-reveal');
      if (variant) element.classList.add('paila-scroll-reveal--' + variant);
      if (delay) element.style.transitionDelay = delay + 'ms';
    });
  }

  function initReveals() {
    /* Original section headings begin 50px below their resting place. */
    addReveal('.shop-category-area .section-title-wrap, .best-deal-for-you-area .section-title-wrap, .get-discount-area .section-title-wrap, .product-tab-area .section-title-wrap, .most-selling-product-area .section-title-wrap, .trending-product-area .section-title-wrap, .best-selling-store-area .section-title-wrap, .services-help-area .section-title-wrap');

    /* Original grouped content settles after its heading; carousels are kept
       intact by animating only their viewport, never the slides themselves. */
    addReveal('.shop-category-wrap, .get-discount-item-wrap, .product-tab-item-wrap, .trending-product-item-wrap, .best-selling-store-item-wrap, .services-help-wrap', 'cards', 90);
    addReveal('.product-outer-wrap.swiper-container', 'cards', 90);
    addReveal('.discount-banner', 'banner');

    var exclusive = document.querySelector('.discount-banner-two');
    if (exclusive) {
      var title = exclusive.querySelector('.discount-title');
      var paragraph = exclusive.querySelector('.banner-discount-paragraph');
      var button = exclusive.querySelector('.primary-button');
      /* The section copy is revealed once. The decorative artwork is static:
         a former per-scroll transform write was removed because it caused
         flicker during slow wheel scrolling. */
      [ [title, 70], [paragraph, 50], [button, 50] ].forEach(function (item) {
        if (!item[0]) return;
        item[0].classList.add('paila-scroll-reveal');
        item[0].style.setProperty('--paila-reveal-y', item[1] + 'px');
      });
    }

    var revealables = document.querySelectorAll('.paila-scroll-reveal');
    if (!('IntersectionObserver' in window)) {
      revealables.forEach(function (element) { element.classList.add('is-scroll-visible'); });
      return;
    }

    var observer = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting) {
          if (entry.target.dataset.pailaRevealPlayed === 'true') {
            observer.unobserve(entry.target);
            return;
          }
          entry.target.dataset.pailaRevealPlayed = 'true';
          entry.target.classList.add('is-scroll-visible');
          observer.unobserve(entry.target); // one entrance per page load; never reset on scroll-out
        }
      });
    }, { threshold: 0, rootMargin: '0px 0px -100px 0px' }); // matches Webflow's SCROLL_INTO_VIEW scrollOffsetValue:100px
    revealables.forEach(function (element) {
      if (element.dataset.pailaRevealPlayed !== 'true') observer.observe(element);
    });
  }

  function init() {
    /* Run after existing layout/card normalizers, without touching their data. */
    setTimeout(initReveals, 260);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
