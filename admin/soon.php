<?php
require_once __DIR__ . '/includes/layout.php';
admin_user();
$go=['expenses'=>'expenses.php','profile'=>'profile.php','suppliers'=>'suppliers.php','reviews'=>'reviews.php','discounts'=>'discounts.php','transactions'=>'transactions.php','returns'=>'returns.php'];
$p=is_string($_GET['p']??null)?$_GET['p']:'';
header('Location: '.($go[$p]??'index.php'));exit;
