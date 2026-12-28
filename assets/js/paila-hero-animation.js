/* PAILA homepage entrance ownership.
   The hero image keeps its existing working slide. This file owns only the
   hero copy and the separate Exclusive Deals reveal. */
(function () {
  'use strict';

  var deals = document.querySelector('.discount-banner-two');

  /* Webflow must not write transforms into the deals section while its
     one-shot observer reveal is active. */
  [deals].forEach(function (section) {
    if (!section) return;
    section.querySelectorAll('[data-w-id]').forEach(function (element) {
      element.removeAttribute('data-w-id');
    });
  });

  var hero = document.querySelector('.banner-area');
  if (!hero) return;

  /* Do not touch .banner-stage-bg or any product artwork here. They retain
     the already-approved image animation. Removing the Webflow IDs from only
     the text prevents a second engine from overwriting this CSS timeline. */
  hero.querySelectorAll('.banner-title[data-w-id], .banner-paragraph[data-w-id]').forEach(function (element) {
    element.removeAttribute('data-w-id');
  });

  function playHero() {
    if (hero.dataset.pailaHeroTextPlayed === 'true') return;
    hero.dataset.pailaHeroTextPlayed = 'true';

    /* One class write starts the title, subtitle and description in the same
       frame. Small CSS delays create the sequence without timer jitter. */
    requestAnimationFrame(function () {
      requestAnimationFrame(function () {
        hero.classList.add('paila-hero-text-is-visible');
      });
    });
  }

  /* The image animation remains independent and unchanged. */
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', playHero, { once: true });
  } else {
    playHero();
  }
})();
