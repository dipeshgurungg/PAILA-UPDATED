<?php
require_once __DIR__ . '/includes/layout.php';admin_user();require_once __DIR__.'/../config/store.php';
echo str_replace("email:''",'email:'.json_encode(PAILA_COMPANY_EMAIL,JSON_HEX_TAG),file_get_contents(__DIR__.'/ui/suppliers.html'));
