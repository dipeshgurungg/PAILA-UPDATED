<?php
require_once __DIR__ . '/includes/layout.php';
admin_user();
readfile(__DIR__ . '/ui/transactions.html'); // UI stage: demo data only, no database
