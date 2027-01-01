# PAILA database changes (PROPOSED, NOT EXECUTED)

Built from `database/database.sql`, the existing migration files and the code. **The live schema of `paila_newtest` has not been seen.** Run `00_preflight_read_only.sql` first and share its output before running anything else.

Every SQL file starts with `USE paila_newtest;`. None has been run or parsed by a database server.

## Execution order

| # | File | Class | Depends on (existing) | Adds / changes | Rollback |
|---|---|---|---|---|---|
| 0 | `00_preflight_read_only.sql` | Required check | `service_areas` | nothing | none needed |
| 0b | `00b_backup_tables.sql` | Required safety | `orders`, `payments`, `addresses`, `service_areas`, `variant_location_stock` | `bak_20261228_*` copies (data only, no foreign keys) | drop the copies |
| 1 | `01_required_admin_objects.sql` | Required | `users(user_id)`, `service_areas(service_area_id)`, `product_variants(variant_id)`, `orders(order_id)`, `addresses`, `categories` | only if missing: user, address, category and order columns; `complaints`, `stock_movements`, `admin_activity_logs`, `admin_notifications`, `report_history`, `app_settings` | restore the mysqldump (objects may have existed before) |
| 2 | `02_required_confirmed_status.sql` | Required | `orders.order_status`, `orders.placed_at` | enum value `confirmed`, `orders.confirmed_at` | `rollback/02_rollback.sql` |
| 3 | `03_required_refund_tracking.sql` | Required | `payments`; file 1 | `payments.refund_due_at`, `refunded_at`, `refund_reference` | `rollback/03_rollback.sql` |
| 4 | `04_required_address_snapshots.sql` | Required | `orders(order_id, address_id)`, `addresses`; file 1 | address columns, `order_address_snapshots`, backfill of older orders | `rollback/04_rollback.sql` |
| 5 | `05_required_delivery_cities_data.sql` | Required data | `service_areas`, `product_variants`, `variant_location_stock`; 0b for rollback | five active cities, zero-stock rows where missing | `rollback/05_rollback.sql` |
| 6 | `06_optional_order_area_link.sql` | Optional | `orders.service_area_id` (file 1), `service_areas` | fills empty order areas, foreign key, index | `rollback/06_rollback.sql` |

Roll back in reverse order (6 to 2).

**Proposed only:** `addresses.tole` / `address_detail` and the same snapshot columns (in file 4) have no checkout input yet.

**Optional, separate:** `../2026_12_reviews_and_reports.sql` (`reviews`, `review_reports`). It has no `USE` line, so select `paila_newtest` first. The application also creates these tables itself on first use.

## Already in the base schema, so not added
Recipient name and phone, street, city, zip, latitude and longitude on `addresses`; `variant_location_stock` for per-city stock; `orders.cancellation_reason`, `cancelled_at`; payment status `refunded`.

## Before running
1. Full dump (Windows XAMPP): `C:\xampp\mysql\bin\mysqldump.exe -u root paila_newtest > paila_newtest_before.sql`
2. Run 00. Check that the core tables exist and that any existing admin table has the columns in file 1: `IF NOT EXISTS` skips a table that exists with a different shape.
3. Run one file at a time and stop at the first error.
4. After file 5, enter real stock quantities. Zero stock rejects orders.

## Never run
`database/database.sql` and `database/backups/*` (they target `paila_db` and drop tables), `2026_12_safe_schema_sync.php` (connects to `paila_db` as configured), `2026_12_admin_operations.sql` (superseded by file 1), `2026_12_align_customer_service_areas.sql` (renames cities by ID), and the two admin-account scripts.

## Behaviour before each file is applied
- Without 1: placing an order fails and rolls back.
- Without 2: Confirm Order is refused.
- Without 3: cancelling a **paid** order is refused; other cancellations work.
- Without 4: orders work, but no snapshot; ward, landmark, note and **photo are not saved**.
- Without 7 (optional): Admin Categories shows the storefront's subcategory lists but cannot save changes to them, and products cannot be assigned a subcategory.
