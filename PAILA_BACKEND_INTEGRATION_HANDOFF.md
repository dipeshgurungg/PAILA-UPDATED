> **28 Dec 2026, latest:** the test database is `paila_newtest`. Never use `paila_test_db` or `paila_db`. Older mentions below are history; the last section is current.

# PAILA handoff (28 Dec 2026)

"Continue from the latest delivered project and the exact checkpoint recorded in the handoff. Preserve all previous decisions, completed work, existing integrations, and safety restrictions. Do not restart or redo completed tasks."

## Checkpoint
Baseline: `PAILA_Updated_Integrated (2).zip`. Customer order submission is coded and tested with stand-ins; real database testing is still open.
The earlier audit reports (architecture, schema map, API map) were never written.

## Flow
`checkout.php` -> `user/api-order-place.php` -> `config/order.php` (one transaction: cart, address, per-city stock, `orders`, `order_items`, `stock_movements`, `payments`)
-> COD: `order-confirmation.php` | eSewa: `payment/esewa-start.php` -> `payment/esewa-success.php`.

Request (JSON): `payment_method` (cod|esewa), `recipient_name`, `recipient_phone`, `street_address`, `city`, `latitude`, `longitude`, `address_id` (used only when the address fields are empty), `expected_total`, `request_id`.
Reply: `{ok, order_id, total, redirect_url}` or `{ok:false, error}`.
Money: `orders.subtotal` and `order_items.subtotal` are before discount; `automatic_discount_amount` holds the saving; `total_amount` is charged.
Coupons are not applied (checkout has no coupon box).

## Changed files
- New: `config/order.php`, `tests/order_test.php`, `PAILA_BACKEND_INTEGRATION_PROGRESS.md`, `PAILA_BACKEND_INTEGRATION_HANDOFF.md`
- Changed: `user/api-order-place.php`, `user/api-order-cancel.php`, `checkout.php`, `cart.php`, `order-confirmation.php`, `config/esewa.php`, `admin/orders.php` (eSewa check moved into `config/esewa.php`, same logic)
- Deleted: none. No database, SQL, migration or configuration value changed.

## Database safety (read before testing)
- `config/db.php` points to **paila_db**. Running this project as it is uses your original database. Test in a separate copy of the project with `DB_NAME` set to `paila_test_db`.
- Never import `database/database.sql` or the file in `database/backups/`: both drop tables and target `paila_db`.
- Never run `2026_12_align_customer_service_areas.sql`: it renames cities by ID number and does not match the seed data.
- No new migration is needed for this task. Needed schema already has a script (`2026_12_safe_schema_sync.php`); it and `2026_12_five_delivery_cities.sql` need your authorization before use.

## Test on an authorized copy
1. Copy the project to `htdocs/Paila` (the eSewa return address assumes this name), point it at `paila_test_db`, enable PHP curl.
2. Check the schema, five active cities and per-city stock exist.
3. Place a COD order with a discounted product; compare `orders`, `order_items`, `payments`, `stock_movements`, stock.
4. Place an eSewa sandbox order; pay, then repeat and abandon; cancel the unpaid one.
5. Try a city outside the five, too much quantity, and a double click.

## Must preserve
Google OAuth, eSewa and COD only, existing credentials and IDs, customer and Admin design.
Customers cancel only Pending (`placed`) orders. Rider acceptance is not Out for Delivery.

---
# Stage 2 handoff (28 Dec 2026)
Inspected: config/order.php, config/esewa.php, config/session.php, admin/orders.php, admin/includes/, admin/ui/orders.html, admin/assets/ui-shared.js, user/api-*.php guard and cancel, user/dashboard.php, order-confirmation.php, schema and migration files. checkout.php and api-order-place.php were not changed.

Changed: config/order.php, admin/orders.php, admin/ui/orders.html (data and actions; adds a Confirm Order button), admin/assets/ui-shared.js (browser-made new-order alerts removed), admin/includes/layout.php, user/dashboard.php, order-confirmation.php, tests/order_test.php.
New: admin/api-orders.php, admin/includes/orders-data.php, user/api-order-status.php, database/migrations/2026_12_add_confirmed_status.sql (PROPOSED, NOT EXECUTED).
Reused: esewa_gate, admin CSRF, admin_activity_logs, admin_notifications, existing confirm dialog.

