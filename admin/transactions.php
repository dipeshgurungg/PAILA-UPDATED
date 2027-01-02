<?php
require_once __DIR__ . '/includes/layout.php';
admin_user();
readfile(__DIR__ . '/ui/transactions.html'); // data comes from MySQL (see api-*.php), no database
