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
Paila/
├── index.php, cart.php, checkout.php, search.php, ...   storefront pages
├── furniture-deals.php, tech-category.php, ...          entry files (routes) for the ten deals/category pages
├── app/                  MVC code for those ten pages (not web-accessible)
│   ├── controllers/      DealsController, CategoryController
│   ├── models/           Product (database reads, not called yet)
│   ├── views/            layouts/ (navbar + its scripts), partials/, categories/, deals/
│   └── data/             the sample products each page displays
├── assets/               css, js, fonts, icons, images, vendor
├── admin/  rider/  user/  auth/  login/  register/  payment/
├── config/  includes/  database/  tests/  uploads/  docs/
```

---

## Installation

Copy the project to `htdocs/Paila` in XAMPP, start Apache and MySQL, and open `http://localhost/Paila/`.
See `docs/MYSQLI_MIGRATION_NOTES.md` for database setup.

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
