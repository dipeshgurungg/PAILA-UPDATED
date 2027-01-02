<?php
/** Store contact details that have no field in Admin > Settings. */
const PAILA_COMPANY_EMAIL = ''; // printed on purchase invoices

/** The store name is fixed. Admin > Settings shows it but cannot change it. */
const PAILA_STORE_NAME = 'PAILA';

/** Support phone saved in Admin > Settings; '' until the Admin enters one. */
function paila_support_phone(): string
{
    try {
        $s = json_decode((string) db_val("SELECT state_value FROM admin_ui_state WHERE state_key='paila.settings.v1'"), true);
        return trim((string) ($s['store']['phone'] ?? ''));
    } catch (Throwable $e) { return ''; }
}
