# PAILA — E-Commerce Platform

> A modern e-commerce web application built as a Bachelor of Information Management (BIM) final-year project.

---

## Project Description

PAILA is a client-side e-commerce platform where users can browse products across multiple categories, view detailed product pages, and complete a checkout flow. Built entirely with HTML, CSS, and JavaScript — no frameworks — making it lightweight and ready for PHP/MySQL backend integration.

---

## Features

- **Homepage** — Hero banner, featured categories, product listings, brand showcases, promotional sections
- **Product Detail Page** — Image gallery with color variant switcher, size selection, add-to-cart, customer reviews
- **Checkout Page** — Multi-step checkout with order summary and payment method selection
- **Live Search** — Jetboost-powered real-time product filtering
- **Swiper Carousels** — Touch-enabled sliders for product galleries and banners
- **Animations** — Webflow scroll animations and transitions
- **Fully Responsive** — Desktop, tablet, and mobile

---

## Technology Stack

| Layer | Technology |
|---|---|
| Markup | HTML5 |
| Styling | CSS3, Webflow CSS |
| Scripting | Vanilla JavaScript |
| Slider | Swiper.js v8 |
| DOM Utility | jQuery 3.5.1 |
| Search | Jetboost |
| Animations | Webflow.js |
| Fonts | Eina01, Eina02, Eina04, Inter |
| Version Control | Git |

---

## Folder Structure

```
FinalPaila/
├── index.html
├── product-detail.html
├── checkout.html
├── checkout.php
│
├── assets/
│   ├── css/
│   │   ├── webflow.css
│   │   └── paila-overrides.css
│   ├── vendor/
│   │   ├── jquery.min.js
│   │   ├── swiper-bundle.min.js
│   │   ├── swiper-bundle.min.css
│   │   ├── webflow.js
│   │   ├── webfont.js
│   │   └── jetboost.js
│   ├── fonts/
│   ├── icons/
│   ├── js/
│   ├── videos/
│   └── images/
│       ├── hero/
│       ├── banners/
│       ├── logos/
│       ├── categories/
│       ├── checkout/
│       ├── users/
│       ├── misc/
│       └── products/
│           ├── electronics/
│           ├── fashion/
│           ├── accessories/
│           ├── beauty/
│           ├── sports/
│           ├── books/
│           └── home-kitchen/
│
├── admin/
├── rider/
├── user/
├── config/
├── database/
├── includes/
├── uploads/
│   ├── profile/
│   ├── houses/
│   └── temp/
└── docs/
    ├── ERD/
    ├── DFD/
    ├── UML/
    ├── Presentation/
    ├── UI/
    └── Screenshots/
```

---

## Installation

```bash
# Open directly in browser
open index.html

# Or with PHP server
php -S localhost:8000
# Visit http://localhost:8000
```

---

## Future Improvements

- [ ] PHP/MySQL backend — orders, users, products
- [ ] Admin dashboard
- [ ] Rider/delivery panel
- [ ] User authentication
- [ ] Cart and order persistence
- [ ] Product filtering and pagination

---

## Author

**[Your Name]** — BIM Final Year Student
[Your University] | Student ID: [Your ID] | 2024/2025
