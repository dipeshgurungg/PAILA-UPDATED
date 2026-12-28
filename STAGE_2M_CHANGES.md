# PAILA Stage 2M — Carousel + Unlock Banner Refinement

Compared against the original `IMP FILE(1).zip` reference and the latest Stage 2L working build.

## Changes
- Product carousels now let Swiper own slide width and `spaceBetween` instead of forcing conflicting CSS widths/margins.
- Previous/next controls are created on the actual product section and their navigation is wired directly to the button DOM nodes.
- Native Swiper mouse drag / touch swipe is preserved (`simulateTouch`, `allowTouchMove`, `grabCursor`).
- Carousel measurements are refreshed after layout, images, fonts, resize, and New Arrivals tab changes.
- Unlock Exclusive Deals is matched to the supplied reference composition: compact ~420px desktop banner, centered two-column layout, correct left copy placement, and right PAILA card stack positioning.
- PAILA card artwork is decorative/static on hover: no hover zoom, lift, or rotation change.
- The existing scroll-driven banner artwork scaling is preserved; it is not a hover effect.