## Before testing (on a separate copy pointed at paila_test_db, with authorization)
1. `admin_notifications` and `admin_activity_logs` must exist (2026_12_safe_schema_sync.php). Without admin_notifications, ORDER PLACEMENT FAILS and rolls back.
2. Run the new migration. It adds `confirmed` to orders.order_status and a `confirmed_at` column; existing rows do not change.
3. Run `php -l` on changed PHP files and `php tests/order_test.php`.
4. COD and eSewa orders, one notification each, confirm, double confirm in two tabs, customer cancel after confirm, a second customer, signed-out API calls, wrong CSRF token.

## Limits
- No customer notification table exists, so none is sent.
- order-confirmation.php shows Confirmed on reload, not live.
- In the new Orders UI: cancel, bulk actions, add order, notes and rider assignment are not connected. Use ?legacy=1 for riders and cancelling Pending orders.
- Admin Dashboard, Transactions and other pages (and their top-bar search) still use demo data.
- Orders placed before this stage have no notification. Read state is shared by all admins. "Clear all" is per browser. Newest 500 orders are listed.

## Next checkpoint
Authorized paila_test_db run of the steps above; fix what it finds. Rider integration after that.

---
# PAILA stage report (28 Dec 2026): sign-out, refunds, order addresses, database package

## Completed (code)
- **Idle sign-out:** clicks, keys, typing, scrolling and touch on Admin pages reset the 30-minute timer (at most one ping per 30 s). Polls and scripted events do not. An expired session goes to login.
- **Paid cancellation:** eSewa is checked first. A paid order cancelled by the customer, by Admin, or paid after cancellation is recorded as **Refund due**, with an Admin notification and activity log. Stock is restored once.
- **Refund completion:** `admin/orders.php?legacy=1` has "Check eSewa refund". It marks the refund done only when eSewa reports `FULL_REFUND`.
- **Order addresses:** each order keeps its own copy of the address. Ward, landmark, note and delivery photo are now sent and saved. Photos are visible to Admin only.
- **eSewa return:** the original transaction UUID is now kept (it was overwritten), so later status checks work.
- **Database:** proposed files, rollbacks and report in `database/migrations/proposed/`. The old `2026_12_add_confirmed_status.sql` is removed, replaced by `02_required_confirmed_status.sql`.

The new database features stay off until their migration is applied (see `DATABASE_CHANGES.md`).

## Tests passed (PHP 8.3 in a sandbox, fake database)
- PHP lint, all files.
- `php tests/order_test.php`: 53/53.
- `php tests/admin_idle_test.php`: 3/3.
- Chromium at 1280 px and 390 px: 11 checks each (idle timer against the real endpoint, address as ordered, Refund due, photo link, checkout payload).
- Page render: legacy Orders, order confirmation, customer dashboard, notification API, photo endpoint.

## Not run
Any SQL, MariaDB, XAMPP (PHP 8.2), eSewa sandbox, map services, a real photo upload through XAMPP, Apache `.htaccess` blocking, concurrent requests.

## Outstanding
1. `config/db.php` still says `paila_db` (not changed). Test only in a separate copy set to `paila_newtest`.
2. Refunds made outside eSewa stay "Refund due": there is no manual override.
3. Orders paid before this change through the eSewa return page lost their UUID, so the refund check cannot find them.
4. If an order is cancelled while eSewa reports no payment, and the customer then pays and never returns to the site, the refund is not detected.
5. Customers are not shown refund status. The refund button is only on the legacy page.
6. `tole` and detailed address have no input. The dashboard address form does not edit ward or landmark, so old values can prefill checkout.
7. Admin login lockout uses a temporary file, not the `admin_login_attempts` table from your Section 1 import; this baseline never references that table. Please check that Section 1 Version 3 is in this baseline.
8. Deleting a saved address used by an order still fails. The legacy Admin dashboard groups city revenue by the current address.
9. Earlier items remain: undiscounted prices on some pages, product-page stock differs from per-city stock, abandoned eSewa payments keep stock reserved, no rider backend.

## Migration dependencies
00 -> 00b -> 01 -> 02 -> 03 -> 04 -> 05 -> 06 (optional). 03 and 04 need 01.

## Next
Run the preflight on `paila_newtest` (needs your authorization), then the migrations, then COD, eSewa, cancel and confirm tests.
