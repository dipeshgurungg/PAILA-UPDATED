> **28 Dec 2026, latest:** the test database is `paila_newtest`. Never use `paila_test_db` or `paila_db`. Older mentions below are history; the last section is current.

# PAILA backend progress (28 Dec 2026)

## Done: customer order submission
Tested with stand-in data only. NOT yet tested on a real database, XAMPP or the real eSewa sandbox.

- Checkout sends the order to `user/api-order-place.php`; rules are in `config/order.php`.
- New addresses in Butwal, Pokhara etc. are accepted (before: "Butwal Sub-Metropolitan City" did not match "Butwal").
- Product discounts are now charged, and shown in cart and checkout (before: full price).
- Edits made after picking a saved address are used (before: the old saved address was used).
- A retry or double click returns the same order.
- Inactive products and missing sizes stop the order (before: silently dropped and cart emptied).
- Customer cancellation of an eSewa order now asks eSewa first, using the same check as Admin.
- Confirmation heading is "Order Placed!" (Admin has not confirmed yet). New orders are `placed` (= Pending).

## Test results
| Check | Result |
|---|---|
| PHP syntax (PHP 8.3; XAMPP has 8.2) | passed |
| JavaScript syntax, .js files and inline scripts | passed |
| `php tests/order_test.php` (order rules, stand-in data) | 30 of 30 passed |
| Browser run, desktop and phone width (stand-in database and eSewa, external sites blocked) | 20 of 20 passed |
| Real MariaDB / SQL statements / XAMPP / real eSewa / map services | NOT run |

`tests/session_isolation_test.php` was not run (needs a server, database and test accounts).

## Not done / known problems
1. Your database must have the admin-operations schema, the five active cities and per-city stock rows. Not checked.
2. District, ward, delivery note and house photo are typed at checkout but not saved (no columns for them).
3. Home, category, wishlist and dashboard item lines still show the price before discount.
4. Stock shown on product/cart pages comes from `product_variants.stock_quantity`; orders use per-city stock. They can differ.
5. A failed or abandoned eSewa payment keeps stock reserved and the cart empty; there is no retry button.
6. Deleting a saved address already used by an order fails; editing it changes what old orders show.
7. Customer and rider forms mostly have no CSRF token. Order place and cancel require a JSON request.
8. Riders can log in but `rider/index.php` does not exist, and there is no rider backend.
9. Most Admin pages show demo data; `?legacy=1` shows the database pages on those that have one.
10. Map keys are visible in `checkout.php`. An admin password hash is in `database/migrations/`.

## Next
Show real orders in Admin Orders with notifications, then Admin confirmation and automatic customer status updates.
Note: the database has no "confirmed" status or confirm step yet; this needs a decision (existing `assigned` shows as "confirmed" on the customer dashboard).

---
# Stage 2 (28 Dec 2026): Admin orders, notifications, confirmation

## Done in code (NOT run as PHP, NOT run on a database)
- `admin/orders.php` shows database orders in the approved UI (refreshes every 15 s). `?legacy=1` keeps rider/status work.
- One `admin_notifications` row is written in the order transaction. Bell reads it (every 20 s); read state is saved.
- Confirm Order: admin session + CSRF, row lock, Pending only, eSewa must be paid, activity log.
- Customer dashboard polls `user/api-order-status.php` every 10 s while visible and an order is unfinished.

## Status decision
placed -> confirmed (Admin) -> assigned -> accepted -> out_for_delivery -> delivered. `accepted` is kept.
`assigned` still reads "Confirmed" to the customer because it now follows confirmation.
After the migration: assignment needs `confirmed`; rider rejection returns to `confirmed`, so customer cancel stays closed; Admin cannot cancel a confirmed, unassigned order.
Before it: Confirm is refused with a message and rider assignment works as before.

## Tests
| Check | Result |
|---|---|
| JavaScript syntax (orders.html, dashboard.php, ui-shared.js) | passed |
| Chromium, mocked API and data (list, total, one notification, detail, confirm request with CSRF, customer auto-update, no Cancel) | 8 of 8 passed |
| PHP syntax and `tests/order_test.php` (one check added) | NOT run: no PHP available |
| Server rules: duplicate confirm, other customers, unauthorised Admin, CSRF rejection, stock, eSewa | NOT run (read in code only) |
| MariaDB, XAMPP, eSewa sandbox | NOT run |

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
