# PAILA — native MySQLi notes

## Database layer (config/db.php)
- `getDB()` = shared `mysqli`. Use `->begin_transaction()`, `->commit()`, `->rollback()`.
- `db_all / db_row / db_val / db_exec($sql, [positional ? params])`, `db_insert_id()`.
- Each helper prepares, binds, executes, fully reads and closes — nothing is left pending (this was the cause of "Commands out of sync").
- `db_error_kind($e)` -> connection | schema | query. Errors go to the PHP error log via `db_log()`.

## Install / test in XAMPP
1. Copy the project over C:\xampp\htdocs\Paila. Start Apache + MySQL.
2. BACK UP your database (phpMyAdmin > Export). Do NOT import database/database.sql over it.
3. Run once: `C:\xampp\php\php.exe database\migrations\2026_12_safe_schema_sync.php`
   If it lists changes, run again with `--apply` (additive only; safe to repeat).
4. Admin account (only if you have none): run database/migrations/2026_12_seed_admin_account.sql
   in phpMyAdmin > paila_db > SQL. Login at /admin/login.php. Change the password afterwards.
5. Check C:\xampp\php\logs\php_error_log and C:\xampp\apache\logs\error.log after clicking through.

## Secrets to review locally
checkout.php contains Baato/Galli map keys and the eSewa secret key in client-side JavaScript.
Anyone can read them in the browser. Use your own keys, restrict them by domain, and (for
production eSewa) sign payments on the server instead.
