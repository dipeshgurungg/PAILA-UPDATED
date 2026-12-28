/* This file's one-shot ".paila-banner-visible" entrance for the
   "Unlock Exclusive Deals" artwork has been removed — it was a second,
   uncoordinated IntersectionObserver competing with the real, active
   continuous scroll-zoom in paila-stage2m-refinement.js
   (initDealScrollMotion), and its own CSS was already being silently
   overridden by that system's !important rule. No longer included on
   any page; kept only so nothing 404s if referenced elsewhere.
*/
