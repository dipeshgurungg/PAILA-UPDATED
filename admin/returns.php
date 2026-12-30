<?php
require_once __DIR__ . '/includes/layout.php';
admin_user();
readfile(__DIR__ . '/ui/returns.html'); // data comes from api-returns.php
