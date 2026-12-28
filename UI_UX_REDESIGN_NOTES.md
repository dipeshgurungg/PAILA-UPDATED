# PAILA customer mobile redesign

## What changed

- Added a shared responsive customer shell: compact phone header, safe-area-aware four-item bottom navigation, touch-friendly delivery selector, compact grids, panels, and product cards.
- Rebuilt the live customer discovery path in `search.php`, `category.php`, and `product.php`. These pages query the current products, variants, images, and specifications tables; they do not seed or duplicate catalogue data.
- Product purchase controls call the existing `user/api-cart-add.php`, then continue into the existing cart and checkout flow.
- Kept checkout payment choices as the already-supported eSewa and Cash on Delivery routes. Cart, checkout, addresses, wishlist, order confirmation, and customer dashboard retain their existing PHP/API sources.
- Normalized customer-visible legacy placeholder dollar strings to `Rs.` in the shared shell. Server-calculated totals already use NPR labels.

## Delivery areas

`database/migrations/2026_12_align_customer_service_areas.sql` aligns the existing five service-area IDs to Kathmandu, Pokhara, Butwal, Chitwan, and Biratnagar without changing IDs, stock rows, or historic orders. Review and run it once only when those are the intended production service areas.

## Verification completed

- PHP syntax checked: search, categories, product detail, dashboard, cart, checkout, and confirmation pages.
- Local PHP server returned HTTP 200 for the homepage.
- The isolated in-app browser cannot reach the workspace-local server, so full device screenshots should be checked from the XAMPP/localhost environment after importing the included project.
