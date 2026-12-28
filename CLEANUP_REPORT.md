# PAILA cleanup report (28 December 2026)

Status: prepared in a separate copy, awaiting your approval. The original ZIP, databases and XAMPP were not touched.

## Removed from source
- Homepage sections: Trending Now (Furniture Village and Fashion World banners), Best Selling Store (Staples, Now Delivery, Bevmo, Quicklly, their products, avatars and delivery banners), Services to help you shop.
- Footer: "Amet minim" paragraph, both Accepted Payments blocks, Become Seller, Gift Cards, Help Center, Terms of Service and Privacy & Policy (both were "#" links), Musemind credit, all other extra links.
- checkout.html (old static page): Amazon, Mastercard and Visa logos.
- Other template leftovers: commented-out demo top bar (fake phone, languages, locations), Webflow comment and generator tag, "240 Item Available" in the Category menu, furniture placeholder description on unrelated products, a comment about the removed Services block.

## Footer now
| Column | Item | Destination |
|---|---|---|
| Department | Furniture, Hand Bag, Books, Tech, Sneakers, Travel | the six category pages |
| About Us | About PAILA | **none: plain text, no page exists** |
| About Us | Help | user/dashboard.php#support |
| Services | Shipping & Delivery | **none: plain text, no page exists** |
| Services | Account Signup | register/index.php |
| Help | PAILA Help, Contact Us, Feedback | user/dashboard.php#support |

The PAILA logo stays. Copyright: © 2026 PAILA. All rights reserved.

## Checks
- php -l on all 86 PHP files: no errors.
- index.php renders from the command line: 6 category tiles, 4 promotional cards.
- Footer link files exist. HTML tag balance is clean on the checked pages. No new missing asset references.

## Not tested
- No browser, Apache or MySQL run: layout, mobile view, animations, login, Google sign-in, eSewa, COD, Admin and Rider were not exercised.
- finaladminpailas.html is not in the ZIP, so there was nothing to change or compare.

## Things to know
1. Support needs a login. The login code does not use the "next" address, so a signed-out visitor who clicks Help will not be returned to Support after signing in.
2. The furniture placeholder text is also in database.sql and the SQL backup, so database-driven pages will probably still show it. Fixing that needs a database change.
3. A browser that already visited the site keeps the old demo catalog in localStorage. Clear site data to see the blank descriptions.
4. Kept, please decide: the two "Unlock Exclusive Deals" banners; hard-coded five stars and "(121)" ratings; several href="#" buttons and menu links (script handling not checked); the PAILA card artwork, whose two circles resemble the Mastercard mark; the cart page's delivery and support strip.
5. Unused CSS and script selectors for the removed sections remain; they display nothing.

## Modified files
- assets/css/paila-overrides.css
- assets/js/paila-demo-seed.js
- assets/js/paila-stage2f-refinement.js
- bags-category.html
- books-category.html
- cart.php
- category.html
- checkout.html
- footwear-category.html
- furniture-category.html
- index.php
- product-detail.php
- tech-category.html
- travel-category.html

## Deleted files (images used only by removed content)
- assets/icons/briefcase.svg
- assets/icons/gift.svg
- assets/icons/help-circle.svg
- assets/icons/icon-pin.png
- assets/images/banners/fashion-world.png
- assets/images/banners/furniture-village.png
- assets/images/checkout/amazon.png
- assets/images/checkout/applepay.png
- assets/images/checkout/googlepay.png
- assets/images/checkout/klarna.png
- assets/images/checkout/mastercard.png
- assets/images/checkout/online-payment.png
- assets/images/checkout/paypal.png
- assets/images/checkout/stripe.png
- assets/images/checkout/visa.png
- assets/images/misc/faq.png
- assets/images/misc/home-delivery.png
- assets/images/misc/store-1.png
- assets/images/misc/store-2.png
- assets/images/misc/store-3.png
- assets/images/misc/store-4.png
- assets/images/users/avatar-1.png
- assets/images/users/avatar-2.png
- assets/images/users/avatar-3.png
- assets/images/users/avatar-4.png

## Added
- CLEANUP_REPORT.md
