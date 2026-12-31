<?php
// Purchases live on the Expenses & Purchases page; this old copy used a different suppliers schema.
require_once __DIR__ . '/includes/layout.php';
admin_user();
header('Location: expenses.php');
exit;
