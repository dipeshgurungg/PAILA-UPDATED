# Changelog

## 2026-12-29

- The four deals pages and six category pages are now PHP, organised under `app/`. Old `.html` addresses redirect.
- Removed superseded pages, unused JS/CSS, development notes and screenshots. Images, icons, fonts and the SQL backup are retained.

## [1.0.0] — 2025-07-28

### Added
- Clean project structure for BIM final-year project
- All assets organized under `assets/` with readable filenames
- Eina04-SemiBold font (.otf) added to `assets/fonts/`
- 41 reference screenshots in `docs/Screenshots/`
- `README.md`, `CHANGELOG.md`, `TODO.md`, `.gitignore`, `LICENSE`
- Empty folders prepared: `admin/`, `rider/`, `user/`, `config/`, `database/`, `includes/`

### Changed
- All hashed filenames renamed to readable names
- All mirrored CDN folder references replaced with local `assets/` paths
- `newproductdetailschanged.html` removed (not used)

### Notes
- `cart.php`, `index.php`, `track-order.php`, `wishlist.php` referenced in `checkout.php` are future backend pages


## Stage 2G
- Refined Unlock Exclusive Deals content positioning/copy.
- Made New Arrivals category buttons deterministic and clickable.
- Corrected Fitness/Furniture tab mappings.
- Added deterministic Swiper slide-width enforcement to address one-card rendering.
