<?php
if(($_GET['p']??'')==='expenses'){require_once __DIR__.'/includes/layout.php';admin_user();header('Location: expenses.php');exit;}
require_once __DIR__ . '/includes/layout.php';
admin_user();
if(($_GET['p']??'')==='profile'){header('Location: profile.php');exit;}
if(($_GET['p']??'')==='suppliers'){header('Location: suppliers.php');exit;}
if(($_GET['p']??'')==='reviews'){header('Location: reviews.php');exit;}
$names=['transactions'=>'Customer Transactions','returns'=>'Returns & Cancellations','discounts'=>'Discounts','reviews'=>'Reviews','expenses'=>'Expenses & Purchases','suppliers'=>'Suppliers','profile'=>'Profile'];
$title=$names[is_string($_GET['p']??null)?$_GET['p']:'']??'Profile';
admin_header($title,'soon',['heading'=>$title]); ?>
<div class="content"><div class="card">Not connected yet.</div></div>
<?php admin_footer();
