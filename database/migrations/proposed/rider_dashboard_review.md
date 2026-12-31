# Rider dashboard integration review

## Scope and current state

- The Rider dashboard is currently `rider.php`, copied from the standalone UI. Its app logic still uses browser demo data; delivery actions are mock transitions. Dark-mode preference uses localStorage and Rider support uses IndexedDB.
- Rider login is already at `rider/login.php` and posts to the shared `auth/login.php`. The shared session stores `user_id` and `role`; `role_redirect('rider')` currently points to `rider/index.php`, which does not exist. The standalone login page also shows customer wording and its forgot-password link is not wired.
- `admin/api-rider-save.php` and `admin/riders.php` create/manage Rider accounts. `user/api-change-password.php` already supports authenticated password changes. `user/api-support.php` implements customer support on shared complaint/ticket tables, but the Rider UI needs a role-aware endpoint/response mapping.
- A read-only live connection to configured `paila_db` was attempted, but MySQL at `127.0.0.1:3306` refused the connection. No database writes were made. The schema observations below come from the checked-in schema and code, so the live schema still needs a read-only audit before any `paila_test_db` migration is considered.

## Rider features in the UI

1. Availability and notifications controls; new request queue and delivery alerts.
2. Assigned delivery list, order details, customer contact, map/navigation, accept/reject, pickup, delivery completion, and failed-delivery reporting.
3. Delivery history with search/filter/export.
4. Earnings summary and charts, payment method totals, and payment records.
5. Support FAQ, tickets, messages, and photo attachments.
6. Rider profile and vehicle details, password change, privacy/security and preferences.

## Existing data to reuse

| Table | Relevant fields / use |
| --- | --- |
| `users` | login identity, role/status, contact, profile image, password hash |
| `riders` | Rider account link, service area, phone, vehicle type/number, coordinates, available/busy state |
| `orders` | Rider assignment, order/customer/address links, order status, delivery fee/payment, lifecycle timestamps |
| `order_items` | Product lines and quantities for delivery details |
| `addresses`, `service_areas` | Customer drop-off and Rider service-area context |
| `rider_ratings` | Existing customer delivery ratings; created on first use by `config/rider_ratings.php` |
| `complaints`, `ticket_messages` | Existing support conversation storage; Rider ownership can use the signed-in Rider's `users.user_id` |

The proposed additive schema is in [rider_dashboard_proposed.sql](rider_dashboard_proposed.sql). It adds Rider profile/vehicle fields and a notification setting, and expands availability to include offline. It is a draft only and has not been run.

## APIs needed for integration

| API | Purpose |
| --- | --- |
| `GET rider/api/dashboard.php` | Authenticated Rider profile, availability, counters, active assignments, recent history and server-derived earnings summary |
| `GET rider/api/orders.php` | Incoming/assigned/active/history order details, item lines, customer contact and delivery address, scoped to the session Rider |
| `POST rider/api/order-action.php` | Validated accept/reject/pickup/deliver/failure transitions with transaction/locking and ownership checks |
| `POST rider/api/availability.php` | Online/offline and notification preference updates for the session Rider |
| `GET/POST rider/api/profile.php` | Read/update allowed Rider contact, address and vehicle fields with validation |
| `GET/POST rider/api/support.php` | Rider-owned ticket list/create/reply and attachment handling using `complaints`/`ticket_messages` |
| Existing `user/api-change-password.php` | Password change after verifying current password; confirm its shared guard behavior for Rider sessions |

All endpoints should use the existing session and MySQLi helpers, require `role === 'rider'`, validate CSRF on state changes, and scope every order/ticket query to the Rider identity. No dashboard business state should be read from browser storage after integration.

## Missing functionality and decisions

- **Route target:** `auth/login.php` redirects Rider sign-ins to the missing `rider/index.php`; choose whether to point it to `rider.php` or move the converted page under `rider/` during Phase 3.
- **Order workflow:** existing order statuses include assigned, accepted, out_for_delivery, delivered and cancelled, but do not define reject or delivery-failed behavior. Confirm whether rejection unassigns an order, whether failure needs a new status, who can retry it, and how Admin/customer tracking should display it.
- **Earnings:** no Rider earnings ledger or commission/settlement rule exists. The current UI's demo earnings cannot be derived safely from orders until the business formula and payout lifecycle are approved. The draft migration intentionally adds no earning table.
- **Navigation:** the UI includes map-provider routing and GPS; confirm acceptable providers/credentials and whether location pings should persist. `riders.current_latitude/current_longitude` already exist.
- **Support files:** existing support code stores attachment metadata/content references, but confirm permitted file types, storage path/retention, and Rider ticket status behavior before reusing it.
- **Live schema:** the configured database was unavailable for read-only inspection. Before Phase 3 integration or any migration testing, start the local MySQL service and inspect `paila_db` read-only, then apply only an approved migration to `paila_test_db`.

## Approval requested

Please approve or revise the proposed fields and the decisions above. No migrations, backend integration, or database changes have been performed.
